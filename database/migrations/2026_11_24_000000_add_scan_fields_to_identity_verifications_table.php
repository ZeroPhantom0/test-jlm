<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ID scanner results on the existing identity_verifications table
 * (it already has id_type and the admin-facing `status`).
 *
 *   id_number           — encrypted at rest by the model (RA 10173); TEXT
 *                         because ciphertext is far longer than the number
 *   verification_status — what the automatic scan concluded:
 *                         verified | pending_review | failed (null = not scanned)
 *   verified_at         — when the ID was verified
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->text('id_number')->nullable()->after('id_type');
            $table->string('verification_status', 20)->nullable()->after('status');
            $table->timestamp('verified_at')->nullable()->after('verification_status');
        });
    }

    public function down(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropColumn(['id_number', 'verification_status', 'verified_at']);
        });
    }
};
