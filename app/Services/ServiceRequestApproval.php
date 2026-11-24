<?php
// app/Services/ServiceRequestApproval.php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomChangeRequest;
use App\Models\StayExtensionRequest;

/**
 * The one place a room change / stay extension takes effect.
 *
 * A request can be approved from two screens: Services (Approve) and
 * Billing (verifying the fee the tenant paid upfront). Both call these, so
 * the tenant is moved / extended exactly once and the same way.
 *
 * Callers must run inside a DB transaction and pass a request they locked
 * (lockForUpdate) and checked is still Pending.
 */
class ServiceRequestApproval
{
    /**
     * Move the tenant into the requested room: expire the old approved
     * reservation, open an approved one on the new room (same dates and
     * payments), pick a valid bed slot, resync both rooms.
     *
     * @return array{applied: bool, checkOut: ?\Carbon\Carbon, newRoom: ?Room}
     *         checkOut = the stay's check-out BEFORE the move (for billing)
     */
    public static function applyRoomChange(RoomChangeRequest $roomChange, ?int $adminId, ?string $adminNotes = null): array
    {
        $tenant  = $roomChange->tenant;
        $newRoom = $roomChange->requested_room_id ? Room::find($roomChange->requested_room_id) : null;

        if (! $tenant || ! $newRoom) {
            return ['applied' => false, 'checkOut' => null, 'newRoom' => null];
        }

        $oldRoom = $tenant->room;

        $currentReservation = Reservation::where('user_id', $tenant->user_id)
            ->where('status', 'Approved')
            ->latest()
            ->first();
        $checkOut = $currentReservation?->check_out;

        // Expire the approved reservation(s) on the old room
        Reservation::where('user_id', $tenant->user_id)
            ->where('status', 'Approved')
            ->where('room_id', '!=', $newRoom->id)
            ->update([
                'status'       => 'Expired',
                'processed_by' => $adminId,
                'processed_at' => now(),
            ]);

        $tenant->update(['room_id' => $newRoom->id]);

        // Bedspace needs a valid "B1-U"-style slot in the new room; Barkada is
        // the whole room for the group and Solo has no slots.
        $isBarkada = $newRoom->room_type === 'Barkada Room';
        $newBedId = $currentReservation?->room_bed_id;
        if ($newRoom->room_type === 'Bedspace') {
            if (! ($newBedId && preg_match('/^B\d+-[UL]$/', $newBedId))) {
                $availableBed = collect($newRoom->bed_slots)->where('status', 'Available')->first();
                $newBedId = $availableBed ? $availableBed['id'] : 'B1-U';
            }
        } else {
            $newBedId = null;
        }

        // The bed the tenant picked when requesting, if any ("Room 201 (B1-U)")
        if ($newRoom->room_type === 'Bedspace' && preg_match('/\((B\d+-[UL])\)/', (string) $roomChange->requested_room, $m)) {
            $newBedId = $m[1];
        }

        $details = 'Room change from ' . ($oldRoom?->room_number ?? 'N/A') . ' to ' . $newRoom->room_number
            . ' (' . $roomChange->reference_no . ')';
        if ($isBarkada && $roomChange->occupantsDetails() !== '') {
            $details .= "\n\n" . $roomChange->occupantsDetails();
        }

        if ($currentReservation) {
            $newReservation = Reservation::create([
                'reference_no'       => Reservation::generateReferenceNo(),
                'reservation_number' => Reservation::generateReservationNumber(),
                'user_id'            => $tenant->user_id,
                'room_id'            => $newRoom->id,
                'tenant_name'        => $currentReservation->tenant_name,
                'tenant_initial'     => $currentReservation->tenant_initial,
                'avatar_bg'          => $currentReservation->avatar_bg,
                'avatar_color'       => $currentReservation->avatar_color,
                'email'              => $currentReservation->email,
                'phone'              => $currentReservation->phone,
                'desired_room'       => $newRoom->room_number,
                'room_bed_id'        => $newBedId,
                'check_in'           => $currentReservation->check_in,
                'check_in_time'      => $currentReservation->check_in_time,
                'check_out'          => $currentReservation->check_out,
                'check_out_time'     => $currentReservation->check_out_time,
                'has_companion'      => $isBarkada ? true : $currentReservation->has_companion,
                'total_charges'      => $currentReservation->total_charges,
                'reservation_fee'    => $currentReservation->reservation_fee,
                'payment_option'     => $currentReservation->payment_option,
                'payment_method'     => $currentReservation->payment_method,
                'remaining'          => $currentReservation->remaining,
                'request_details'    => $details,
                'status'             => 'Approved',
                'processed_by'       => $adminId,
                'processed_at'       => now(),
            ]);

            $tenant->update(['approved_reservation_id' => $newReservation->id]);
        }

        $oldRoom?->syncStatus();
        $newRoom->syncStatus();

        $roomChange->update([
            'status'       => 'Approved',
            'admin_notes'  => $adminNotes ?? $roomChange->admin_notes,
            'processed_by' => $adminId,
            'processed_at' => now(),
        ]);

        return ['applied' => true, 'checkOut' => $checkOut, 'newRoom' => $newRoom];
    }

    /** Push the tenant's check-out to the requested lease end. */
    public static function applyStayExtension(StayExtensionRequest $extension, ?int $adminId, ?string $adminNotes = null): ?Reservation
    {
        $reservation = $extension->tenant?->approvedReservation;

        $reservation?->update(['check_out' => $extension->requested_lease_end]);

        $extension->update([
            'status'       => 'Approved',
            'admin_notes'  => $adminNotes ?? $extension->admin_notes,
            'processed_by' => $adminId,
            'processed_at' => now(),
        ]);

        return $reservation;
    }
}
