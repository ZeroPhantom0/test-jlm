<?php

use App\Models\Reservation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reservation approval used to store the reservation's TOTAL charges as the
 * tenant's rent_rate, which stay extensions then billed as a per-day rate
 * (e.g. a 2-night ₱550 bedspace extended at ₱1,100/day).
 *
 * Re-derive the per-day rate, but only where rent_rate still equals the
 * approved reservation's total (i.e. an admin hasn't set it by hand).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')
            ->whereNotNull('approved_reservation_id')
            ->orderBy('id')
            ->each(function ($tenant) {
                $reservation = Reservation::with('room')->find($tenant->approved_reservation_id);
                if (! $reservation) {
                    return;
                }

                $total = round((float) $reservation->total_charges, 2);
                if (round((float) $tenant->rent_rate, 2) !== $total) {
                    return; // set by an admin, or already a daily rate
                }

                $daily = $reservation->dailyRate();
                if ($daily > 0 && $daily !== $total) {
                    DB::table('tenants')->where('id', $tenant->id)->update(['rent_rate' => $daily]);
                }
            });
    }

    public function down(): void
    {
        // Data fix only; the old values were wrong.
    }
};
