<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SidebarState;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Who sees Services (Maintenance / Room Change / Stay Extension): only a
 * tenant with an active stay whose bills are paid. The navbar, the Services
 * routes and the Reservations page must agree.
 *
 * Needs the MySQL test database (see PaymentDuplicationTest):
 *   DB_CONNECTION=mysql DB_DATABASE=jlm_cozy_cabin_phpunit php artisan test --filter=ServicesAccessTest
 */
class ServicesAccessTest extends TestCase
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
            \App\Events\ServiceRequestUpdated::class,
            \App\Events\NotificationCreated::class,
            \App\Events\PublicRoomsUpdated::class,
            \App\Events\TenantsUpdated::class,
        ]);
        Mail::fake();
    }

    // ── helpers ────────────────────────────────────────────────

    private function room(): Room
    {
        return Room::create([
            'room_number' => 'T' . random_int(1000, 9999),
            'room_type'   => 'Solo Room',
            'floor'       => 2,
            'total_beds'  => 1,
            'daily_rent'  => 500,
            'status'      => 'Available',
        ]);
    }

    /**
     * A tenant whose approved reservation runs $from → $to.
     * $remaining = what is still owed on it and not invoiced.
     */
    private function tenant(string $status = 'Approved', string $from = '-2 days', string $to = '+5 days', float $remaining = 0): array
    {
        $room = $this->room();
        $user = User::factory()->create(['role' => 'tenant']);

        $reservation = Reservation::create([
            'reference_no'       => Reservation::generateReferenceNo(),
            'reservation_number' => Reservation::generateReservationNumber(),
            'user_id'            => $user->id,
            'room_id'            => $room->id,
            'tenant_name'        => $user->name,
            'tenant_initial'     => 'T',
            'email'              => $user->email,
            'phone'              => '09171234567',
            'desired_room'       => $room->room_number,
            'check_in'           => now()->modify($from)->toDateString(),
            'check_out'          => now()->modify($to)->toDateString(),
            'total_charges'      => 3500,
            'reservation_fee'    => 3500 - $remaining,
            'payment_option'     => $remaining > 0 ? 'Down Payment' : 'Full Payment',
            'remaining'          => $remaining,
            'status'             => $status,
        ]);

        $tenant = Tenant::updateOrCreate(['user_id' => $user->id], [
            'room_id'                 => $status === 'Approved' ? $room->id : null,
            'approved_reservation_id' => $reservation->id,
            'rent_rate'               => 500,
            'status'                  => 'active',
        ]);

        return [$user, $tenant->fresh(), $reservation];
    }

    private function invoice(Tenant $tenant, string $status, float $balance, string $description, float $pending = 0): Invoice
    {
        return Invoice::create([
            'transaction_no' => Invoice::generateTransactionNo(),
            'tenant_id'      => $tenant->id,
            'tenant_name'    => 'Tenant',
            'room_number'    => '101',
            'description'    => $description,
            'total_amount'   => max($balance, 100),
            'amount_paid'    => $status === 'Paid' ? max($balance, 100) : 0,
            'pending_amount' => $pending,
            'balance'        => $balance,
            'due_date'       => now()->toDateString(),
            'payment_method' => 'GCash',
            'status'         => $status,
        ]);
    }

    private function navShowsServices(User $user): bool
    {
        return SidebarState::tenant($user)['servicesAvailable'];
    }

    // ── the rule ───────────────────────────────────────────────

    public function test_current_fully_paid_stay_gets_services(): void
    {
        [$user, $tenant, $r] = $this->tenant();
        $this->invoice($tenant, 'Paid', 0, "Reservation Down Payment — {$r->reference_no}");

        $this->assertTrue(Tenant::canUseServices($user->id));
        $this->assertTrue($this->navShowsServices($user));
        $this->actingAs($user)->get('/tenants/services/maintenance')->assertOk();
    }

    public function test_upcoming_fully_paid_stay_gets_services(): void
    {
        [$user] = $this->tenant('Approved', '+3 days', '+6 days');

        $this->assertTrue(Tenant::canUseServices($user->id));
    }

    public function test_full_payment_awaiting_verification_counts_as_paid(): void
    {
        // Pay Now sends the whole balance; it sits in pending_amount until verified
        [$user, $tenant, $r] = $this->tenant();
        $this->invoice($tenant, 'Pending', 1750, "Reservation balance – {$r->reference_no}", 1750);

        $this->assertTrue(Tenant::canUseServices($user->id));
        $this->assertTrue($this->navShowsServices($user));
    }

    public function test_unpaid_invoice_hides_services_and_blocks_the_routes(): void
    {
        [$user, $tenant, $r] = $this->tenant();
        $this->invoice($tenant, 'Unpaid', 1750, "Reservation balance – {$r->reference_no}");

        $this->assertFalse($this->navShowsServices($user));
        $this->actingAs($user)->get('/tenants/services/maintenance')->assertRedirect('/tenants/reservations');
        $this->actingAs($user)->getJson('/tenants/services/room-change/data')->assertForbidden();
    }

    public function test_remaining_balance_not_yet_invoiced_hides_services(): void
    {
        // Old rule only looked at invoices → a 50% down payment unlocked Services
        [$user] = $this->tenant('Approved', '-2 days', '+5 days', 1750);

        $this->assertFalse(Tenant::canUseServices($user->id));
        $this->assertFalse($this->navShowsServices($user));
    }

    public function test_ended_stay_has_no_services(): void
    {
        // approved_reservation_id stays set after expiry: the old rule kept
        // showing Services to tenants with no reservation
        [$user] = $this->tenant('Expired', '-10 days', '-3 days');

        $this->assertNull(Tenant::activeStay($user->id));
        $this->assertFalse($this->navShowsServices($user));
        $this->actingAs($user)->get('/tenants/services/maintenance')
            ->assertRedirect('/tenants/reservations')
            ->assertSessionHas('error', \App\Http\Middleware\EnsureBalanceSettled::NO_STAY_MESSAGE);
    }

    public function test_approved_stay_past_check_out_not_yet_expired_by_the_job(): void
    {
        // Between check-out and the next reservations:expire-past run
        [$user] = $this->tenant('Approved', '-10 days', '-1 day');

        $this->assertFalse(Tenant::canUseServices($user->id));
    }

    public function test_cancelled_stay_has_no_services(): void
    {
        [$user] = $this->tenant('Cancelled');

        $this->assertFalse(Tenant::canUseServices($user->id));
    }

    public function test_tenant_without_any_reservation_has_no_services(): void
    {
        $user = User::factory()->create(['role' => 'tenant']);
        Tenant::ensureForUser($user);

        $this->assertFalse($this->navShowsServices($user));
        $this->actingAs($user)->get('/tenants/services/stay-extension')->assertRedirect('/tenants/reservations');
    }

    public function test_forfeited_bill_of_a_cancelled_reservation_does_not_lock(): void
    {
        [$user, $tenant] = $this->tenant();
        $old = Reservation::create([
            'reference_no'       => Reservation::generateReferenceNo(),
            'reservation_number' => Reservation::generateReservationNumber(),
            'user_id'            => $user->id,
            'tenant_name'        => $user->name,
            'tenant_initial'     => 'T',
            'email'              => $user->email,
            'phone'              => '09171234567',
            'desired_room'       => 'X',
            'check_in'           => now()->addDays(20)->toDateString(),
            'check_out'          => now()->addDays(22)->toDateString(),
            'total_charges'      => 1000,
            'reservation_fee'    => 500,
            'remaining'          => 500,
            'status'             => 'Cancelled',
        ]);
        $this->invoice($tenant, 'Unpaid', 500, "Reservation balance – {$old->reference_no}");

        $this->assertTrue(Tenant::canUseServices($user->id));
    }

    public function test_the_rule_is_stable_across_repeated_checks(): void
    {
        // "Sometimes it works, sometimes it doesn't": same input → same answer
        [$paidUser]  = $this->tenant();
        [$owingUser] = $this->tenant('Approved', '-2 days', '+5 days', 1750);

        foreach (range(1, 5) as $_) {
            $this->assertTrue($this->navShowsServices($paidUser));
            $this->assertFalse($this->navShowsServices($owingUser));
        }
    }

    public function test_services_appear_once_the_balance_is_verified(): void
    {
        [$user, $tenant, $r] = $this->tenant();
        $inv = $this->invoice($tenant, 'Unpaid', 1750, "Reservation balance – {$r->reference_no}");
        $this->assertFalse($this->navShowsServices($user));

        $inv->update(['status' => 'Paid', 'balance' => 0, 'amount_paid' => 1750]);
        $this->assertTrue($this->navShowsServices($user));
    }

    // ── Reservations page: Room Information ────────────────────

    public function test_room_information_shows_the_active_room(): void
    {
        [$user, , $r] = $this->tenant();

        $this->actingAs($user)->get('/tenants/reservations')
            ->assertOk()
            ->assertSee('Room Information')
            ->assertSee('Room ' . $r->room->room_number)
            ->assertSee('Current stay')
            ->assertSee('Fully paid')
            ->assertSee('Request Maintenance');

        $json = $this->actingAs($user)->getJson('/tenants/reservations/data')->assertOk()->json();
        $this->assertStringContainsString('Room ' . $r->room->room_number, $json['roomInfoHtml']);
    }

    public function test_room_information_empty_state_without_a_room(): void
    {
        $user = User::factory()->create(['role' => 'tenant']);
        Tenant::ensureForUser($user);

        $this->actingAs($user)->get('/tenants/reservations')
            ->assertOk()
            ->assertSee("You don't have a room yet", false)
            ->assertDontSee('Request Maintenance');
    }

    // ── Admin → Tenants: with room first ───────────────────────

    public function test_admin_tenants_list_puts_tenants_with_a_room_first(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $noRoom = User::factory()->create(['role' => 'tenant']);
        Tenant::ensureForUser($noRoom);
        [$withRoom] = $this->tenant();

        $tenants = $this->actingAs($admin)->get('/admin/tenants')->assertOk()
            ->assertSee('id="tenant-room-filter"', false)
            ->viewData('tenants');

        $firstNoRoom = $tenants->search(fn ($t) => $t->room_id === null);
        $lastWithRoom = $tenants->keys()->filter(fn ($i) => $tenants[$i]->room_id !== null)->last();
        $this->assertNotFalse($firstNoRoom);
        $this->assertLessThan($firstNoRoom, $lastWithRoom, 'A tenant without a room is listed before one with a room');
    }
}
