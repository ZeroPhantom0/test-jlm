<?php
// app/Http/Controllers/Tenant/TenantRoomChangeController.php

namespace App\Http\Controllers\Tenant;

use App\Support\InputRules;
use App\Events\ServiceRequestUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomChangeRequest;
use App\Models\Tenant;
use App\Models\Reservation;
use App\Models\Invoice;
use App\Services\BillingService;
use App\Services\GcashReceiptGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TenantRoomChangeController extends Controller
{
    public function index()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $tenant = Tenant::with(['room', 'approvedReservation'])->where('user_id', $user->id)->first();

        // ── APPROVED RESERVATION CHECK ──
        $approvedReservation = $tenant
            ? Reservation::where('user_id', $user->id)
            ->where('status', 'Approved')
            ->when($tenant->room_id, fn($q) => $q->where('room_id', $tenant->room_id))
            ->latest()
            ->first()
            : null;

        $hasApprovedReservation = (bool) $approvedReservation;
        $canRequestChange       = $hasApprovedReservation && (bool) $tenant?->room;

        $currentRoom = $tenant?->room?->room_bed_id
            ?? $tenant?->room?->room_number
            ?? '—';

        $requests = RoomChangeRequest::with(['currentRoom', 'requestedRoom'])
            ->where('tenant_id', $tenant?->id)
            ->latest()
            ->get();

        // FIX: Pull the check-out date from the reservation, not the tenant table
        $tenantCheckOut = $tenant?->approvedReservation?->check_out
            ? \Carbon\Carbon::parse($tenant->approvedReservation->check_out)->toDateString()
            : now()->addDays(30)->toDateString();

        // Same rooms + availability as the Home room browser (see movableRooms)
        $availableRooms = $this->movableRooms($user, $tenant);

        $requestsForReact = $requests->mapWithKeys(function ($r) {
            // Fetch the associated invoice to get payment info
            $invoice = Invoice::forRef($r->reference_no)->first();

            return [
                $r->id => [
                    'id'             => $r->id,
                    'ref'            => $r->reference_no,
                    'current_room'   => $r->current_room,
                    'requested_room' => $r->requested_room,
                    'submitted'      => $r->created_at?->format('M d, Y') ?? '—',
                    'availability'   => ucfirst(strtolower($r->availability ?? 'Available')),
                    'reason'         => $r->reason,
                    'occupants'      => $r->occupantsSummary(),
                    'admin_notes'    => $r->admin_notes ?? '',
                    'payment'        => BillingService::paymentSummaryForRef($r->reference_no),
                    'status'         => $r->status,
                    // NEW FIELDS for viewing receipt:
                    'payment_reference' => $invoice?->receipt_no,
                    'payment_amount'    => $invoice?->total_amount ?? 0,
                    'payment_proof_url' => $invoice?->receipt_path 
                        ? asset('storage/' . $invoice->receipt_path) 
                        : null,
                ],
            ];
        })->toArray();

        return view('tenants.services.room-change', compact(
            'tenant',
            'currentRoom',
            'requests',
            'requestsForReact',
            'availableRooms',
            'hasApprovedReservation',
            'canRequestChange'
        ));
    }

    public function store(Request $request, GcashReceiptGuard $guard)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $tenant = Tenant::with('room')->where('user_id', $user->id)->first();

        if (!$tenant || !$tenant->room) {
            return response()->json([
                'message' => 'You are not yet assigned to a room. Please contact the admin.',
            ], 422);
        }

        $hasApprovedReservation = Reservation::where('user_id', $user->id)
            ->where('status', 'Approved')
            ->where('room_id', $tenant->room_id)
            ->exists();

        if (!$hasApprovedReservation) {
            return response()->json([
                'message' => 'A room change can only be requested for an approved reservation.',
            ], 422);
        }

        // 1. Validate the incoming request (now including receipt and reference_no)
        // "1234 567-890123" → "1234567890123" before the rules run
        InputRules::normalizeGcashReference($request, 'reference_no');

        $validated = $request->validate([
            'requested_room' => InputRules::text(InputRules::ROOM_LABEL),
            'room_bed_id'    => InputRules::text(InputRules::ROOM_LABEL, false),
            // Barkada room: the group moving in (like a Barkada reservation)
            'num_occupants'     => ['nullable', 'integer', 'min:1', 'max:' . InputRules::MAX_OCCUPANTS],
            'companion_names'   => ['nullable', 'array', 'max:' . InputRules::MAX_OCCUPANTS],
            'companion_names.*' => InputRules::name(),
            'reason'         => InputRules::text(InputRules::LONG_TEXT),
            'reference_no'   => InputRules::gcashReference(),
            'receipt'        => InputRules::image(true),
        ], InputRules::gcashReferenceMessages('reference_no'));

        $requestedRoomId = null;
        $availability    = 'AVAILABLE';
        $tenant->loadMissing('approvedReservation');
        $movable         = $this->movableRooms($user, $tenant)->firstWhere('id', (int) $validated['requested_room']);
        $newRoom         = $movable ? Room::find($movable['id']) : null;

        if ($newRoom) {
            $requestedRoomId = $newRoom->id;
            $availability = match ($newRoom->status) {
                'Occupied' => 'OCCUPIED',
                'Reserved' => 'RESERVED',
                default    => 'AVAILABLE',
            };
        }

        if (! $newRoom) {
            return response()->json(['message' => 'That room is not available for a room change. Please pick another room.'], 422);
        }

        $isBarkada  = $newRoom->room_type === 'Barkada Room';
        $occupants  = null;
        $companions = null;
        $extraPax   = 0;

        if ($isBarkada) {
            // Whole room for the group: names instead of a bed
            $validated['room_bed_id'] = null;
            $occupants  = (int) ($validated['num_occupants'] ?? 0);
            $companions = array_values(array_map('trim', $validated['companion_names'] ?? []));
            $maxPax     = (int) $newRoom->total_beds + 2; // + up to 2 extra mattresses

            if ($occupants < 1 || $occupants > $maxPax) {
                return response()->json(['message' => "Number of occupants must be between 1 and {$maxPax}."], 422);
            }
            if (count($companions) !== $occupants - 1 || in_array('', $companions, true)) {
                return response()->json(['message' => 'Please enter the name of every companion.'], 422);
            }
            $extraPax = max(0, $occupants - (int) $newRoom->total_beds);
        } elseif ($newRoom->room_type === 'Bedspace') {
            $slot = collect($movable['bed_slots'])->firstWhere('id', $validated['room_bed_id'] ?? null);
            if (! $slot) {
                return response()->json(['message' => 'Please select a bed slot for this room.'], 422);
            }
            if ($slot['status'] !== 'Available') {
                return response()->json(['message' => 'That bed slot is already taken. Please pick another.'], 422);
            }
        } else {
            $validated['room_bed_id'] = null;
        }

        $currentRoomLabel = $tenant->room->room_bed_id ?? $tenant->room->room_number ?? '—';
        $requestedRoomLabel = 'Room ' . $newRoom->room_number;

        if (!empty($validated['room_bed_id'])) {
            $requestedRoomLabel .= ' (' . $validated['room_bed_id'] . ')';
        } elseif ($isBarkada) {
            $requestedRoomLabel .= ' (' . $occupants . ' pax)';
        }

        // 2. Save the uploaded receipt
        $receiptPath = $request->file('receipt')->store('reservations/' . $user->id, 'public');

        // 3. Calculate the Bill (Nights x Rate)
        $ratePerDay = (float) $newRoom->daily_rent + ($extraPax * 150);
        $startDate = now()->startOfDay();
        $endDate   = $tenant->approvedReservation?->check_out
            ? \Carbon\Carbon::parse($tenant->approvedReservation->check_out)->startOfDay()
            : now()->addDays(30)->startOfDay();

        $nights = max(1, (int) $startDate->diffInDays($endDate));
        $totalAmount = $ratePerDay * $nights;

        // GCash receipt: must be verified, show this exact amount, never used before
        try {
            $gcash = $guard->enforce($request->file('receipt'), (float) $totalAmount, [], $validated['reference_no']);
        } catch (ValidationException $e) {
            Storage::disk('public')->delete($receiptPath);
            throw $e;
        }
        if (! empty($gcash['reference_number'])) {
            $validated['reference_no'] = $gcash['reference_number'];
        }

        DB::beginTransaction();
        try {
            // 4. Create the Room Change Request
            $roomChange = RoomChangeRequest::create([
                'reference_no'      => RoomChangeRequest::generateReferenceNo(),
                'tenant_id'         => $tenant->id,
                'current_room_id'   => $tenant->room->id,
                'requested_room_id' => $requestedRoomId,
                'current_room'      => $currentRoomLabel,
                'requested_room'    => $requestedRoomLabel,
                'availability'      => $availability,
                'num_occupants'     => $occupants,
                'companion_names'   => $companions,
                'reason'            => $validated['reason'],
                'status'            => 'Pending',
            ]);

                        // 5. Create the Pending Invoice for Admin Verification
            $invoice = Invoice::create([
                'transaction_no' => Invoice::generateTransactionNo(),
                'tenant_id'      => $tenant->id,
                'room_id'        => $requestedRoomId,
                'tenant_name'    => $user->name,
                'room_number'    => $newRoom?->room_number ?? 'N/A',
                // Ensure #RC- is in the description
                'description'    => 'Room Change Fee — Moved to Room ' . ($newRoom?->room_number ?? 'N/A')
                    . ' (' . $nights . ' night' . ($nights === 1 ? '' : 's') . ', Ref: ' . $roomChange->reference_no . ')',
                'check_in'       => $startDate,
                'check_out'      => $endDate,
                'rate_per_day'   => $ratePerDay,
                'days'           => $nights,
                'total_amount'   => $totalAmount,
                
                'amount_paid'    => $totalAmount, // <-- RECORD WHAT THEY PAID
                'balance'        => 0,            // <-- SET BALANCE TO 0
                
                'due_date'       => now()->toDateString(),
                'payment_method' => 'GCash',
                'status'         => 'Pending',    // <-- STILL PENDING FOR ADMIN VERIFICATION
                'receipt_no'     => $validated['reference_no'],
                'receipt_path'   => $receiptPath,
                'date_paid'      => now()->toDateString(),
            ]);

            $guard->record($gcash, $user->id, $invoice->id, 'room_change', (float) $totalAmount);

            DB::commit();

            event(new ServiceRequestUpdated('room_change', 'created', $roomChange->id));
            // Push the new pending payment to Admin Billing in real time
            BillingService::broadcastInvoiceChange('submitted', [$invoice->id]);

            return response()->json([
                'success' => true,
                'message' => 'Room change request submitted successfully.',
                'data'    => $roomChange,
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            Storage::disk('public')->delete($receiptPath);
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            if (Storage::disk('public')->exists($receiptPath)) {
                Storage::disk('public')->delete($receiptPath);
            }
            report($e);
            return response()->json([
                'message' => 'Failed to submit request: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function cancel(RoomChangeRequest $roomChangeRequest)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $ownsIt = $roomChangeRequest->tenant?->user_id === $user->id;
        if (!$ownsIt) {
            abort(403, 'You can only cancel your own requests.');
        }

        if ($roomChangeRequest->status !== 'Pending') {
            return response()->json([
                'message' => 'Only pending requests can be cancelled.',
            ], 422);
        }

        $voidedInvoiceIds = DB::transaction(function () use ($roomChangeRequest) {
            $roomChangeRequest->update([
                'status' => 'Rejected',
            ]);

            // The unverified fee invoice is withdrawn with the request
            $ids = BillingService::voidServiceRequestInvoices($roomChangeRequest->reference_no);
            // ...and its GCash receipt may be used again
            GcashReceiptGuard::release($ids);
            return $ids;
        });

        event(new ServiceRequestUpdated('room_change', 'cancelled', $roomChangeRequest->id));
        BillingService::broadcastInvoiceChange('cancelled', $voidedInvoiceIds);

        return response()->json([
            'success' => true,
            'message' => 'Room change request cancelled.',
        ]);
    }

    public function data()
    {
        $user = Auth::user();
        $tenant = Tenant::with('room')->where('user_id', $user->id)->first();

        $requests = RoomChangeRequest::with(['currentRoom', 'requestedRoom'])
            ->where('tenant_id', $tenant?->id)->latest()->get();

        $requestsForReact = $requests->mapWithKeys(function ($r) {
            $invoice = Invoice::forRef($r->reference_no)->first();

            return [
                $r->id => [
                    'id' => $r->id,
                    'ref' => $r->reference_no,
                    'current_room' => $r->current_room,
                    'requested_room' => $r->requested_room,
                    'submitted' => $r->created_at?->format('M d, Y') ?? '—',
                    'availability' => ucfirst(strtolower($r->availability ?? 'Available')),
                    'reason' => $r->reason,
                    'occupants' => $r->occupantsSummary(),
                    'admin_notes' => $r->admin_notes ?? '',
                    'payment' => BillingService::paymentSummaryForRef($r->reference_no),
                    'status' => $r->status,
                    'payment_reference' => $invoice?->receipt_no,
                    'payment_amount'    => $invoice?->total_amount ?? 0,
                    'payment_proof_url' => $invoice?->receipt_path 
                        ? asset('storage/' . $invoice->receipt_path) 
                        : null,
                ],
            ];
        })->toArray();

        $rows = $requests->map(function ($r) {
            return [
                'id' => $r->id,
                'current_room' => $r->current_room,
                'requested_room' => $r->requested_room,
                'reason' => $r->reason,
                'date' => $r->created_at?->format('M d, Y'),
                'availability' => ucfirst(strtolower($r->availability ?? 'Available')),
                'is_pending' => $r->status === 'Pending',
            ];
        })->values();

        $hasApprovedReservation = $tenant
            ? Reservation::where('user_id', $user->id)
            ->where('status', 'Approved')
            ->when($tenant->room_id, fn($q) => $q->where('room_id', $tenant->room_id))
            ->exists()
            : false;

        return response()->json([
            'rows' => $rows,
            'react' => $requestsForReact,
            'has_tenant' => (bool) $tenant && (bool) $tenant->room,
            'has_approved_reservation' => $hasApprovedReservation,
        ]);
    }

    /**
     * Rooms this tenant can move into — the same rooms, and the same
     * availability, as the Home / Reservations room browser:
     *  - listed (published virtual tour) and free right now;
     *  - never the tenant's current room;
     *  - Solo / Barkada are taken whole: no one living there, and no other
     *    booking overlapping today → the tenant's check-out;
     *  - Bedspace: at least one free bed (picked in the form).
     *
     * Shaped for the Room Change form (resources/js/pages/Services/RoomChangeModals.jsx).
     */
    private function movableRooms(\App\Models\User $user, ?Tenant $tenant): \Illuminate\Support\Collection
    {
        $catalog  = app(\App\Services\RoomCatalogService::class);
        $mine     = $catalog->reservationsFor($user)->load('room');
        $checkOut = $tenant?->approvedReservation?->check_out
            ? \Carbon\Carbon::parse($tenant->approvedReservation->check_out)->startOfDay()
            : now()->addDays(30)->startOfDay();
        $today = now()->startOfDay();

        return $catalog->roomCards($mine, $tenant?->room_id)
            ->filter(function (array $card) use ($user, $tenant, $today, $checkOut) {
                if (! $card['is_available'] || $card['is_current_room'] || $card['id'] === $tenant?->room_id) {
                    return false;
                }
                if ($card['per_bed']) {
                    return $card['empty_beds'] > 0;
                }

                // Whole room: empty now and free for the whole remaining stay
                if (! empty($card['tenants'])) {
                    return false;
                }

                return ! Reservation::where('room_id', $card['id'])
                    ->where('user_id', '!=', $user->id)
                    ->whereIn('status', ['Pending', 'Approved'])
                    ->whereDate('check_in', '<', $checkOut->toDateString())
                    ->where(fn ($q) => $q->whereNull('check_out')
                        ->orWhereDate('check_out', '>', $today->toDateString()))
                    ->exists();
            })
            ->map(function (array $card) use ($checkOut) {
                $label = match (true) {
                    $card['per_bed'] => 'Room ' . $card['num'] . ' (' . $card['name'] . ' - ' . $card['empty_beds']
                        . ' slot' . ($card['empty_beds'] === 1 ? '' : 's') . ' left)',
                    $card['name'] === 'Barkada Room' => 'Room ' . $card['num'] . ' (Barkada Room · good for ' . $card['total_beds'] . ')',
                    default => 'Room ' . $card['num'] . ' (' . $card['name'] . ')',
                };

                return [
                    'id'               => $card['id'],
                    'room_number'      => $card['num'],
                    'room_type'        => $card['name'],
                    'status'           => $card['status'],
                    'total_beds'       => $card['total_beds'],
                    'label'            => $label,
                    'bed_slots'        => $card['per_bed'] ? $card['bed_slots'] : [],
                    'daily_rent'       => $card['price'],
                    'tenant_check_out' => $checkOut->toDateString(),
                ];
            })
            ->values();
    }
}
