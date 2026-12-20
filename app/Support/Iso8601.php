<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class Iso8601
{
    public static function utc(?CarbonInterface $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    public static function utcRequired(CarbonInterface $value): string
    {
        return $value->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
