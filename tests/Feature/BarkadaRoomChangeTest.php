<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomChangeRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Room change targets: only listed rooms (published tour) that are free,
 * Barkada with names instead of a bed, priced like a Barkada reservation.
 *
 * Needs a MySQL database with the app's tables (see PaymentDuplicationTest):
 *   DB_CONNECTION=mysql DB_DATABASE=jlm_cozy_cabin_phpunit php artisan test --filter=BarkadaRoomChangeTest
 */
class BarkadaRoomChangeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Needs a MySQL test database with the app schema (see class doc).');
        }
        $this->withoutMiddleware([ValidateCsrfToken::class, \App\Http\Middleware\EnsureOnboardingComplete::class]);
        Event::fake([
            \App\Events\InvoiceUpdated::class,
            \App\Events\ReservationUpdated::class,
            \App\Events\ServiceRequestUpdated::class,
            \App\Events\NotificationCreated::class,
            \App\Events\PublicRoomsUpdated::class,
            \App\Events\TenantsUpdated::class,
        ]);
        Mail::fake();
        // Fake receipt images are not real GCash receipts (see GcashReceiptGuard)
        config(['ocr-space.gcash.enforce' => false]);
        Storage::fake('public');
    }

    /** A room; listed (published virtual tour) unless $withTour is false. */
    private function room(string $number, string $type, int $beds, float $rent, string $status = 'Available', bool $withTour = true): Room
    {
        $room = Room::create([
            'room_number' => $number, 'room_type' => $type, 'floor' => 1,
            'total_beds' => $beds, 'daily_rent' => $rent, 'status' => $status,
        ]);
        if ($withTour) {
            \App\Models\VirtualTour::create(['room_id' => $room->id, 'title' => "Room {$number} tour", 'status' => 'Published']);
        }

        return $room;
    }

    /** Approved tenant in $room until 4 nights from today. */
    private function tenantIn(Room $room): array
    {
        $user = User::factory()->create(['role' => 'tenant', 'name' => 'Juan Dela Cruz']);
        $reservation = Reservation::create([
            'reference_no' => Reservation::generateReferenceNo(),
            'reservation_number' => Reservation::generateReservationNumber(),
            'user_id' => $user->id, 'room_id' => $room->id,
            'tenant_name' => $user->name, 'tenant_initial' => 'J',
            'email' => $user->email, 'phone' => '09171234567',
            'desired_room' => $room->room_number, 'room_bed_id' => 'B1-U',
            'check_in' => now()->subDays(2)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'total_charges' => 3300, 'reservation_fee' => 3300, 'remaining' => 0,
            'status' => 'Approved',
        ]);
        $tenant = Tenant::updateOrCreate(['user_id' => $user->id], [
            'room_id' => $room->id, 'approved_reservation_id' => $reservation->id,
            'rent_rate' => 550, 'status' => 'active',
        ]);

        return [$user, $tenant->fresh()];
    }

    private function submit(User $user, array $data)
    {
        return $this->actingAs($user)->post('/tenants/services/room-change', $data + [
            'reason'       => 'Moving in with friends',
            'reference_no' => 'GC123456',
            'receipt'      => UploadedFile::fake()->image('receipt.jpg'),
        ], ['Accept' => 'application/json']);
    }

    public function test_occupied_rooms_and_rooms_without_a_tour_are_not_offered(): void
    {
        [$user] = $this->tenantIn($this->room('101', 'Bedspace', 4, 550));
        $occupied = $this->room('301', 'Barkada Room', 4, 1000);
        $this->tenantIn($occupied); // another group is living there
        $noTour   = $this->room('302', 'Barkada Room', 4, 1000, 'Available', withTour: false);
        $open     = $this->room('303', 'Barkada Room', 4, 1000);

        $offered = $this->actingAs($user)->get('/tenants/services/room-change')
            ->assertOk()->viewData('availableRooms')->pluck('id')->all();
        $this->assertSame([$open->id], $offered);

        foreach ([$occupied, $noTour] as $room) {
            $this->submit($user, [
                'requested_room'  => (string) $room->id,
                'num_occupants'   => '1',
            ])->assertStatus(422);
        }
        $this->assertSame(0, RoomChangeRequest::count());
    }

    public function test_barkada_room_is_requested_with_names_and_extra_pax_is_billed(): void
    {
        [$user, $tenant] = $this->tenantIn($this->room('101', 'Bedspace', 4, 550));
        $barkada = $this->room('301', 'Barkada Room', 4, 1000);

        $this->submit($user, [
            'requested_room'  => (string) $barkada->id,
            'num_occupants'   => '5',
            'companion_names' => ['Ana Reyes', 'Ben Cruz', 'Carla Santos', 'Dan Lim'],
        ])->assertOk();

        $rc = RoomChangeRequest::where('tenant_id', $tenant->id)->sole();
        $this->assertSame('AVAILABLE', $rc->availability);
        $this->assertSame(5, $rc->num_occupants);
        $this->assertSame(['Ana Reyes', 'Ben Cruz', 'Carla Santos', 'Dan Lim'], $rc->companion_names);
        $this->assertStringNotContainsString('B1-', $rc->requested_room, 'no bed for Barkada');

        // ₱1,000 flat + 1 extra person × ₱150 = ₱1,150 / night × 4 nights
        $invoice = Invoice::forRef($rc->reference_no)->sole();
        $this->assertEquals(1150, (float) $invoice->rate_per_day);
        $this->assertEquals(4600, (float) $invoice->total_amount);
    }

    public function test_barkada_request_needs_every_companion_name(): void
    {
        [$user] = $this->tenantIn($this->room('101', 'Bedspace', 4, 550));
        $barkada = $this->room('301', 'Barkada Room', 4, 1000);

        $this->submit($user, [
            'requested_room'  => (string) $barkada->id,
            'num_occupants'   => '3',
            'companion_names' => ['Ana Reyes'],
        ])->assertStatus(422);

        $this->assertSame(0, RoomChangeRequest::count());
    }

    public function test_approval_puts_the_group_on_the_new_reservation_without_a_bed(): void
    {
        [$user, $tenant] = $this->tenantIn($this->room('101', 'Bedspace', 4, 550));
        $barkada = $this->room('301', 'Barkada Room', 4, 1000);

        $this->submit($user, [
            'requested_room'  => (string) $barkada->id,
            'num_occupants'   => '2',
            'companion_names' => ['Ana Reyes'],
        ])->assertOk();
        $rc = RoomChangeRequest::where('tenant_id', $tenant->id)->sole();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->postJson("/admin/services/room-change/{$rc->id}/approve")->assertOk();

        $reservation = Reservation::where('user_id', $user->id)->where('status', 'Approved')->sole();
        $this->assertSame($barkada->id, $reservation->room_id);
        $this->assertNull($reservation->room_bed_id);
        $this->assertTrue((bool) $reservation->has_companion);
        $this->assertStringContainsString('Companions: Ana Reyes', $reservation->request_details);
        $this->assertSame(1, Invoice::forRef($rc->reference_no)->count(), 'prepaid fee only, no second bill');
    }

    public function test_bedspace_request_still_requires_a_free_bed(): void
    {
        [$user] = $this->tenantIn($this->room('101', 'Bedspace', 4, 550));
        $bedspace = $this->room('201', 'Bedspace', 4, 550);

        $this->submit($user, ['requested_room' => (string) $bedspace->id])->assertStatus(422);
        $this->submit($user, ['requested_room' => (string) $bedspace->id, 'room_bed_id' => 'B9-U'])->assertStatus(422);
        $this->submit($user, ['requested_room' => (string) $bedspace->id, 'room_bed_id' => 'B1-L'])->assertOk();
    }
}
