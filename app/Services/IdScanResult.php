<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;

/**
 * Carries an ID scan result from POST /api/id-verification/verify to the
 * identity verification form submit.
 *
 * The result is kept in the session next to a SHA-256 of the scanned image,
 * and only counts if the form then submits that same image as id_front for
 * the same id_type. So a "verified" scan of one card cannot be reused to
 * submit a different photo, and the browser cannot simply claim "verified".
 */
final class IdScanResult
{
    private const KEY = 'id_scan_result';
    private const TTL_SECONDS = 3600;

    public static function remember(string $idType, UploadedFile $image, array $result): void
    {
        session([self::KEY => [
            'id_type'   => $idType,
            'hash'      => hash_file('sha256', $image->getRealPath()),
            'status'    => $result['status'],
            // Session payloads are not encrypted by default: encrypt the number
            'id_number' => $result['extracted_id_number'] ? Crypt::encryptString($result['extracted_id_number']) : null,
            'at'        => now()->timestamp,
        ]]);
    }

    /**
     * The scan result for this upload, or null if it was not scanned (or the
     * image / ID type changed since).
     *
     * @return array{status: string, id_number: ?string}|null
     */
    public static function for(string $idType, ?UploadedFile $front): ?array
    {
        $saved = session(self::KEY);
        if (! $saved || ! $front) {
            return null;
        }

        $fresh = now()->timestamp - $saved['at'] <= self::TTL_SECONDS;
        $same  = $saved['id_type'] === $idType
            && hash_equals($saved['hash'], hash_file('sha256', $front->getRealPath()));

        if (! $fresh || ! $same) {
            return null;
        }

        return [
            'status'    => $saved['status'],
            'id_number' => $saved['id_number'] ? Crypt::decryptString($saved['id_number']) : null,
        ];
    }

    public static function forget(): void
    {
        session()->forget(self::KEY);
    }

    /** Keep the ID photo (front)? Only when it still needs a human to look at it. */
    public static function keepPhotos(?array $scan): bool
    {
        return ($scan['status'] ?? null) !== 'verified'
            || config('services.id_verification.keep_verified_photos');
    }

    /** identity_verifications columns for a submit with this scan result. */
    public static function attributes(?array $scan): array
    {
        $verified = ($scan['status'] ?? null) === 'verified';

        return [
            'id_number'           => $scan['id_number'] ?? null,
            'verification_status' => $scan['status'] ?? null,
            'verified_at'         => $verified ? now() : null,
            'status'              => $verified ? 'verified' : 'pending',
        ];
    }
}
