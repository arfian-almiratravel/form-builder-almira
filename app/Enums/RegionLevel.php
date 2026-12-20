<?php

namespace App\Enums;

enum RegionLevel: string
{
    case Province = 'province';
    case Regency = 'regency';
    case District = 'district';
    case Village = 'village';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $level): string => $level->value, self::cases());
    }

    public function parentLevel(): ?self
    {
        return match ($this) {
            self::Province => null,
            self::Regency => self::Province,
            self::District => self::Regency,
            self::Village => self::District,
        };
    }
}
