<?php

namespace App\Http\Controllers;

use App\Services\IdScanResult;
use App\Services\PendingSignup;
use App\Services\PhilippineIdVerifier;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/id-verification/verify
 *
 * Takes what PhilippineIdScanner read in the browser and checks it. The
 * image is only hashed (see IdScanResult), never stored here: the form
 * submit decides whether the photo is kept.
 */
class IdVerificationController extends Controller
{
    public function verify(Request $request, PhilippineIdVerifier $verifier): JsonResponse
    {
        $validated = $request->validate([
            'id_type'  => ['required', 'string', Rule::in(PhilippineIdVerifier::ID_TYPES)],
            'raw_text' => ['nullable', 'string', 'max:10000'],
            'qr_data'  => ['nullable', 'string', 'max:5000'],
            'image'    => InputRules::image(true),
        ]);

        $result = $verifier->verify(
            $validated['id_type'],
            $validated['raw_text'] ?? '',
            $validated['qr_data'] ?? null,
            $this->expectedName($request),
        );

        IdScanResult::remember($validated['id_type'], $request->file('image'), $result);

        return response()->json($result);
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
