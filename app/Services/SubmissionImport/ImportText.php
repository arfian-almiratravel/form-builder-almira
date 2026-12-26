<?php

namespace App\Services\SubmissionImport;

use Illuminate\Support\Str;

final class ImportText
{
    public static function normalizeNewlines(string $value): string
    {
        return str_replace(["\r\n", "\r"], "\n", $value);
    }

    /**
     * Trim outer whitespace/newlines while keeping internal line breaks.
     */
    public static function trimValue(string $value): string
    {
        return trim(self::normalizeNewlines($value));
    }

    public static function displayLabel(string $value): string
    {
        $normalized = self::normalizeNewlines($value);
        $collapsed = preg_replace('/\s+/u', ' ', $normalized);

        return trim(is_string($collapsed) ? $collapsed : $normalized);
    }

    /**
     * Stable key for pair labels (case-insensitive, whitespace-collapsed).
     */
    public static function labelKey(string $value): string
    {
        return mb_strtolower(self::displayLabel($value), 'UTF-8');
    }

    /**
     * Aggressive comparison key for auto-suggesting field labels/keys.
     */
    public static function matchKey(string $value): string
    {
        $lower = mb_strtolower(self::displayLabel($value), 'UTF-8');
        $ascii = Str::ascii($lower);
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $ascii);

        return trim(is_string($normalized) ? $normalized : $ascii);
    }
}
