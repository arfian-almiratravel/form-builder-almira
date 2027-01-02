<?php

namespace App\Support;

final class PublicHttpsUrl
{
    public const MAX_LENGTH = 2048;

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public static function isValid(mixed $value): bool
    {
        $trimmed = self::normalize($value);

        if ($trimmed === null || mb_strlen($trimmed) > self::MAX_LENGTH || preg_match('/\s/', $trimmed) === 1) {
            return false;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($trimmed);

        if (! is_array($parts)) {
            return false;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = $parts['host'] ?? null;

        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower(rtrim($host, '.'));

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return false;
        }

        $ipHost = trim($host, '[]');

        if (filter_var($ipHost, FILTER_VALIDATE_IP) !== false
            && filter_var($ipHost, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        return true;
    }
}
