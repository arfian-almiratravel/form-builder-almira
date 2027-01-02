<?php

namespace App\Support;

final class N8nWebhookUrl
{
    public const MAX_LENGTH = PublicHttpsUrl::MAX_LENGTH;

    public static function normalize(mixed $value): ?string
    {
        return PublicHttpsUrl::normalize($value);
    }

    public static function isValid(mixed $value): bool
    {
        return PublicHttpsUrl::isValid($value);
    }
}
