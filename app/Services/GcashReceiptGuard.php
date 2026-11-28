<?php

namespace App\Services;

use App\Models\GcashTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Server-side gate for GCash payment proof, used by every tenant payment
 * flow (Pay Now, Reservations, Room Change, Stay Extension).
 *
 *   check()   OCR the receipt (OCR.space, isTable) and verify it. Used by the
 *             inline "scan receipt" endpoint and again on submit.
 *   enforce() check() + refuse anything that is not 'verified' (422 on the
 *             "receipt" field), so an unverified screenshot is never accepted.
 *   record()  claim the Ref No. in gcash_transactions (UNIQUE) for the invoice
 *             it pays; a second claim of the same receipt is refused.
 *   release() give the Ref No. back when the tenant withdraws the submission.
 *
 * The OCR text is cached by the image's SHA-256 for an hour, so the submit
 * re-uses the scan the tenant already saw instead of calling OCR.space again.
 */
class GcashReceiptGuard
{
    public function __construct(
        private OcrSpaceClient $ocr,
        private GcashReceiptVerifier $verifier,
    ) {}

    /**
     * Verify a receipt; adds 'duplicate' and 'hash' to the verifier result.
     * A Ref No. already claimed by one of $ownInvoiceIds (the same bill being
     * paid again, e.g. after the admin asked for a clearer screenshot) is fine.
     */
    public function check(UploadedFile $file, ?float $expected = null, array $ownInvoiceIds = [], ?string $typedRef = null): array
    {
        $hash = hash_file('sha256', $file->getRealPath());
        $text = $this->ocrText($file, $hash);

        if ($text === null) {
            return [
                'status'  => 'unavailable',
                'valid'   => false,
                'message' => 'Receipt checking is unavailable right now. Please try again in a minute.',
                'reference_number' => null, 'amount' => null, 'amounts' => [], 'is_gcash' => false,
                'recipient' => null, 'recipient_number' => null, 'sent_at' => null,
                'duplicate' => false, 'hash' => $hash, 'checks' => [],
            ];
        }

        $result = $this->verifier->verify(
            $text,
            $expected,
            config('ocr-space.gcash.recipient_number'),
            (int) config('ocr-space.gcash.max_age_days', 14),
            $typedRef,
        );

        $result['duplicate'] = false;
        $result['hash'] = $hash;

        $used = $result['reference_number'] && $this->alreadyUsed($result['reference_number'], $ownInvoiceIds);
        if ($result['reference_number']) {
            $result['checks'][] = [
                'key' => 'unused', 'label' => 'Not used before', 'ok' => ! $used,
                'detail' => $used ? 'This Ref No. was already submitted for another payment.' : 'This receipt has not been used before.',
            ];
        }

        if ($used) {
            $result['duplicate'] = true;
            $result['status']  = 'failed';
            $result['valid']   = false;
            $result['message'] = 'This GCash receipt (Ref No. ' . $this->spaced($result['reference_number'])
                . ') was already used for another payment. Upload the receipt of a new payment.';
        }

        return $result;
    }

    /**
     * check(), but throw a 422 on the "receipt" field unless it is verified.
     * If OCR.space itself is down the payment goes through flagged for the
     * admin (status pending_review), unless GCASH_BLOCK_WHEN_OCR_DOWN=true.
     */
    public function enforce(UploadedFile $file, ?float $expected = null, array $ownInvoiceIds = [], ?string $typedRef = null): array
    {
        if (! config('ocr-space.gcash.enforce', true)) {
            return ['status' => 'skipped', 'valid' => true, 'reference_number' => null, 'hash' => null];
        }

        $result = $this->check($file, $expected, $ownInvoiceIds, $typedRef);

        if ($result['status'] === 'unavailable' && ! config('ocr-space.gcash.block_when_unavailable')) {
            $result['status'] = 'pending_review';
            return $result;
        }

        if (! $result['valid']) {
            throw ValidationException::withMessages(['receipt' => $result['message']]);
        }

        return $result;
    }

