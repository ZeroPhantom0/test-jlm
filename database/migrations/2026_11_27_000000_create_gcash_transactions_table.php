<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per GCash receipt accepted as payment proof.
 *
 * reference_number is UNIQUE: the same receipt screenshot (same 13-digit
 * Ref No.) can never pay for two things. The row is removed when the tenant
 * withdraws the submission, so they may use that receipt again.
 *
 * Existing GCash invoices are backfilled, so receipts sent before this
 * table existed cannot be reused either.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gcash_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 50)->unique(); // normalized: A-Z 0-9, 8–30 chars
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('purpose', 30);                 // pay_now | reservation | room_change | stay_extension
            $table->decimal('amount', 12, 2)->nullable();  // read from the receipt
            $table->decimal('expected_amount', 12, 2)->nullable();
            $table->string('recipient', 80)->nullable();
            $table->string('recipient_number', 30)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('status', 20);                  // verified | pending_review (OCR was down)
            $table->char('receipt_hash', 64)->nullable()->index();
            $table->timestamps();
        });

        $rows = DB::table('invoices')
            ->whereNull('deleted_at')
            ->whereNotNull('receipt_no')
            ->where('payment_method', 'GCash')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'receipt_no', 'amount_paid', 'pending_amount', 'created_at']);

        $now = now();
        foreach ($rows as $inv) {
            $ref = preg_replace('/\s+/', '', (string) $inv->receipt_no);
            if (! preg_match('/^\d{13}$/', $ref)) {
                continue; // not a GCash-shaped ref: nothing to protect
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
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gcash_transactions');
    }
};
