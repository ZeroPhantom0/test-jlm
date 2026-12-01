<?php
// app/Services/BillingService.php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;

class BillingService
{
    /**
     * The canonical list of "amount due" sources for a tenant.
     *
     * Returns an array of normalized "due" items combining:
     *   - Invoices with status in (Unpaid, Partial, Overdue)
     *   - Approved reservation `remaining` (only the unbilled portion)
     *
     * Each item shape:
     *   [
     *     'kind'       => 'invoice' | 'reservation-remaining',
     *     'reference'  => string  (transaction_no or reservation reference_no),
     *     'invoice_id' => ?int,
     *     'reservation_id' => ?int,
     *     'title'      => string,
     *     'description'=> string,
     *     'amount'     => float,  (what's still owed)
     *     'total'      => float,
     *     'paid'       => float,
     *     'balance'    => float,  (same as amount)
     *     'due_date'   => ?Carbon,
     *     'status'     => string,
     *     'invoice'    => ?Invoice,
     *     'reservation'=> ?Reservation,
     *   ]
     */
    public function duesForTenant(?Tenant $tenant): array
    {
        if (!$tenant) {
            return [];
        }

        $dues = [];

        // 1. Outstanding invoices
        $unpaid = Invoice::where('tenant_id', $tenant->id)
            ->whereIn('status', ['Unpaid', 'Partial', 'Overdue'])
            ->orderBy('due_date')
            ->get();

        foreach ($unpaid as $inv) {
            $dues[] = [
                'kind'           => 'invoice',
                'reference'      => $inv->transaction_no,
                'invoice_id'     => $inv->id,
                'reservation_id' => null,
                'title'          => $inv->description,
                'description'    => $inv->description,
                'amount'         => (float) $inv->balance,
                'total'          => (float) $inv->total_amount,
                'paid'           => (float) $inv->amount_paid,
                'balance'        => (float) $inv->balance,
                'due_date'       => $inv->due_date,
                'status'         => $inv->status,
                'invoice'        => $inv,
                'reservation'    => null,
            ];
        }

        // 2. Reservation remaining (unbilled portion only)
        $approved = $tenant->approvedReservation;

        if ($approved
            && $approved->status === 'Approved'
            && (float) $approved->remaining > 0) {

            // How much of the remaining has already been invoiced?
            $billedRemaining = (float) Invoice::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($approved) {
                    $q->where('description', 'like', '%remaining%')
                      ->orWhere(fn ($ref) => $ref->forRef($approved->reference_no));
                })
                ->sum('balance');

            $unbilledRemaining = max(0, (float) $approved->remaining - $billedRemaining);

            if ($unbilledRemaining > 0.005) {
                $dues[] = [
                    'kind'           => 'reservation-remaining',
                    'reference'      => $approved->reference_no,
                    'invoice_id'     => null,
                    'reservation_id' => $approved->id,
                    'title'          => 'Remaining Balance — Reservation ' . $approved->reference_no,
                    'description'    => 'Unpaid balance from reservation ' . $approved->reservation_number,
                    'amount'         => $unbilledRemaining,
                    'total'          => (float) $approved->total_charges,
                    'paid'           => (float) $approved->reservation_fee,
                    'balance'        => $unbilledRemaining,
                    'due_date'       => $approved->check_in,
                    'status'         => 'Unpaid',
                    'invoice'        => null,
                    'reservation'    => $approved,
                ];
            }
        }

