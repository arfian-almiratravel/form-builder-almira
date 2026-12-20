<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Strict YYYY-MM-DD calendar date validation (rejects normalized overflow
 * dates such as 2026-02-30).
 */
final class DateYmd implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            $fail('Format tanggal harus YYYY-MM-DD.');

            return;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if (! checkdate($month, $day, $year)) {
            $fail('Tanggal tidak valid.');
        }
    }
}
