<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomChangeRequest;
use App\Models\StayExtensionRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Guards against double billing / double application in the payment flows.
 *
 * Needs a MySQL database that already has the app's tables (the migrations
 * cannot build a fresh schema: tour_hotspots is never created). Each test
 * runs in a transaction that is rolled back. Example:
 *   DB_CONNECTION=mysql DB_DATABASE=jlm_cozy_cabin_phpunit php artisan test --filter=PaymentDuplicationTest
 */
class PaymentDuplicationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Needs a MySQL test database with the app schema (see class doc).');
        }
        $this->withoutMiddleware([ValidateCsrfToken::class, \App\Http\Middleware\EnsureOnboardingComplete::class]);
        // Only the app's broadcast events: a bare Event::fake() would also
        // swallow Eloquent model events (e.g. the reference-number hook).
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
    }

    // ── helpers ────────────────────────────────────────────────

    private function room(string $number, string $type = 'Bedspace', float $rent = 550): Room
    {
        return Room::create([
            'room_number' => $number,
            'room_type'   => $type,
            'floor'       => 1,
            'total_beds'  => 4,
            'daily_rent'  => $rent,
            'status'      => 'Available',
        ]);
    }

    /** An approved tenant staying in $room until $checkOut. */
    private function tenantIn(Room $room, string $checkOut = '+10 days'): array
    {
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
            'room_bed_id'        => 'B1-U',
            'check_in'           => now()->subDays(2)->toDateString(),
            'check_out'          => now()->modify($checkOut)->toDateString(),
            'total_charges'      => 1100,
            'reservation_fee'    => 1100,
            'remaining'          => 0,
            'status'             => 'Approved',
        ]);

        $tenant = Tenant::updateOrCreate(['user_id' => $user->id], [
            'room_id'                 => $room->id,
            'approved_reservation_id' => $reservation->id,
            'rent_rate'               => 550,
            'status'                  => 'active',
        ]);

        return [$user, $tenant->fresh(), $reservation];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /** The upfront-paid fee invoice a tenant submits with a request. */
    private function paidFeeInvoice(Tenant $tenant, string $ref, float $amount): Invoice
    {
        return Invoice::create([
            'transaction_no' => Invoice::generateTransactionNo(),
            'tenant_id'      => $tenant->id,
            'tenant_name'    => 'Tenant',
            'room_number'    => '201',
            'description'    => "Service fee (Ref: {$ref})",
            'total_amount'   => $amount,
            'amount_paid'    => $amount,
            'balance'        => 0,
            'due_date'       => now()->toDateString(),
            'payment_method' => 'GCash',
            'status'         => 'Pending',
        ]);
    }

    // ── reference matching ─────────────────────────────────────

    public function test_for_ref_does_not_match_longer_references(): void
    {
        [, $tenant] = $this->tenantIn($this->room('101'));
        $a = $this->paidFeeInvoice($tenant, '#RSV-100', 100);
        $b = $this->paidFeeInvoice($tenant, '#RSV-1000', 100);

        $this->assertSame([$a->id], Invoice::forRef('#RSV-100')->pluck('id')->all());
        $this->assertSame([$b->id], Invoice::withoutRef('#RSV-100')->pluck('id')->all());
    }

    public function test_reference_numbers_follow_the_id_even_after_a_delete(): void
    {
        [, $tenant] = $this->tenantIn($this->room('101'));
        $make = fn () => StayExtensionRequest::create([
            'reference_no'        => StayExtensionRequest::generateReferenceNo(),
            'tenant_id'           => $tenant->id,
            'current_lease_end'   => now()->toDateString(),
            'requested_lease_end' => now()->addDays(3)->toDateString(),
            'extension_days'      => 3,
            'reason'              => 'x',
            'status'              => 'Pending',
        ]);

        $make();
        $make()->delete(); // next max(id)+1 guess now lags the real id
        $third = $make();

        $this->assertSame('#SE-' . $third->id, $third->fresh()->reference_no);
    }

    // ── room change ────────────────────────────────────────────

    public function test_approving_a_prepaid_room_change_does_not_bill_again_and_only_once(): void
    {
        $old = $this->room('101');
        $new = $this->room('201');
        [, $tenant] = $this->tenantIn($old);

        $rc = RoomChangeRequest::create([
            'reference_no'      => RoomChangeRequest::generateReferenceNo(),
            'tenant_id'         => $tenant->id,
            'current_room_id'   => $old->id,
            'requested_room_id' => $new->id,
            'current_room'      => '101',
            'requested_room'    => 'Room 201',
            'availability'      => 'AVAILABLE',
            'reason'            => 'quieter',
            'status'            => 'Pending',
        ])->fresh();
        $this->paidFeeInvoice($tenant, $rc->reference_no, 5500);

        $admin = $this->admin();
        $this->actingAs($admin)->postJson("/admin/services/room-change/{$rc->id}/approve")->assertOk();
        $this->actingAs($admin)->postJson("/admin/services/room-change/{$rc->id}/approve")->assertStatus(422);

        $this->assertSame(1, Invoice::forRef($rc->reference_no)->count(), 'no second fee invoice');
        $this->assertSame(1, Reservation::where('user_id', $tenant->user_id)->where('status', 'Approved')->count());
        $this->assertSame($new->id, $tenant->fresh()->room_id);
    }

    public function test_room_change_without_a_prepaid_invoice_is_billed_to_the_real_check_out(): void
    {
        $old = $this->room('101');
        $new = $this->room('201', 'Bedspace', 600);
        [, $tenant] = $this->tenantIn($old, '+5 days');

        $rc = RoomChangeRequest::create([
            'reference_no'      => RoomChangeRequest::generateReferenceNo(),
            'tenant_id'         => $tenant->id,
            'current_room_id'   => $old->id,
            'requested_room_id' => $new->id,
            'current_room'      => '101',
            'requested_room'    => 'Room 201',
            'reason'            => 'x',
            'status'            => 'Pending',
        ])->fresh();

        $this->actingAs($this->admin())->postJson("/admin/services/room-change/{$rc->id}/approve")->assertOk();

        $invoice = Invoice::forRef($rc->reference_no)->sole();
        $this->assertSame(5, (int) $invoice->days, 'today → check-out, not a 30-day fallback');
        $this->assertEquals(3000, (float) $invoice->total_amount);
    }

    // ── billing ────────────────────────────────────────────────

    public function test_verifying_a_payment_twice_does_not_double_count(): void
    {
        [, $tenant] = $this->tenantIn($this->room('101'));
        $invoice = Invoice::create([
            'transaction_no' => Invoice::generateTransactionNo(),
            'tenant_id'      => $tenant->id,
            'tenant_name'    => 'Tenant',
            'room_number'    => '101',
            'description'    => 'Monthly rent',
            'total_amount'   => 1000,
            'amount_paid'    => 0,
            'pending_amount' => 1000,
            'balance'        => 1000,
            'due_date'       => now()->toDateString(),
            'payment_method' => 'GCash',
            'status'         => 'Pending',
        ]);

        $admin = $this->admin();
        $this->actingAs($admin)->postJson("/admin/billing/{$invoice->transaction_no}/verify-payment")->assertOk();
        $this->actingAs($admin)->postJson("/admin/billing/{$invoice->transaction_no}/verify-payment")->assertStatus(422);

        $this->assertEquals(1000, (float) $invoice->fresh()->amount_paid);
        $this->assertSame('Paid', $invoice->fresh()->status);
    }

    public function test_verifying_an_extension_fee_after_services_approval_does_not_extend_twice(): void
    {
        [, $tenant, $reservation] = $this->tenantIn($this->room('101'), '+5 days');
        $originalEnd = $reservation->check_out->toDateString();

        $se = StayExtensionRequest::create([
            'reference_no'        => StayExtensionRequest::generateReferenceNo(),
            'tenant_id'           => $tenant->id,
            'room_id'             => $tenant->room_id,
            'current_lease_end'   => $originalEnd,
            'requested_lease_end' => now()->addDays(8)->toDateString(),
            'extension_days'      => 3,
            'reason'              => 'x',
            'status'              => 'Pending',
        ])->fresh();
        $fee = $this->paidFeeInvoice($tenant, $se->reference_no, 1650);

        $admin = $this->admin();
        $this->actingAs($admin)->postJson("/admin/services/stay-extension/{$se->id}/approve")->assertOk();
        $this->assertSame(1, Invoice::forRef($se->reference_no)->count(), 'reuses the prepaid invoice');

        $this->actingAs($admin)->postJson("/admin/billing/{$fee->transaction_no}/verify-payment")->assertOk();

        $this->assertSame(now()->addDays(8)->toDateString(), $reservation->fresh()->check_out->toDateString());
        $this->assertSame('Approved', $se->fresh()->status);
    }

    // ── tenant pay ─────────────────────────────────────────────

    public function test_paying_a_reservation_balance_twice_is_refused(): void
    {
        [$user, , $reservation] = $this->tenantIn($this->room('101'));
        $reservation->update(['remaining' => 500]);

        $payload = ['invoice_ref' => $reservation->reference_no, 'payment_method' => 'gcash', 'reference_number' => 'ABC123'];

        $this->actingAs($user)->postJson('/tenants/home/pay', $payload)->assertOk();
        $this->actingAs($user)->postJson('/tenants/home/pay', $payload)->assertStatus(409);

        $this->assertSame(1, Invoice::forRef($reservation->reference_no)->where('description', 'like', 'Reservation balance%')->count());
    }
}
