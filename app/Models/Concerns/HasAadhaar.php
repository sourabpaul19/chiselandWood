<?php

namespace App\Models\Concerns;

use App\Rules\Aadhaar as AadhaarRule;
use Illuminate\Support\Facades\Crypt;

/**
 * Stores an Aadhaar number safely on a model.
 *
 *   $model->aadhaar = '2345 6789 0124';   // encrypts, keeps last 4 + a lookup hash
 *   $model->aadhaar = null;               // removes it
 *   $model->aadhaar                       // full number (decrypted) - only when really needed
 *   $model->masked_aadhaar                // "XXXX XXXX 0124" - use this for display
 *   $model->has_aadhaar                   // bool
 */
trait HasAadhaar
{
    public function initializeHasAadhaar(): void
    {
        $this->mergeFillable(['aadhaar']);
        // Keep the raw columns out of arrays / JSON responses.
        $this->makeHidden(['aadhaar_encrypted', 'aadhaar_hash']);
    }

    /** Digits only, e.g. "2345 6789-0124" => "234567890124". */
    public static function normalizeAadhaar(?string $value): string
    {
        return preg_replace('/\D/', '', (string) $value);
    }

    public function setAadhaarAttribute($value): void
    {
        $digits = static::normalizeAadhaar($value);

        if ($digits === '') {
            $this->attributes['aadhaar_encrypted'] = null;
            $this->attributes['aadhaar_last4']     = null;
            $this->attributes['aadhaar_hash']      = null;
            return;
        }

        $this->attributes['aadhaar_encrypted'] = Crypt::encryptString($digits);
        $this->attributes['aadhaar_last4']     = substr($digits, -4);
        $this->attributes['aadhaar_hash']      = AadhaarRule::hash($digits);
    }

    public function getAadhaarAttribute(): ?string
    {
        $value = $this->attributes['aadhaar_encrypted'] ?? null;

        return $value ? Crypt::decryptString($value) : null;
    }

    public function getMaskedAadhaarAttribute(): ?string
    {
        $last4 = $this->attributes['aadhaar_last4'] ?? null;

        return $last4 ? 'XXXX XXXX ' . $last4 : null;
    }

    public function getHasAadhaarAttribute(): bool
    {
        return !empty($this->attributes['aadhaar_last4']);
    }
}
