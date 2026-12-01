<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Archive = a date stamp, not a status.
 *
 * Settings → Archive Records used to overwrite `status` with 'Archived',
 * which lost the real status (Approved / Completed / Paid) and failed on
 * invoices, whose status enum has no 'Archived'. Records now keep their
 * status and get `archived_at`; restoring clears it.
 */
return new class extends Migration
{
    private const TABLES = ['reservations', 'invoices', 'maintenance_requests', 'announcements'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'archived_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->timestamp('archived_at')->nullable()->index();
                });
            }
        }

        // Rows archived the old way: put back the status the old rule
        // required (only Approved reservations / Completed maintenance
        // could be archived) and stamp them as archived instead.
        DB::table('reservations')->where('status', 'Archived')
            ->update(['status' => 'Approved', 'archived_at' => DB::raw('updated_at')]);
        DB::table('maintenance_requests')->where('status', 'Archived')
            ->update(['status' => 'Completed', 'archived_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'archived_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropIndex(['archived_at']);
                    $t->dropColumn('archived_at');
                });
            }
        }
    }
};
