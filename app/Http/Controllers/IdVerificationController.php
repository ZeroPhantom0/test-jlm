<?php

namespace App\Http\Controllers;

use App\Services\IdScanResult;
use App\Services\OcrSpaceClient;
use App\Services\PendingSignup;
use App\Services\PhilippineIdVerifier;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

/**
 * POST /api/id-verification/verify
 *
 * Checks the ID photo PhilippineIdScanner sends. The card text is read on
 * the server with OCR.space (OCREngine 2, scale, detectOrientation), so the
 * browser cannot just send made-up text. Only when OCR.space cannot be
 * reached is the text the browser read (tesseract.js) used instead; the
 * answer's `ocr_source` tells the scanner which one was used.
 *
 * The image is only hashed (see IdScanResult), never stored here: the form
 * submit decides whether the photo is kept.
 */
class IdVerificationController extends Controller
{
    public function verify(Request $request, PhilippineIdVerifier $verifier, OcrSpaceClient $ocr): JsonResponse
    {
        $validated = $request->validate([
            'id_type'  => ['required', 'string', Rule::in(PhilippineIdVerifier::ID_TYPES)],
            'raw_text' => ['nullable', 'string', 'max:10000'],
            'qr_data'  => ['nullable', 'string', 'max:5000'],
            'image'    => InputRules::image(true),
        ]);

        $image    = $request->file('image');
        $idType   = $validated['id_type'];
        $qr       = $validated['qr_data'] ?? null;
        $expected = $this->expectedName($request);

        $source = 'browser';
        $text   = $validated['raw_text'] ?? '';
        $result = null;

        if (config('ocr-space.id_server_ocr', true) && $ocr->configured()) {
            [$result, $read] = $this->verifyWithServerOcr($ocr, $verifier, $image, $idType, $qr, $expected);
            if ($read) {
                $source = 'server';
            }
        }

        if ($source === 'browser') {
            // OCR.space unreachable (or turned off): fall back to the browser's text
            $result = $verifier->verify($idType, $text, $qr, $expected);
        }

        IdScanResult::remember($idType, $image, $result);

        return response()->json($result + ['ocr_source' => $source]);
    }

    /**
     * Read the card upright; if that does not verify, also read it turned
     * 90° both ways (several IDs print the name or number sideways).
     *
     * @return array{0: ?array, 1: bool} result, and whether OCR.space read anything
     */
    private function verifyWithServerOcr(
        OcrSpaceClient $ocr, PhilippineIdVerifier $verifier, UploadedFile $image,
        string $idType, ?string $qr, ?string $expected,
    ): array {
        $hash  = hash_file('sha256', $image->getRealPath());
        $bytes = file_get_contents($image->getRealPath());

        $upright = $this->cachedRead($ocr, "id-ocr:{$hash}:0", $bytes);
        if ($upright === null) {
            return [null, false];
        }

        $result = $verifier->verify($idType, $upright, $qr, $expected);
        if ($result['status'] === 'verified') {
            return [$result, true];
        }

        $sideways = [];
        foreach ([90, 270] as $deg) {
            $rotated = $this->rotate($bytes, $deg);
            if ($rotated !== null) {
                $sideways[] = $this->cachedRead($ocr, "id-ocr:{$hash}:{$deg}", $rotated) ?? '';
            }
        }

        if (trim(implode('', $sideways)) !== '') {
            $result = $verifier->verify($idType, $upright . "\n" . implode("\n", $sideways), $qr, $expected);
        }

        return [$result, true];
    }

    /** OCR text, cached (encrypted: it is personal data) for an hour per image + angle. */
    private function cachedRead(OcrSpaceClient $ocr, string $key, string $bytes): ?string
    {
        if ($hit = Cache::get($key)) {
            return Crypt::decryptString($hit);
        }
        $text = $ocr->read($bytes, 'id.jpg');
        if ($text !== null) {
            Cache::put($key, Crypt::encryptString($text), now()->addHour());
        }
        return $text;
    }

    private function rotate(string $bytes, int $degrees): ?string
    {
        if (! extension_loaded('gd') || ! ($src = @imagecreatefromstring($bytes))) {
            return null;
        }
        // imagerotate turns counter-clockwise
        $out = imagerotate($src, 360 - $degrees, 0);
        if (! $out) {
            return null;
        }
        ob_start();
        imagejpeg($out, null, 85);
        return ob_get_clean();
    }

    /** The name the tenant gave in onboarding, to compare with the card. */
    private function expectedName(Request $request): ?string
    {
        if ($draft = PendingSignup::get()) {
            return $draft['personal']['full_name'] ?? $draft['name'] ?? null;
        }

        $user = $request->user();
        return $user?->personalInformation?->full_name ?? $user?->name;
    }
}
