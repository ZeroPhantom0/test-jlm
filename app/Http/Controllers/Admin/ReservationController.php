<?php
// app/Http/Controllers/Admin/ReservationController.php

namespace App\Http\Controllers\Admin;

use App\Support\InputRules;
use App\Events\InvoiceUpdated;
use App\Events\ReservationUpdated;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Mail\ReservationApprovedMail;
use App\Mail\ReservationRejectedMail;
use Illuminate\Support\Facades\Mail;
use App\Services\SmsService;

class ReservationController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'search' => InputRules::search(),
            'status' => ['nullable', 'string', 'max:30'],
        ]);
        $filters = $request->only(['search', 'status']);

        $reservations = Reservation::filter($filters)
            ->where('status', 'Pending')
            ->latest()
            ->get();

        $metrics = [
            'total'    => Reservation::count(),
            'pending'  => Reservation::pending()->count(),
            'approved' => Reservation::approved()->count(),
            'rejected' => Reservation::rejected()->count(),
            'expired'  => Reservation::expired()->count(),
        ];

        $reservationsForReact = $reservations->mapWithKeys(function ($res) {
            return [$res->reference_no => $res->toReactArray()];
        })->toArray();

        return view('admin.reservations', compact(
            'reservations',
            'metrics',
            'filters',
            'reservationsForReact'
        ));
    }

    public function data(Request $request)
    {
        $request->validate([
            'search' => InputRules::search(),
            'status' => ['nullable', 'string', 'max:30'],
        ]);
        $filters = $request->only(['search', 'status']);

        $reservations = Reservation::filter($filters)
            ->where('status', 'Pending')
            ->latest()
            ->get();

        $metrics = [
            'total'    => Reservation::count(),
            'pending'  => Reservation::pending()->count(),
            'approved' => Reservation::approved()->count(),
            'rejected' => Reservation::rejected()->count(),
            'expired'  => Reservation::expired()->count(),
        ];

        $rows = $reservations->map(fn(Reservation $res) => [
            'id'                  => $res->id,
            'reference_no'        => $res->reference_no,
            'tenant_name'         => $res->tenant_name,
            'tenant_initial'      => $res->tenant_initial,
            'avatar_bg'           => $res->avatar_bg,
            'avatar_color'        => $res->avatar_color,
            'email'               => $res->email,
            'phone'               => $res->phone,
            'desired_room'        => $res->desired_room,
            'formatted_check_in'  => $res->formatted_check_in,
            'formatted_check_out' => $res->formatted_check_out,
            'check_out_is_null'   => is_null($res->check_out),
            'formatted_fee'       => $res->formatted_fee,
            'created_at'          => $res->created_at?->format('M d, Y'),
            'status'              => $res->status,
            'status_class'        => $res->status_class,
            'status_icon'         => $res->status_icon,
        ])->values();

        $reactMap = $reservations->mapWithKeys(
            fn(Reservation $res) => [$res->reference_no => $res->toReactArray()]
        )->toArray();

        return response()->json([
            'rows'    => $rows,
            'metrics' => $metrics,
            'react'   => $reactMap,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id'          => ['nullable', 'integer', 'exists:users,id'],
            'room_id'          => ['nullable', 'integer', 'exists:rooms,id'],
            'tenant_name'      => InputRules::name(),
            // reservations.email column is varchar(120)
            'email'            => InputRules::email(true, 120),
            'phone'            => InputRules::phone(),
            'desired_room'     => InputRules::text(120),
            'room_bed_id'      => InputRules::text(InputRules::ROOM_LABEL, false),
            'check_in'         => ['required', 'date', 'before:+2 years'],
            'check_out'        => ['nullable', 'date', 'after:check_in', 'before:+3 years'],
            'move_in'          => ['nullable', 'date', 'before:+2 years'],
            'total_charges'    => InputRules::money(),
            'reservation_fee'  => [...InputRules::money(false), 'lte:total_charges'],
            'payment_option'   => ['nullable', Rule::in(['Down Payment', 'Full Payment'])],
            'payment_method'   => ['nullable', Rule::in(['Not Set', 'GCash', 'Over The Counter', 'Bank Transfer'])],
            'remaining'        => [...InputRules::money(false), 'lte:total_charges'],
            'request_details'  => InputRules::text(InputRules::NOTES, false),
        ]);

        $avatar = Reservation::makeAvatar($validated['tenant_name']);

        $reservation = Reservation::create([
            ...$validated,
            'reference_no'       => Reservation::generateReferenceNo(),
            'reservation_number' => Reservation::generateReservationNumber(),
            'tenant_initial'     => $avatar['initial'],
            'avatar_bg'          => $avatar['bg'],
            'avatar_color'       => $avatar['color'],
            'reservation_fee'    => $validated['reservation_fee'] ?? 500,
            'payment_option'     => $validated['payment_option'] ?? 'Down Payment',
            'payment_method'     => $validated['payment_method'] ?? 'GCash',
            'remaining'          => $validated['remaining'] ?? 0,
            'status'             => 'Pending',
        ]);

        AuditLogger::log([
            'action'       => 'CREATE',
            'module'       => 'RESERVATIONS',
            'description'  => 'Created reservation ' . $reservation->reference_no
                . ' for ' . $reservation->tenant_name,
            'subject_type' => Reservation::class,
            'subject_id'   => $reservation->id,
        ]);

        event(new ReservationUpdated('created', $reservation->id));

        return response()->json([
            'success' => true,
            'message' => 'Reservation created successfully.',
            'data'    => $reservation->toReactArray(),
        ]);
    }

    public function show(Reservation $reservation)
    {
        return response()->json([
            'success' => true,
            'data'    => $reservation->toReactArray(),
        ]);
    }

    public function update(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'admin_notes' => InputRules::text(InputRules::NOTES, false),
            'status'      => ['sometimes', Rule::in(['Pending', 'Approved', 'Rejected', 'Expired'])],
        ]);

        if (isset($validated['status']) && in_array($validated['status'], ['Approved', 'Rejected'])) {
            $validated['processed_by'] = $request->user()->id;
            $validated['processed_at'] = now();
        }

        $reservation->update($validated);

        AuditLogger::log([
            'action'       => 'UPDATE',
            'module'       => 'RESERVATIONS',
            'description'  => 'Updated reservation ' . $reservation->reference_no
                . ' (' . $reservation->tenant_name . ')',
            'subject_type' => Reservation::class,
            'subject_id'   => $reservation->id,
        ]);

        event(new ReservationUpdated('updated', $reservation->id));

        return response()->json([
            'success' => true,
            'message' => 'Reservation updated successfully.',
            'data'    => $reservation->fresh()->toReactArray(),
        ]);
    }

    public function approve(Request $request, Reservation $reservation)
    {
        // Guard clause: Prevent approving if it's a walk-in reservation not linked to a user
        if (!$reservation->user_id) {
            return response()->json([
                'message' => 'Cannot approve this reservation because it is not linked to a registered User account. Please link a user first to ensure billing works correctly.',
            ], 422);
        }

        $validated = $request->validate([
            'admin_notes' => InputRules::text(InputRules::NOTES, false),
        ]);

        if (
            in_array($reservation->room?->room_type, ['Bedspace', 'Barkada Room'], true)
            && $reservation->room_bed_id
        ) {
            $in  = $reservation->check_in;
            $out = $reservation->check_out;

            $conflict = Reservation::where('room_id', $reservation->room_id)
                ->where('room_bed_id', $reservation->room_bed_id)
                ->where('id', '!=', $reservation->id)
                ->where('status', 'Approved')
                ->when($in && $out, function ($q) use ($in, $out) {
                    $q->whereDate('check_in', '<', $out->toDateString())
                        ->where(function ($q2) use ($in) {
                            $q2->whereDate('check_out', '>', $in->toDateString())
                                ->orWhereNull('check_out');
                        });
                })
                ->exists();

            if ($conflict) {
                return response()->json([
                    'message' => 'That bed slot was approved for another reservation. Reject this one or ask the tenant to pick a different bed.',
                ], 422);
            }
        }

        $settledInvoice = null;

        DB::transaction(function () use ($request, $reservation, $validated, &$settledInvoice) {

            // 1. Ensure we have a valid bed ID format for the Room model to read
            $bedId = $reservation->room_bed_id;
            if (in_array($reservation->room?->room_type, ['Bedspace', 'Barkada Room']) && !$bedId) {
                // If the admin didn't select a bed, assign the first available one
                $availableBed = collect($reservation->room->bed_slots)->where('status', 'Available')->first();
                $bedId = $availableBed ? $availableBed['id'] : 'B1-U'; // fallback
            }

            $reservation->update([
                'status'       => 'Approved',
                'room_bed_id'  => $bedId,
                'admin_notes'  => $validated['admin_notes'] ?? $reservation->admin_notes,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);

            // Create/Update the Tenant
            $tenant = Tenant::updateOrCreate(
                ['user_id' => $reservation->user_id],
                [
                    'room_id'                 => $reservation->room_id,
                    'approved_reservation_id' => $reservation->id,
                    // Per-day rate (total_charges is the whole stay)
                    'rent_rate'               => $reservation->dailyRate(),
                    'status'                  => 'active',
                ]
            );

            if ($reservation->room) {
                $reservation->room->syncStatus();
            }

            $settledInvoice = $this->settleReservationInvoice($reservation, $tenant);
        });

        try {
            $email = $reservation->email ?? $reservation->user?->email;
            if ($email) {
                Mail::to($email)->queue(new ReservationApprovedMail($reservation->fresh()));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $phone = $reservation->phone ?? $reservation->user?->phone;

            if ($phone) {
                $phone = preg_replace('/[^0-9]/', '', $phone);
                if (str_starts_with($phone, '0')) {
                    $phone = '63' . substr($phone, 1);
                } elseif (str_starts_with($phone, '63')) {
                    // already good
                } else {
                    $phone = '63' . $phone;
                }

                $msg = "Your reservation {$reservation->reference_no} has been APPROVED. Log in to your portal to view your billing details.";
                $sent = SmsService::send($phone, $msg);

                if (!$sent) {
                    \Illuminate\Support\Facades\Log::warning('SMS failed to send for Reservation Approval', ['phone' => $phone]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        // Remaining-balance reminder: send now if within 3 hours of time-in,
        // otherwise it's scheduled (billing:balance-reminders).
        try {
            app(\App\Services\BalanceReminderService::class)->handleApproval($reservation);
        } catch (\Throwable $e) {
            report($e);
        }

        AuditLogger::log([
            'action'       => 'APPROVE',
            'module'       => 'RESERVATIONS',
            'description'  => 'Approved reservation ' . $reservation->reference_no
                . ' for ' . $reservation->tenant_name
                . ' (' . $reservation->desired_room . ')',
            'subject_type' => Reservation::class,
            'subject_id'   => $reservation->id,
        ]);

        event(new ReservationUpdated('approved', $reservation->id));

        if ($settledInvoice) {
            event(new InvoiceUpdated('created', $settledInvoice->id));
        }

        return response()->json([
            'success' => true,
            'message' => 'Reservation approved.',
            'data'    => $reservation->fresh()->toReactArray(),
        ]);
    }

    public function reject(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'admin_notes' => InputRules::text(InputRules::NOTES, false),
        ]);

        $deletedInvoiceIds = [];

        DB::transaction(function () use ($request, $reservation, $validated, &$deletedInvoiceIds) {
            $reservation->update([
                'status'       => 'Rejected',
                'admin_notes'  => $validated['admin_notes'] ?? $reservation->admin_notes,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);

            if ($reservation->room) {
                $reservation->room->syncStatus();
            }

            $deletedInvoiceIds = $this->deleteInvoicesOnRejection($reservation);
        });

        try {
            $email = $reservation->email ?? $reservation->user?->email;
            if ($email) {
                Mail::to($email)->queue(
                    new ReservationRejectedMail($reservation->fresh(), $validated['admin_notes'] ?? null)
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $phone = $reservation->phone ?? $reservation->user?->phone;

            if ($phone) {
                $phone = preg_replace('/[^0-9]/', '', $phone);
                if (str_starts_with($phone, '0')) {
                    $phone = '63' . substr($phone, 1);
                } elseif (str_starts_with($phone, '63')) {
                    // already good
                } else {
                    $phone = '63' . $phone;
                }

                $msg = "Your reservation {$reservation->reference_no} was DECLINED. Please check your email or portal for the reason.";
                $sent = SmsService::send($phone, $msg);

                if (!$sent) {
                    \Illuminate\Support\Facades\Log::warning('SMS failed to send for Reservation Rejection', ['phone' => $phone]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        AuditLogger::log([
            'action'       => 'REJECT',
            'module'       => 'RESERVATIONS',
            'description'  => 'Rejected reservation ' . $reservation->reference_no
                . ' for ' . $reservation->tenant_name
                . ($validated['admin_notes'] ? ' (' . $validated['admin_notes'] . ')' : ''),
            'status'       => 'warning',
            'subject_type' => Reservation::class,
            'subject_id'   => $reservation->id,
        ]);

        event(new ReservationUpdated('rejected', $reservation->id));

        if (count($deletedInvoiceIds) === 1) {
            event(new InvoiceUpdated('deleted', $deletedInvoiceIds[0]));
        } elseif (count($deletedInvoiceIds) > 1) {
            event(new InvoiceUpdated('deleted', null));
        }

        return response()->json([
            'success' => true,
            'message' => 'Reservation rejected.',
            'data'    => $reservation->fresh()->toReactArray(),
        ]);
    }

    public function destroy(Reservation $reservation)
    {
        AuditLogger::log([
            'action'       => 'DELETE',
            'module'       => 'RESERVATIONS',
            'description'  => 'Deleted reservation ' . $reservation->reference_no
                . ' (' . $reservation->tenant_name . ')',
            'status'       => 'warning',
            'subject_type' => Reservation::class,
            'subject_id'   => $reservation->id,
        ]);

        $reservation->delete();

        event(new ReservationUpdated('deleted', $reservation->id));

        return response()->json([
            'success' => true,
            'message' => 'Reservation deleted successfully.',
        ]);
    }

    // ============================================================
    // HELPERS
    // ============================================================

    private function computeDueDate(?Carbon $checkIn, ?Carbon $checkOut): Carbon
    {
        if (! $checkIn) {
            return now()->addDays(7);
        }

        $out  = $checkOut ?: $checkIn->copy()->addDay();
        $days = max(1, $checkIn->diffInDays($out));

        if ($days <= 1) {
            return $out->copy();
        }
        if ($days <= 6) {
            return $checkIn->copy()->addDays(3);
        }
        if ($days <= 31) {
            return $checkIn->copy()->addDays(7);
        }
        if ($days <= 100) {
            return $checkIn->copy()->addMonths(1);
        }
        if ($days <= 364) {
            return $checkIn->copy()->addMonths(2);
        }
        return $checkIn->copy()->addMonths(3);
    }

    private function settleReservationInvoice(Reservation $reservation, Tenant $tenant): ?Invoice
    {
        $alreadyPaid = Invoice::query()
            ->forRef($reservation->reference_no)
            ->where('status', 'Paid')
            ->exists();

        if ($alreadyPaid) {
            $reservation->update(['remaining' => 0]);
            return null;
        }

        $invoice = Invoice::query()
            ->forRef($reservation->reference_no)
            ->latest()
            ->first();

        $totalCharges = (float) $reservation->total_charges;
        // Approving here verifies what the tenant already sent (the same as
        // Billing's "Verify"), including a later remaining-balance payment that
        // is still waiting in pending_amount.
        $sentOnInvoice = $invoice ? (float) $invoice->amount_paid + (float) $invoice->pending_amount : 0.0;
        $paidAmount    = min($totalCharges, max((float) $reservation->reservation_fee, $sentOnInvoice));
        $remaining     = max(0, round($totalCharges - $paidAmount, 2));

        [$status, $balance] = match (true) {
            $paidAmount <= 0                       => ['Unpaid',  $totalCharges],
            $paidAmount + 0.005 >= $totalCharges   => ['Paid',    0.0],
            default                                => ['Partial', $remaining],
        };

        // The reservation shows what is still owed (tenant + admin modals)
        $reservation->update(['remaining' => $balance]);

        $dueDate = $this->computeDueDate(
            $reservation->check_in,
            $reservation->check_out
        );

        if (! $invoice) {
            $invoice = Invoice::create([
                'transaction_no' => Invoice::generateTransactionNo(),
                'tenant_id'      => $tenant->id, // Guaranteed to have an ID now
                'room_id'        => $reservation->room_id,
                'tenant_name'    => $reservation->tenant_name,
                'room_number'    => $reservation->room?->room_number
                    ?? $reservation->desired_room,
                'description'    => $status === 'Paid'
                    ? 'Reservation Payment — ' . $reservation->reference_no
                    : 'Remaining Balance — Reservation ' . $reservation->reference_no,
                'check_in'       => $reservation->check_in,
                'check_out'      => $reservation->check_out,
                'rate_per_day'   => (float) ($reservation->room?->daily_rent ?? 0),
                'days'           => $reservation->stay_duration ?? 1,
                'total_amount'   => $totalCharges,
                'amount_paid'    => $paidAmount,
                'balance'        => $balance,
                'due_date'       => $dueDate->toDateString(),
                'payment_method' => $reservation->payment_method ?? 'Not Set',
                'status'         => $status,
                'date_paid'      => $status !== 'Unpaid' ? now()->toDateString() : null,
                'verified_by'    => $status !== 'Unpaid' ? Auth::id() : null,
                'verified_at'    => $status !== 'Unpaid' ? now() : null,
            ]);

            return $invoice;
        }

        $invoice->update([
            'tenant_id'    => $tenant->id, // Ensure it links properly on updates too
            'total_amount'   => $totalCharges,
            'amount_paid'    => $paidAmount,
            'pending_amount' => 0,
            'balance'        => $balance,
            'status'         => $status,
            'due_date'       => $invoice->due_date?->toDateString() ?? $dueDate->toDateString(),
            'date_paid'      => $status !== 'Unpaid'
                ? ($invoice->date_paid ?? now()->toDateString())
                : null,
            // Verified like Billing's "Verify": Paid AND Partial payments
            'verified_by'    => $status !== 'Unpaid'
                ? ($invoice->verified_by ?? Auth::id())
                : null,
            'verified_at'    => $status !== 'Unpaid'
                ? ($invoice->verified_at ?? now())
                : null,
        ]);

        return $invoice->fresh();
    }

    private function deleteInvoicesOnRejection(Reservation $reservation): array
    {
        $invoices = Invoice::query()
            ->forRef($reservation->reference_no)
            ->whereIn('status', ['Unpaid', 'Partial', 'Pending'])
            ->get();

        $deletedIds = [];

        foreach ($invoices as $inv) {
            // Archived, never destroyed (same as rejecting from Billing)
            \App\Services\BillingService::archiveReceipt($inv->receipt_path);
            $deletedIds[] = $inv->id;
            $inv->delete();
        }

        return $deletedIds;
    }
}
