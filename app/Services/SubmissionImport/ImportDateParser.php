<?php

namespace App\Services\SubmissionImport;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Parser tanggal longgar untuk data historis form builder lama.
 * Semua waktu tanpa zona dianggap Asia/Jakarta (WIB) lalu dikonversi ke UTC.
 */
final class ImportDateParser
{
    /**
     * @var array<string, int>
     */
    private const MONTHS = [
        'januari' => 1, 'january' => 1, 'jan' => 1,
        'februari' => 2, 'february' => 2, 'feb' => 2, 'pebruari' => 2,
        'maret' => 3, 'march' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'june' => 6, 'jun' => 6,
        'juli' => 7, 'july' => 7, 'jul' => 7,
        'agustus' => 8, 'august' => 8, 'agu' => 8, 'ags' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nopember' => 11, 'nov' => 11, 'nop' => 11,
        'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
    ];

    private const DAY_PREFIX = '/^(?:senin|selasa|rabu|kamis|jumat|jum\'at|sabtu|minggu|ahad|monday|tuesday|wednesday|thursday|friday|saturday|sunday)\s*,?\s*/iu';

    public function parse(string $raw): ?Carbon
    {
        $parts = $this->parseParts($raw);

        if ($parts === null) {
            return null;
        }

        try {
            $date = Carbon::create(
                $parts['year'],
                $parts['month'],
                $parts['day'],
                $parts['hour'],
                $parts['minute'],
                $parts['second'],
                'Asia/Jakarta',
            );
        } catch (Throwable) {
            return null;
        }

        return $date?->utc();
    }

    public function parseLocalDate(string $raw): ?string
    {
        $parts = $this->parseParts($raw);

        if ($parts === null) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $parts['year'], $parts['month'], $parts['day']);
    }

    /**
     * @return array{year: int, month: int, day: int, hour: int, minute: int, second: int}|null
     */
    private function parseParts(string $raw): ?array
    {
        $value = preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', trim($raw));
        $value = trim(is_string($value) ? $value : $raw);

        if ($value === '') {
            return null;
        }

        $withoutDay = preg_replace(self::DAY_PREFIX, '', $value);
        $value = trim(is_string($withoutDay) ? $withoutDay : $value);

        $year = 0;
        $month = 0;
        $day = 0;
        $hour = 0;
        $minute = 0;
        $second = 0;
        $meridiem = null;

        // ISO: YYYY-MM-DD [HH:MM[:SS]]
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/u', $value, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            $hour = ($m[4] ?? '') !== '' ? (int) $m[4] : 0;
            $minute = ($m[5] ?? '') !== '' ? (int) $m[5] : 0;
            $second = ($m[6] ?? '') !== '' ? (int) $m[6] : 0;
        } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})(?:[\s,]+(?:pukul\s+|jam\s+)?(\d{1,2})[:.](\d{2})(?:[:.](\d{2}))?)?\s*(am|pm|a\.m\.|p\.m\.)?$/iu', $value, $m) === 1) {
            // Numeric day-first: DD/MM/YYYY [HH:MM[:SS]] [am/pm]
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = $this->normalizeYear((int) $m[3]);
            $hour = ($m[4] ?? '') !== '' ? (int) $m[4] : 0;
            $minute = ($m[5] ?? '') !== '' ? (int) $m[5] : 0;
            $second = ($m[6] ?? '') !== '' ? (int) $m[6] : 0;
            $meridiem = $this->normalizeMeridiem($m[7] ?? null);
        } elseif (preg_match('/^(\d{1,2})(?:st|nd|rd|th)?\s+([A-Za-z]+)\.?\s+(\d{4})(?:[\s,]+(?:pukul\s+|jam\s+)?(\d{1,2})[:.](\d{2})(?:[:.](\d{2}))?)?\s*(am|pm|a\.m\.|p\.m\.)?$/iu', $value, $m) === 1) {
            // 2 Oktober 2025 2:41 pm
            $day = (int) $m[1];
            $month = self::MONTHS[strtolower($m[2])] ?? 0;
            $year = (int) $m[3];
            $hour = ($m[4] ?? '') !== '' ? (int) $m[4] : 0;
            $minute = ($m[5] ?? '') !== '' ? (int) $m[5] : 0;
            $second = ($m[6] ?? '') !== '' ? (int) $m[6] : 0;
            $meridiem = $this->normalizeMeridiem($m[7] ?? null);
        } elseif (preg_match('/^([A-Za-z]+)\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})(?:[\s,]+(?:at\s+|pukul\s+|jam\s+)?(\d{1,2}):(\d{2})(?::(\d{2}))?)?\s*(am|pm|a\.m\.|p\.m\.)?$/iu', $value, $m) === 1) {
            // October 2, 2025 2:41 pm
            $month = self::MONTHS[strtolower($m[1])] ?? 0;
            $day = (int) $m[2];
            $year = (int) $m[3];
            $hour = ($m[4] ?? '') !== '' ? (int) $m[4] : 0;
            $minute = ($m[5] ?? '') !== '' ? (int) $m[5] : 0;
            $second = ($m[6] ?? '') !== '' ? (int) $m[6] : 0;
            $meridiem = $this->normalizeMeridiem($m[7] ?? null);
        } else {
            return null;
        }

        if ($meridiem !== null) {
            if ($hour < 1 || $hour > 12) {
                return null;
            }

            if ($meridiem === 'pm' && $hour < 12) {
                $hour += 12;
            } elseif ($meridiem === 'am' && $hour === 12) {
                $hour = 0;
            }
        }

        if (
            $year < 1900
            || $year > 2100
            || $month < 1
            || $month > 12
            || ! checkdate($month, $day, $year)
            || $hour < 0
            || $hour > 23
            || $minute < 0
            || $minute > 59
            || $second < 0
            || $second > 59
        ) {
            return null;
        }

        return [
            'year' => $year,
            'month' => $month,
            'day' => $day,
            'hour' => $hour,
            'minute' => $minute,
            'second' => $second,
        ];
    }

    private function normalizeYear(int $year): int
    {
        if ($year < 100) {
            return $year < 70 ? 2000 + $year : 1900 + $year;
        }

        return $year;
    }

    private function normalizeMeridiem(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = strtolower(str_replace('.', '', $value));

        return in_array($normalized, ['am', 'pm'], true) ? $normalized : null;
    }
}
