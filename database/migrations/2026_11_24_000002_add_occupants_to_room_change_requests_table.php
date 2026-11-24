<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moving into a Barkada room books the whole room for a group, so the
 * request carries the group (like a Barkada reservation) instead of a bed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_change_requests', function (Blueprint $table) {
            $table->unsignedTinyInteger('num_occupants')->nullable()->after('availability');
            $table->json('companion_names')->nullable()->after('num_occupants');
        });
    }

    public function down(): void
    {
        Schema::table('room_change_requests', function (Blueprint $table) {
            $table->dropColumn(['num_occupants', 'companion_names']);
        });
    }
};
