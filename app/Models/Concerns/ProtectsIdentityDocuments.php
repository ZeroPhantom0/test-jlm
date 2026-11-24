<?php

namespace App\Models\Concerns;

/**
 * Data Privacy Act (RA 10173) handling for a model holding a government ID:
 * id_number is encrypted at rest (APP_KEY) and never serialized, so it
 * cannot leak through Inertia props or JSON; show masked_id_number instead.
 */
trait ProtectsIdentityDocuments
{
    public function initializeProtectsIdentityDocuments(): void
    {
        $this->mergeCasts(['id_number' => 'encrypted']);
        $this->makeHidden(['id_number']);
    }

    /** "•••• •••• 3456": enough for an admin to compare, not to reuse. */
    public function getMaskedIdNumberAttribute(): ?string
    {
        $number = $this->getAttribute('id_number');
        if (! is_string($number) || $number === '') {
            return null;
        }

        $tail = substr(preg_replace('/[^A-Z0-9]/i', '', $number), -4);
        return '•••• ' . $tail;
    }
}
