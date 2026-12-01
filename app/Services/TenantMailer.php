<?php
// app/Services/TenantMailer.php

namespace App\Services;

use App\Mail\InvoiceIssuedMail;
use App\Mail\PaymentApprovedMail;
use App\Mail\PaymentRejectedMail;
use App\Mail\ReservationApprovedMail;
use App\Mail\ReservationRejectedMail;
use App\Mail\ServiceRequestDecisionMail;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\RoomChangeRequest;
use App\Models\StayExtensionRequest;
use App\Models\Tenant;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * One place for the tenant emails sent when the admin decides on something,
 * so every screen sends the same mail for the same event:
 *
 *   Reservations page / Billing "Verify"     → reservation approved / rejected
 *   Services page / Billing "Verify"/"Reject" → room change / stay extension approved / rejected
 *   any of them                              → payment approved / rejected, new invoice
 *
 * Mail is queued once the surrounding DB transaction commits (immediately
 * when there is none), and the same email is never sent twice per request.
 */
class TenantMailer
{
    /** @var array<string,bool> keys already sent during this request */
    private static array $sent = [];

    // ── Reservations ─────────────────────────────────────────────

    public static function reservationApproved(Reservation $reservation): void
    {
        self::dispatch('rsv-approved-' . $reservation->id, self::reservationEmail($reservation),
            fn () => new ReservationApprovedMail($reservation->fresh() ?? $reservation));
    }

    public static function reservationRejected(Reservation $reservation, ?string $notes = null): void
    {
        self::dispatch('rsv-rejected-' . $reservation->id, self::reservationEmail($reservation),
            fn () => new ReservationRejectedMail($reservation->fresh() ?? $reservation, $notes));
    }

    // ── Services (room change / stay extension) ──────────────────

    public static function roomChange(RoomChangeRequest $req, string $decision, ?string $notes = null): void
    {
        $req->loadMissing('tenant.user');
        $rows = array_filter([
            'From'          => $req->current_room ? 'Room ' . preg_replace('/^Room\s+/i', '', (string) $req->current_room) : null,
            'To'            => $req->requested_room ? 'Room ' . preg_replace('/^Room\s+/i', '', (string) $req->requested_room) : null,
            'Occupants'     => $req->num_occupants ? (string) $req->num_occupants : null,
        ]);

        self::service('Room Change', $req, $decision, $rows, $notes);
    }

    public static function stayExtension(StayExtensionRequest $req, string $decision, ?string $notes = null): void
    {
        $req->loadMissing('tenant.user');
        $rows = array_filter([
            'Current Check-out' => $req->current_lease_end?->format('M d, Y'),
            'New Check-out'     => $req->requested_lease_end?->format('M d, Y'),
            'Extra Days'        => $req->extension_days ? $req->extension_days . ' day' . ($req->extension_days === 1 ? '' : 's') : null,
        ]);

        self::service('Stay Extension', $req, $decision, $rows, $notes);
    }

    /** Room change / stay extension found from an invoice's "#RC-…" / "#SE-…" reference. */
    public static function serviceForInvoice(Invoice $invoice, string $decision, ?string $notes = null): void
    {
        $desc = (string) $invoice->description;
        if (preg_match('/#RC-\d+/', $desc, $m) && ($req = RoomChangeRequest::where('reference_no', $m[0])->first())) {
            self::roomChange($req, $decision, $notes);
        }
        if (preg_match('/#SE-\d+/', $desc, $m) && ($req = StayExtensionRequest::where('reference_no', $m[0])->first())) {
            self::stayExtension($req, $decision, $notes);
        }
    }

    // ── Invoices ─────────────────────────────────────────────────

    public static function invoiceIssued(?Invoice $invoice): void
    {
        if (! $invoice || $invoice->status === 'Paid') {
            return; // nothing to pay → the approval email covers it
        }
        self::dispatch('inv-issued-' . $invoice->id, self::invoiceEmail($invoice),
            fn () => new InvoiceIssuedMail($invoice->fresh() ?? $invoice));
    }

    public static function paymentApproved(?Invoice $invoice): void
    {
        if (! $invoice) return;
        self::dispatch('inv-approved-' . $invoice->id, self::invoiceEmail($invoice),
            fn () => new PaymentApprovedMail($invoice->fresh() ?? $invoice));
    }

    /** @param int[] $ids */
    public static function paymentsApproved(array $ids): void
    {
        foreach (Invoice::whereIn('id', $ids)->get() as $inv) {
            if (in_array($inv->status, ['Paid', 'Partial'], true)) {
                self::paymentApproved($inv);
            }
        }
    }

    /** Works for an invoice that was deleted with the rejection: sent from memory then. */
    public static function paymentRejected(?Invoice $invoice, string $reason = ''): void
    {
        if (! $invoice) return;
        $email = self::invoiceEmail($invoice);
        $key   = 'inv-rejected-' . $invoice->id;
        if (! $email || isset(self::$sent[$key])) return;
        self::$sent[$key] = true;

        self::afterCommit(function () use ($invoice, $email, $reason) {
            $fresh = $invoice->fresh();
            $fresh
                ? Mail::to($email)->queue(new PaymentRejectedMail($fresh, $reason))
                // A queued mail could not reload a deleted invoice
                : Mail::to($email)->sendNow(new PaymentRejectedMail($invoice, $reason));
        });
    }

    // ── Internals ────────────────────────────────────────────────

    private static function service(string $type, $req, string $decision, array $rows, ?string $notes): void
    {
        $email = $req->tenant?->user?->email;
        $details = [
            'type'      => $type,
            'decision'  => $decision === 'approved' ? 'approved' : 'rejected',
            'name'      => $req->tenant?->user?->name ?? 'there',
            'reference' => (string) $req->reference_no,
            'rows'      => $rows,
            'notes'     => $notes ?: $req->admin_notes,
        ];

        self::dispatch(strtolower(str_replace(' ', '-', $type)) . '-' . $details['decision'] . '-' . $req->id, $email,
            fn () => new ServiceRequestDecisionMail($details));
    }

    private static function dispatch(string $key, ?string $email, \Closure $make): void
    {
        if (! $email || isset(self::$sent[$key])) {
            return;
        }
        self::$sent[$key] = true;

        self::afterCommit(function () use ($email, $make) {
            /** @var Mailable $mail */
            $mail = $make();
            Mail::to($email)->queue($mail);
        });
    }

    /** Run after the current transaction commits (right away when there is none); never throws. */
    private static function afterCommit(\Closure $send): void
    {
        $safe = function () use ($send) {
            try {
                $send();
            } catch (\Throwable $e) {
                report($e);
            }
        };

        DB::transactionLevel() > 0 ? DB::afterCommit($safe) : $safe();
    }

    private static function reservationEmail(Reservation $r): ?string
    {
        return $r->email ?: $r->user?->email;
    }

    private static function invoiceEmail(Invoice $invoice): ?string
    {
        if (! $invoice->tenant_id) return null;

        return Tenant::join('users', 'tenants.user_id', '=', 'users.id')
            ->where('tenants.id', $invoice->tenant_id)
            ->value('users.email');
    }
}
