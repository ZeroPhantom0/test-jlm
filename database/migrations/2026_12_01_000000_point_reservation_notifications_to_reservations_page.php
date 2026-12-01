<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant reservation notifications used to open the home page or history.
 * Point the ones already sent at "My Reservations", like new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_notifications')) {
            return;
        }

        DB::table('user_notifications')
            ->where('type', 'reservation')
            ->whereIn('link', ['/tenants', '/tenants/history'])
            ->update(['link' => '/tenants/reservations']);
    }

    public function down(): void
    {
        // Data fix only: the old links were wrong, nothing to restore
    }
};
