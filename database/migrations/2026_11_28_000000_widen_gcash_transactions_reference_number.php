<?php

use App\Services\GcashReceiptVerifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ref Nos. are not only GCash's 13 digits: Pay Online refs are 9 digits and
 * InstaPay / QR Ph trace IDs are alphanumeric, up to ~25 characters.
 *
 * reference_number: VARCHAR(50), UNIQUE (kept; a string, never an integer,
 * so leading zeros and letters survive). Stored normalized: no spaces or
 * hyphens, uppercase. Existing GCash invoices with any valid ref shape are
 * backfilled (the first migration only took 13-digit ones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gcash_transactions', function (Blueprint $table) {
            $table->string('reference_number', 50)->change();
        });

        $now = now();
        DB::table('invoices')
            ->whereNull('deleted_at')
            ->whereNotNull('receipt_no')
            ->where('payment_method', 'GCash')
            ->orderBy('id')
            ->get(['id', 'receipt_no', 'amount_paid', 'pending_amount', 'created_at'])
            ->each(function ($inv) use ($now) {
                $ref = GcashReceiptVerifier::normalizeReference($inv->receipt_no);
                if (! $ref || ! GcashReceiptVerifier::isReferenceShape($ref)) {
                    return;
                }
                DB::table('gcash_transactions')->insertOrIgnore([
                    'reference_number' => $ref,
                    'invoice_id'       => $inv->id,
                    'purpose'          => 'legacy',
                    'amount'           => $inv->pending_amount ?: $inv->amount_paid,
                    'status'           => 'verified',
                    'created_at'       => $inv->created_at ?? $now,
                    'updated_at'       => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('gcash_transactions', function (Blueprint $table) {
            $table->string('reference_number', 20)->change();
        });
    }
};
