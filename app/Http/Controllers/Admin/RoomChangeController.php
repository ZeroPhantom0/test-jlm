<?php
// app/Http/Controllers/Admin/RoomChangeController.php

namespace App\Http\Controllers\Admin;

use App\Services\ServiceRequestApproval;
use App\Support\InputRules;
use App\Events\InvoiceUpdated;
use App\Events\ReservationUpdated;
use App\Events\ServiceRequestUpdated;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\BillingService;
use App\Services\TenantMailer;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomChangeRequest;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoomChangeController extends Controller
{
    public function index()
    {
        $requests = RoomChangeRequest::with(['tenant.user', 'currentRoom', 'requestedRoom'])
            ->latest()
            ->get();

        $metrics = [
            'total'    => RoomChangeRequest::count(),
            'pending'  => RoomChangeRequest::pending()->count(),
            'approved' => RoomChangeRequest::approved()->count(),
            'rejected' => RoomChangeRequest::rejected()->count(),
        ];

        $requestsForReact = $requests->mapWithKeys(function ($req) {
            return [$req->id => $req->toReactArray()];
        })->toArray();

        return view('admin.services.room-change', compact('requests', 'metrics', 'requestsForReact'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tenant_id'         => ['required', 'integer', 'exists:tenants,id'],
            'current_room_id'   => ['nullable', 'integer', 'exists:rooms,id'],
            'requested_room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'current_room'      => InputRules::text(InputRules::ROOM_LABEL),
            'requested_room'    => InputRules::text(InputRules::ROOM_LABEL),
            'reason'            => InputRules::text(InputRules::LONG_TEXT),
        ]);

        $availability = 'AVAILABLE';
        if (!empty($validated['requested_room_id'])) {
            $room = Room::find($validated['requested_room_id']);
            if ($room) {
                $availability = match ($room->status) {
                    'Occupied' => 'OCCUPIED',
                    'Reserved' => 'RESERVED',
                    default    => 'AVAILABLE',
                };
            }
        }

        $roomChange = RoomChangeRequest::create([
            ...$validated,
            'reference_no' => RoomChangeRequest::generateReferenceNo(),
            'availability' => $availability,
            'status'       => 'Pending',
        ]);

        event(new ServiceRequestUpdated('room_change', 'created', $roomChange->id));

        return response()->json([
            'success' => true,
            'message' => 'Room change request created successfully.',
            'data'    => $roomChange->load('tenant.user'),
        ]);
    }

    public function show(RoomChangeRequest $roomChangeRequest)
    {
        $roomChangeRequest->load(['tenant.user', 'currentRoom', 'requestedRoom']);

        return response()->json([
            'success' => true,
            'data'    => $roomChangeRequest->toReactArray(),
        ]);
    }

    public function update(Request $request, RoomChangeRequest $roomChangeRequest)
    {
        $validated = $request->validate([
            'admin_notes' => InputRules::text(InputRules::NOTES, false),
            'status'      => ['sometimes', Rule::in(['Pending', 'Approved', 'Rejected'])],
        ]);

        if (isset($validated['status']) && in_array($validated['status'], ['Approved', 'Rejected'])) {
            $validated['processed_by'] = $request->user()->id;
            $validated['processed_at'] = now();
        }

        $roomChangeRequest->update($validated);

        event(new ServiceRequestUpdated('room_change', 'updated', $roomChangeRequest->id));

        return response()->json([
            'success' => true,
            'message' => 'Room change request updated successfully.',
            'data'    => $roomChangeRequest->fresh()->load('tenant.user'),
        ]);
    }

    public function approve(Request $request, RoomChangeRequest $roomChangeRequest)
    {
        $validated = $request->validate([
            'admin_notes' => InputRules::text(InputRules::NOTES, false),
        ]);

        DB::beginTransaction();
        try {
            // Lock + re-check so a double click (or Billing verifying the fee
            // at the same time) can't move the tenant / bill them twice.
            $roomChange = RoomChangeRequest::whereKey($roomChangeRequest->id)->lockForUpdate()->first();

            if (! $roomChange || $roomChange->status !== 'Pending') {
                DB::rollBack();
                return response()->json(['message' => 'This request has already been processed.'], 422);
            }

            $result = ServiceRequestApproval::applyRoomChange($roomChange, $request->user()->id, $validated['admin_notes'] ?? null);

            if (! $result['applied']) {
                DB::rollBack();
                return response()->json(['message' => 'Invalid room change request. Tenant or room missing.'], 422);
            }

            // The tenant normally paid the fee upfront when submitting: approving
            // here verifies that payment in Billing too (same as Billing's
            // "Verify"). Only bill here when no invoice exists (e.g. a request
            // the admin created).
            $confirmedIds = [];
            if (BillingService::invoicesForRef($roomChange->reference_no)->isEmpty()) {
                $invoice = $this->createBillingForNewRoom($roomChange, $result['newRoom'], $result['checkOut']);
            } else {
                $invoice = null;
                $confirmedIds = BillingService::confirmPendingInvoices($roomChange->reference_no, $request->user()->id);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return response()->json([
                'message' => 'Failed to approve room change: ' . $e->getMessage(),
            ], 500);
        }

        if ($invoice) {
            event(new InvoiceUpdated('created', $invoice->id));
        }
        BillingService::broadcastInvoiceChange('verified', $confirmedIds);
        event(new ReservationUpdated('updated', null));
        event(new ServiceRequestUpdated('room_change', 'approved', $roomChange->id));

        // Emails — the same ones Billing sends when it verifies the fee
        TenantMailer::roomChange($roomChange->fresh() ?? $roomChange, 'approved', $validated['admin_notes'] ?? null);
        TenantMailer::paymentsApproved($confirmedIds);
        TenantMailer::invoiceIssued($invoice);

        return response()->json([
            'success' => true,
            'message' => 'Room change request approved.' . ($invoice ? ' Invoice generated.' : ''),
            'data'    => $roomChange->fresh(),
        ]);
    }

    public function reject(Request $request, RoomChangeRequest $roomChangeRequest)
    {
        $validated = $request->validate([
            'admin_notes' => InputRules::text(InputRules::NOTES, false),
        ]);

        $voidedInvoiceIds = DB::transaction(function () use ($roomChangeRequest, $validated, $request) {
            $roomChangeRequest->update([
                'status'       => 'Rejected',
                'admin_notes'  => $validated['admin_notes'] ?? $roomChangeRequest->admin_notes,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);

            // Drop the unverified fee invoice so it leaves Billing too
            return BillingService::voidServiceRequestInvoices($roomChangeRequest->reference_no);
        });

        event(new ServiceRequestUpdated('room_change', 'rejected', $roomChangeRequest->id));
        BillingService::broadcastInvoiceChange('rejected', $voidedInvoiceIds);

        // Emails — the same ones Billing sends when it rejects the fee
        TenantMailer::roomChange($roomChangeRequest->fresh() ?? $roomChangeRequest, 'rejected', $validated['admin_notes'] ?? null);
        foreach (\App\Models\Invoice::withTrashed()->whereIn('id', $voidedInvoiceIds)->get() as $voided) {
            if ((float) $voided->pending_amount > 0 || $voided->receipt_path) {
                TenantMailer::paymentRejected($voided, $validated['admin_notes'] ?? 'Room change request was not approved.');
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Room change request rejected.',
            'data'    => $roomChangeRequest->fresh(),
        ]);
    }

    public function data()
    {
        $requests = RoomChangeRequest::with(['tenant.user', 'currentRoom', 'requestedRoom'])->latest()->get();

        $metrics = [
            'total'    => RoomChangeRequest::count(),
            'pending'  => RoomChangeRequest::pending()->count(),
            'approved' => RoomChangeRequest::approved()->count(),
            'rejected' => RoomChangeRequest::rejected()->count(),
        ];

        $rows = $requests->map(function ($req) {
            return [
                'id'                 => $req->id,
                'tenant_name'        => $req->tenant->user->name ?? 'Unknown',
                'tenant_email'       => $req->tenant->user->email ?? '',
                'reference_no'       => $req->reference_no,
                'current_room'       => $req->current_room,
                'requested_room'     => $req->requested_room,
                'availability'       => $req->availability,
                'availability_class' => $req->availability_class,
                'reason'             => $req->reason,
                'status'             => $req->status,
                'status_class'       => $req->status_class,
                'status_icon'        => $req->status_icon,
                'date'               => $req->created_at?->format('M d, Y'),
                'is_pending'         => $req->status === 'Pending',
            ];
        })->values();

        return response()->json([
            'rows'    => $rows,
            'metrics' => $metrics,
            'react'   => $requests->mapWithKeys(fn ($req) => [$req->id => $req->toReactArray()])->toArray(),
        ]);
    }

    public function destroy(RoomChangeRequest $roomChangeRequest)
    {
        $id = $roomChangeRequest->id;

        $voidedInvoiceIds = DB::transaction(function () use ($roomChangeRequest) {
            $ids = BillingService::voidServiceRequestInvoices($roomChangeRequest->reference_no);
            $roomChangeRequest->delete();
            return $ids;
        });

        event(new ServiceRequestUpdated('room_change', 'deleted', $id));
        BillingService::broadcastInvoiceChange('deleted', $voidedInvoiceIds);

        return response()->json([
            'success' => true,
            'message' => 'Room change request deleted successfully.',
        ]);
    }

    // ============================================================
    // HELPERS
    // ============================================================

    /**
     * Bill the tenant from TODAY until their check-out date,
     * prorated at the new room's daily rent. $checkOut is the stay's
     * check-out from before the move (tenants have no check_out column).
     */
    private function createBillingForNewRoom(RoomChangeRequest $request, Room $newRoom, $checkOut = null): ?Invoice
    {
        $tenant = $request->tenant;

        if (!$tenant) {
            return null;
        }

        // Barkada: flat nightly rate + ₱150 per person beyond the room's beds
        $extraPax   = $newRoom->room_type === 'Barkada Room'
            ? max(0, (int) $request->num_occupants - (int) $newRoom->total_beds)
            : 0;
        $ratePerDay = (float) $newRoom->daily_rent + ($extraPax * 150);

        // Bill from TODAY → tenant's check-out.
        // Fallback to +30 days if the tenant has no check-out set,
        // matching the estimate shown on the tenant side.
        $startDate = now()->startOfDay();
        $endDate   = $checkOut
            ? \Carbon\Carbon::parse($checkOut)->startOfDay()
            : now()->addDays(30)->startOfDay();

        // Guard against a check-out that is today or already in the past.
        $days = max(1, (int) $startDate->diffInDays($endDate));

        $totalAmount = $ratePerDay * $days;

        return Invoice::create([
            'transaction_no' => Invoice::generateTransactionNo(),
            'tenant_id'      => $tenant->id,
            'room_id'        => $newRoom->id,
            'tenant_name'    => $tenant->user->name ?? 'Unknown',
            'room_number'    => $newRoom->room_number,
            'description'    => 'Room Change Fee — Moved to Room ' . $newRoom->room_number
                                . ' (' . $days . ' day' . ($days === 1 ? '' : 's') . ', Ref: ' . $request->reference_no . ')',
            'check_in'       => $startDate,
            'check_out'      => $endDate,
            'rate_per_day'   => $ratePerDay,
            'days'           => $days,
            'total_amount'   => $totalAmount,
            'amount_paid'    => 0,
            'balance'        => $totalAmount,
            'due_date'       => now()->addDays(7)->toDateString(),
            'payment_method' => 'Not Set',
            'status'         => 'Unpaid',
        ]);
    }
}