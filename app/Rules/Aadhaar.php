<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Validates an Aadhaar number:
 *  - 12 digits (spaces / hyphens allowed), cannot start with 0 or 1
 *  - passes the Verhoeff check digit used by UIDAI (catches typos)
 *  - optionally not already saved on another row of $table
 */
class Aadhaar implements ValidationRule
{
    public function __construct(
        private ?string $table = null,
        private ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        if (!preg_match('/^[2-9][0-9]{11}$/', $digits)) {
            $fail('The Aadhaar number must be 12 digits and cannot start with 0 or 1.');
            return;
        }

        if (!self::verhoeff($digits)) {
            $fail('This Aadhaar number is not valid - please check it for typos.');
            return;
        }

        if ($this->table) {
            $taken = DB::table($this->table)
                ->where('aadhaar_hash', self::hash($digits))
                ->when($this->ignoreId, fn ($q) => $q->where('id', '!=', $this->ignoreId))
                ->exists();

            if ($taken) {
                $fail('This Aadhaar number is already registered for another ' . rtrim($this->table, 's') . '.');
            }
        }
    }

    /** Verhoeff checksum: true when the last digit is a valid check digit for the rest. */
    public static function verhoeff(string $digits): bool
    {
        static $d = [
            [0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [1, 2, 3, 4, 0, 6, 7, 8, 9, 5],
            [2, 3, 4, 0, 1, 7, 8, 9, 5, 6], [3, 4, 0, 1, 2, 8, 9, 5, 6, 7],
            [4, 0, 1, 2, 3, 9, 5, 6, 7, 8], [5, 9, 8, 7, 6, 0, 4, 3, 2, 1],
            [6, 5, 9, 8, 7, 1, 0, 4, 3, 2], [7, 6, 5, 9, 8, 2, 1, 0, 4, 3],
            [8, 7, 6, 5, 9, 3, 2, 1, 0, 4], [9, 8, 7, 6, 5, 4, 3, 2, 1, 0],
        ];
        static $p = [
            [0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [1, 5, 7, 6, 2, 8, 3, 0, 9, 4],
            [5, 8, 0, 3, 7, 9, 6, 1, 4, 2], [8, 9, 1, 6, 0, 4, 3, 5, 2, 7],
            [9, 4, 5, 3, 1, 2, 6, 8, 7, 0], [4, 2, 8, 6, 5, 7, 3, 9, 0, 1],
            [2, 7, 9, 3, 8, 0, 6, 4, 1, 5], [7, 0, 4, 6, 9, 1, 3, 2, 5, 8],
        ];

        $c = 0;
        foreach (array_reverse(str_split($digits)) as $i => $n) {
            $c = $d[$c][$p[$i % 8][(int) $n]];
        }

        return $c === 0;
    }

    /** Keyed hash so duplicates can be found without storing or comparing plain numbers. */
    public static function hash(string $digits): string
    {
        return hash_hmac('sha256', 'aadhaar:' . $digits, config('app.key'));
    }
}