    /** The amount is only known inside some flows' transactions: check it there. */
    public function assertAmount(array $result, float $expected): void
    {
        if (! in_array($result['status'] ?? null, ['verified'], true)) {
            return; // skipped / OCR down: nothing was read to compare
        }
        if (! $this->verifier->amountMatches($result, $expected)) {
            throw ValidationException::withMessages(['receipt' => sprintf(
                'This receipt shows ₱%s, but the amount due is ₱%s. Send the exact amount, then upload that receipt.',
                number_format((float) $result['amount'], 2), number_format($expected, 2),
            )]);
        }
    }

    /** Claim the receipt's Ref No. for $invoiceId. Call inside the payment's DB transaction. */
    public function record(array $result, ?int $userId, ?int $invoiceId, string $purpose, ?float $expected = null): void
    {
        if (empty($result['reference_number'])) {
            return; // enforcement off, or OCR down: nothing to claim
        }

        $existing = GcashTransaction::where('reference_number', $result['reference_number'])->lockForUpdate()->first();
        if ($existing && ($existing->invoice_id === null || $existing->invoice_id !== $invoiceId)) {
            throw ValidationException::withMessages(['receipt' => 'This GCash receipt was already used for another payment. Upload the receipt of a new payment.']);
        }

        try {
            GcashTransaction::updateOrCreate(['reference_number' => $result['reference_number']], [
                'user_id'          => $userId,
                'invoice_id'       => $invoiceId,
                'purpose'          => $purpose,
                'amount'           => $result['amount'] ?? null,
                'expected_amount'  => $expected,
                'recipient'        => isset($result['recipient']) ? mb_substr($result['recipient'], 0, 80) : null,
                'recipient_number' => $result['recipient_number'] ?? null,
                'sent_at'          => $result['sent_at'] ?? null,
                'status'           => $result['status'],
                'receipt_hash'     => $result['hash'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two submits racing with the same receipt: the first one wins
            throw ValidationException::withMessages(['receipt' => 'This GCash receipt was already used for another payment. Upload the receipt of a new payment.']);
        }
    }

    /** Free the receipts of withdrawn submissions so they can be used again. */
    public static function release(array $invoiceIds): void
    {
        $invoiceIds = array_filter($invoiceIds);
        if ($invoiceIds) {
            GcashTransaction::whereIn('invoice_id', $invoiceIds)->delete();
        }
    }

    /** JSON for the inline check in the payment screens (no hash, no internals). */
    public static function forBrowser(array $result): array
    {
        return [
            'success'          => $result['status'] !== 'unavailable',
            'status'           => $result['status'],
            'valid'            => $result['valid'],
            'message'          => $result['message'],
            'reference_no'     => $result['reference_number'],
            'amount'           => $result['amount'],
            'amounts'          => $result['amounts'],
            'recipient'        => $result['recipient'],
            'recipient_number' => $result['recipient_number'],
            'sent_at'          => $result['sent_at'],
            'is_gcash'         => $result['is_gcash'],
            'duplicate'        => $result['duplicate'],
            'checks'           => $result['checks'] ?? [],
        ];
    }

    private function ocrText(UploadedFile $file, string $hash): ?string
    {
        $key = "gcash-ocr:{$hash}";
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $text = $this->ocr->read(
            file_get_contents($file->getRealPath()),
            $file->getClientOriginalName() ?: 'receipt.jpg',
            ['table' => true],
        );

        if ($text !== null) {
            Cache::put($key, $text, now()->addHour());
        }
        return $text;
    }

    private function alreadyUsed(string $reference, array $ownInvoiceIds): bool
    {
        return GcashTransaction::where('reference_number', $reference)
            ->where(fn ($q) => $q->whereNull('invoice_id')->orWhereNotIn('invoice_id', $ownInvoiceIds ?: [0]))
            ->exists();
    }

    private function spaced(string $ref): string
    {
        return strlen($ref) === 13 ? substr($ref, 0, 4) . ' ' . substr($ref, 4, 3) . ' ' . substr($ref, 7) : $ref;
    }
}
