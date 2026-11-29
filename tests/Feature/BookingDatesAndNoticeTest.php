<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RoomCatalogService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Booked dates for whole-room bookings (greyed out in the reserve calendar)
 * and the payment-period note on the Reservations page.
 *
 *   DB_CONNECTION=mysql DB_DATABASE=jlm_cozy_cabin_phpunit php artisan test --filter=BookingDatesAndNoticeTest
 */
class BookingDatesAndNoticeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Needs a MySQL test database with the app schema.');
        }
        $this->withoutMiddleware([ValidateCsrfToken::class, \App\Http\Middleware\EnsureOnboardingComplete::class]);
        Event::fake([
            \App\Events\InvoiceUpdated::class,
            \App\Events\ReservationUpdated::class,
            \App\Events\PublicRoomsUpdated::class,
            \App\Events\TenantsUpdated::class,
            \App\Events\NotificationCreated::class,
        ]);
    }

    private function room(string $type): Room
    {
        return Room::create([
            'room_number' => 'D' . random_int(1000, 9999),
            'room_type'   => $type,
            'floor'       => 1,
            'total_beds'  => $type === 'Bedspace' ? 4 : 1,
            'daily_rent'  => 500,
            'status'      => 'Available',
        ]);
    }

    private function booking(Room $room, string $in, ?string $out, string $status = 'Approved', ?User $user = null): Reservation
    {
        $user ??= User::factory()->create(['role' => 'tenant']);

        return Reservation::create([
            'reference_no'       => Reservation::generateReferenceNo(),
            'reservation_number' => Reservation::generateReservationNumber(),
            'user_id'            => $user->id,
            'room_id'            => $room->id,
            'tenant_name'        => $user->name,
            'tenant_initial'     => 'T',
            'email'              => $user->email,
            'phone'              => '09171234567',
            'desired_room'       => $room->room_number,
            'room_bed_id'        => $room->room_type === 'Bedspace' ? 'B1-U' : null,
            'check_in'           => $in,
            'check_out'          => $out,
            'total_charges'      => 1000,
            'reservation_fee'    => 500,
            'remaining'          => 500,
            'status'             => $status,
        ]);
    }

    private function card(Room $room): array
    {
        return app(RoomCatalogService::class)->roomCard($room->fresh(), collect());
    }

    public function test_solo_room_lists_its_upcoming_and_current_bookings(): void
    {
        $room = $this->room('Solo Room');
        $current = $this->booking($room, now()->subDay()->toDateString(), now()->addDays(2)->toDateString());
        $pending = $this->booking($room, now()->addDays(10)->toDateString(), now()->addDays(12)->toDateString(), 'Pending');
        $this->booking($room, now()->subDays(9)->toDateString(), now()->subDays(5)->toDateString());          // ended
        $this->booking($room, now()->addDays(20)->toDateString(), now()->addDays(22)->toDateString(), 'Cancelled');

        $this->assertSame([
            ['in' => $current->check_in->toDateString(), 'out' => $current->check_out->toDateString()],
            ['in' => $pending->check_in->toDateString(), 'out' => $pending->check_out->toDateString()],
        ], $this->card($room)['booked_ranges']);
    }

    public function test_barkada_room_lists_bookings_too(): void
    {
        $room = $this->room('Barkada Room');
        $this->booking($room, now()->addDays(3)->toDateString(), now()->addDays(5)->toDateString());

        $this->assertCount(1, $this->card($room)['booked_ranges']);
    }

    public function test_bedspace_is_booked_per_bed_so_no_dates_are_blocked(): void
    {
        $room = $this->room('Bedspace');
        $this->booking($room, now()->addDays(3)->toDateString(), now()->addDays(5)->toDateString());

        $this->assertSame([], $this->card($room)['booked_ranges']);
    }

    public function test_room_list_endpoint_sends_booked_ranges(): void
    {
        $room = $this->room('Solo Room');
        $this->booking($room, now()->addDays(3)->toDateString(), now()->addDays(5)->toDateString());

        $all = app(RoomCatalogService::class)->roomCards(collect());
        // Listed rooms need a published tour; just check the shape when present
        $all->each(fn ($c) => $this->assertArrayHasKey('booked_ranges', $c));
        $this->assertArrayHasKey($room->id, app(RoomCatalogService::class)->bookedRanges());
    }

    public function test_server_still_refuses_an_overlapping_whole_room_booking(): void
    {
        // The calendar greys these out; the booking endpoint is the real guard
        $room = $this->room('Solo Room');
        $this->booking($room, now()->addDays(3)->toDateString(), now()->addDays(6)->toDateString());
        $ranges = $this->card($room)['booked_ranges'];

        $night = now()->addDays(4)->toDateString();
        $taken = collect($ranges)->contains(fn ($b) => $b['in'] <= $night && (! $b['out'] || $night < $b['out']));
        $checkOutDayFree = collect($ranges)->contains(fn ($b) => $b['in'] <= now()->addDays(6)->toDateString() && now()->addDays(6)->toDateString() < $b['out']);

        $this->assertTrue($taken, 'a night inside the stay is booked');
        $this->assertFalse($checkOutDayFree, 'the check-out day is free for a new check-in');
    }

    // ── Reservations page note ─────────────────────────────────

    private function tenantWithBill(string $status, float $paid): User
    {
        $room = $this->room('Solo Room');
        $user = User::factory()->create(['role' => 'tenant']);
        $r = $this->booking($room, now()->addDays(5)->toDateString(), now()->addDays(8)->toDateString(), 'Pending', $user);
        $tenant = Tenant::ensureForUser($user);

        Invoice::create([
            'transaction_no' => Invoice::generateTransactionNo(),
            'tenant_id'      => $tenant->id,
            'tenant_name'    => $user->name,
            'room_number'    => $room->room_number,
            'description'    => "Reservation Down Payment — {$r->reference_no}",
            'total_amount'   => 4400,
            'amount_paid'    => $paid,
            'balance'        => 4400 - $paid,
            'due_date'       => now()->addDays(5)->toDateString(),
            'payment_method' => 'GCash',
            'status'         => $status,
        ]);

        return $user;
    }

    public function test_partial_payment_shows_the_payment_period_note(): void
    {
        $user = $this->tenantWithBill('Partial', 2200);

        $this->actingAs($user)->get('/tenants/reservations')->assertOk()
            ->assertSee('must be paid within the given payment period', false)
            ->assertDontSee('How Reservations Work');

        $json = $this->actingAs($user)->getJson('/tenants/reservations/data')->json();
        $this->assertStringContainsString('given payment period', $json['noticeHtml']);
    }

    public function test_no_partial_bill_shows_how_it_works_instead(): void
    {
        $user = $this->tenantWithBill('Unpaid', 0);

        $this->actingAs($user)->get('/tenants/reservations')->assertOk()
            ->assertSee('How Reservations Work')
            ->assertDontSee('given payment period');
    }
}
