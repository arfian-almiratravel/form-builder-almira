<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Cs = 'cs';

    /**
     * Human-readable label for UI and messages (Indonesian).
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Cs => 'CS',
        };
    }
}