        return $dues;
    }

    /**
     * Total outstanding balance for a tenant.
     */
    public function totalDue(?Tenant $tenant): float
    {
        return collect($this->duesForTenant($tenant))
            ->sum(fn ($d) => $d['amount']);
    }

    /**
     * Total amount collected from a tenant (Paid invoices only).
     */
    public function totalPaid(?Tenant $tenant): float
    {
        if (!$tenant) {
            return 0.0;
        }

        return (float) Invoice::where('tenant_id', $tenant->id)
            ->where('status', 'Paid')
            ->sum('amount_paid');
    }

    /**
     * Convert a reservation-remaining due into an Unpaid invoice so it
     * becomes a real billing record the tenant can pay via the modal.
     *
     * Idempotent — safe to call multiple times.
     */
    public function materializeReservationRemaining(Reservation $reservation, ?Tenant $tenant): ?Invoice
    {
        if ((float) $reservation->remaining <= 0) {
            return null;
        }

        // Already invoiced?
        $existing = Invoice::where('tenant_id', $tenant?->id)
            ->where(function ($q) use ($reservation) {
                $q->where('description', 'like', '%remaining%')
                  ->orWhere(fn ($ref) => $ref->forRef($reservation->reference_no));
            })
            ->first();

        if ($existing) {
            return $existing;
        }

        $roomNumber = $reservation->room?->room_number
            ?? $reservation->desired_room
            ?? 'N/A';

        $days = $reservation->stay_duration ?? 1;
        $rate = (float) ($reservation->room?->daily_rent
            ?? ($reservation->total_charges / max($days, 1)));

        return Invoice::create([
            'transaction_no' => Invoice::generateTransactionNo(),
            'tenant_id'      => $tenant?->id,
            'room_id'        => $reservation->room_id,
            'tenant_name'    => $reservation->tenant_name,
            'room_number'    => $roomNumber,
            'description'    => 'Remaining Balance — Reservation ' . $reservation->reference_no,
            'check_in'       => $reservation->check_in,
            'check_out'      => $reservation->check_out,
            'rate_per_day'   => $rate,
            'days'           => $days,
            'total_amount'   => (float) $reservation->total_charges,
            'amount_paid'    => (float) $reservation->reservation_fee,
            'balance'        => (float) $reservation->remaining,
            'due_date'       => now()->addDays(7)->toDateString(),
            'payment_method' => $reservation->payment_method ?? 'Not Set',
            'status'         => 'Unpaid',
        ]);
    }

    // ============================================================
    // SUBMITTED (UNVERIFIED) PAYMENTS
    // ============================================================

    /**
     * Amount the tenant submitted on a Pending invoice that is waiting for
     * verification. A remaining-balance payment is kept in pending_amount;
     * older flows (reservation down payment, service requests) put the
     * submitted amount straight into amount_paid.
     */
    public static function submittedAmount(Invoice $invoice): float
    {
        return (float) $invoice->pending_amount > 0
            ? (float) $invoice->pending_amount
            : (float) $invoice->amount_paid;
    }

    /**
     * Fields that undo a submission (tenant cancelled / admin rejected):
     * back to Partial if something was already verified, otherwise Unpaid.
     */
    public static function revertSubmission(Invoice $invoice): array
    {
        if ((float) $invoice->pending_amount > 0) {
            $paid = (float) $invoice->amount_paid;
        } else {
            // Old-style submission where amount_paid already included it
            $paid = max(0, (float) $invoice->amount_paid - (float) $invoice->balance);
        }

        return [
            'status'         => $paid > 0 ? 'Partial' : 'Unpaid',
            'amount_paid'    => $paid,
            'pending_amount' => 0,
        ];
    }

    // ============================================================
    // RECEIPT ARCHIVING (soft-delete support)
    // ============================================================

    /**
     * Move a receipt/proof file from the public disk into a private
     * archive directory instead of deleting it.
     *
     * Returns the new relative path (inside storage/app/private/rejected/)
     * or null if the source file didn't exist.
     *
     * Safe to call repeatedly — if the file is already gone, returns null.
     */
    public static function archiveReceipt(?string $path): ?string
    {
        return self::doArchiveReceipt($path);
    }

    /**
     * Remove the still-unverified invoice(s) of a room change / stay extension
     * request (ref like "#RC-12" / "#SE-4") when that request is cancelled,
     * rejected or deleted, so a withdrawn request can't be "verified" from
     * Billing. Receipts are archived, not destroyed. Verified (Paid/Partial)
     * invoices are never touched.
     *
     * Matching is exact: "#RC-1" does not match "#RC-11".
     *
     * @return int[] ids of the removed invoices
     */
    /**
     * The GCash receipts uploaded against a reservation / room change / stay
     * extension (one per invoice that still has one), for the admin modals.
     *
     * @return array<int, array{url: string, receipt_no: ?string, amount: string, transaction_no: string, status: string, uploaded: ?string}>
     */
    public static function proofsForRef(?string $ref): array
    {
        return self::invoicesForRef($ref)
            ->filter(fn (Invoice $inv) => filled($inv->receipt_path))
            ->map(fn (Invoice $inv) => [
                'url'            => Storage::url($inv->receipt_path),
                'receipt_no'     => $inv->receipt_no,
                'amount'         => number_format(self::submittedAmount($inv) ?: (float) $inv->total_amount, 2),
                'transaction_no' => $inv->transaction_no,
                'status'         => $inv->status,
                'uploaded'       => $inv->updated_at?->format('M d, Y · g:i A'),
            ])
            ->values()
            ->all();
    }

    /**
     * The payment behind a room change / stay extension, for the tenant's
     * "Request Details" modal. Null when no invoice carries the reference
     * (e.g. withdrawn with a cancelled request).
     */
    public static function paymentSummaryForRef(?string $ref): ?array
    {
        $inv = self::invoicesForRef($ref)->last();
        if (! $inv) {
            return null;
        }

        return [
            'transaction_no' => $inv->transaction_no,
            'method'         => $inv->payment_method ?: 'GCash',
            'receipt_no'     => $inv->receipt_no,
            'total'          => (float) $inv->total_amount,
            'paid'           => self::submittedAmount($inv) ?: (float) $inv->total_amount,
            'balance'        => (float) $inv->balance,
            'status'         => $inv->status,
            'date_paid'      => $inv->date_paid ? \Carbon\Carbon::parse($inv->date_paid)->format('M j, Y') : null,
            'proof_url'      => $inv->receipt_path ? Storage::url($inv->receipt_path) : null,
        ];
    }

    /**
     * Invoices whose description carries exactly this reference ("#SE-1"
     * must not match "#SE-12"). Soft-deleted invoices are excluded.
     *
     * @return \Illuminate\Support\Collection<int, Invoice>
     */
    public static function invoicesForRef(?string $ref, ?array $statuses = null)
    {
        if (! $ref) {
            return collect();
        }

        return Invoice::query()
            ->forRef($ref)
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->orderBy('id')
            ->get();
    }

    /**
     * Verify the submitted (Pending) payment(s) on the invoices of a
     * reservation / room change / stay extension, the same way Billing's
     * "Verify" does: a remaining-balance payment moves into amount_paid, then
     * the status follows the money (Paid / Partial / Unpaid).
     *
     * Used when the request is approved from its own page, so Billing never
     * keeps showing "Verify" for something that is already approved.
     * Must run inside the caller's DB transaction.
     *
     * @return int[] ids of the invoices that changed
     */
    public static function confirmPendingInvoices(?string $ref, ?int $adminId): array
    {
        $ids = [];

        foreach (self::invoicesForRef($ref, ['Pending']) as $inv) {
            $inv = Invoice::whereKey($inv->id)->lockForUpdate()->first();
            if (! $inv || $inv->status !== 'Pending') {
                continue;
            }

            $total = (float) $inv->total_amount;
            $paid  = min($total, (float) $inv->amount_paid + (float) $inv->pending_amount);

            [$status, $balance] = match (true) {
                $paid <= 0              => ['Unpaid', $total],
                $paid + 0.005 >= $total => ['Paid', 0.0],
                default                 => ['Partial', round($total - $paid, 2)],
            };

            $inv->update([
                'amount_paid'    => $paid,
                'pending_amount' => 0,
                'balance'        => $balance,
                'status'         => $status,
                'date_paid'      => $status !== 'Unpaid' ? ($inv->date_paid ?? now()->toDateString()) : null,
                'verified_by'    => $status !== 'Unpaid' ? $adminId : null,
                'verified_at'    => $status !== 'Unpaid' ? now() : null,
            ]);

            $ids[] = $inv->id;
        }

        return $ids;
    }

    public static function voidServiceRequestInvoices(?string $ref): array
    {
        $invoices = self::invoicesForRef($ref, ['Pending', 'Unpaid']);

        $ids = [];
        foreach ($invoices as $inv) {
            if ($inv->receipt_path) {
                self::archiveReceipt($inv->receipt_path);
            }
            $ids[] = $inv->id;
            $inv->delete();
        }

        return $ids;
    }

    /** Broadcast invoice changes so Admin Billing / tenant pages refresh live. */
    public static function broadcastInvoiceChange(string $action, array $ids): void
    {
        try {
            if (count($ids) === 1) {
                event(new \App\Events\InvoiceUpdated($action, $ids[0]));
            } elseif (count($ids) > 1) {
                event(new \App\Events\InvoiceUpdated($action, null));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function doArchiveReceipt(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $public = Storage::disk('public');

        if (!$public->exists($path)) {
            return null;
        }

        $filename = basename($path);
        $archived = 'rejected/' . now()->format('Y/m') . '/' . $filename;

        // Copy contents to private disk, then remove from public.
        Storage::disk('local')->put($archived, $public->get($path));
        $public->delete($path);

        return $archived;
    }

    /**
     * Archive a reservation's uploaded proof-of-payment file.
     * Delegates to archiveReceipt() so both use the same archive layout.
     */
    public static function archiveProofOfPayment(?string $path): ?string
    {
        return self::archiveReceipt($path);
    }
}