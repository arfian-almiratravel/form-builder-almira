<?php

namespace Tests\Unit;

use App\Services\FormSchemaReader;
use App\Services\RegionService;
use App\Services\SubmissionImport\ImportDateParser;
use App\Services\SubmissionImport\ImportValueNormalizer;
use PHPUnit\Framework\TestCase;

class ImportParsingTest extends TestCase
{
    public function test_indonesian_and_common_date_formats_convert_to_utc_or_iso_date(): void
    {
        $parser = new ImportDateParser;

        $cases = [
            ['Kamis, 2 Oktober 2025 2:41 pm', '2025-10-02 07:41:00'],
            ['Rabu, 15 Maret 2023 6:54 pm', '2023-03-15 11:54:00'],
            ['Selasa, 14 Februari 2023 10:06 am', '2023-02-14 03:06:00'],
            ['Senin, 13 Februari 2023 10:55', '2023-02-13 03:55:00'],
            ['14/02/2023 09:30', '2023-02-14 02:30:00'],
            ['2023-02-15 08:00:00', '2023-02-15 01:00:00'],
            ['2 Oktober 2025', '2025-10-01 17:00:00'],
            ['October 2, 2025 2:41 pm', '2025-10-02 07:41:00'],
            ['2 Okt 2025 12:00 am', '2025-10-01 17:00:00'],
            ['2 Okt 2025 12:30 pm', '2025-10-02 05:30:00'],
        ];

        foreach ($cases as [$input, $expectedUtc]) {
            $parsed = $parser->parse($input);
            $this->assertNotNull($parsed, "Tanggal gagal diparse: {$input}");
            $this->assertSame($expectedUtc, $parsed->utc()->format('Y-m-d H:i:s'), "Tanggal salah: {$input}");
        }

        $this->assertNull($parser->parse('31 Februari 2023'));
        $this->assertNull($parser->parse('bukan tanggal'));
        $this->assertNull($parser->parse('2025-13-40'));
        $this->assertSame('1990-02-14', $parser->parseLocalDate('14 Februari 1990'));
        $this->assertSame('2023-02-15', $parser->parseLocalDate('2023-02-15 08:00:00'));
        $this->assertNull($parser->parseLocalDate('14 Februari 1990 25:00'));
    }

    public function test_integer_parser_accepts_indonesian_formats_and_rejects_non_integers(): void
    {
        $normalizer = new ImportValueNormalizer(
            new FormSchemaReader,
            new RegionService,
            new ImportDateParser,
        );

        $valid = [
            '7000000' => 7000000,
            "7000000\t" => 7000000,
            '0' => 0,
            'Rp 4.000.000,-' => 4000000,
            'Rp. 1.500.000' => 1500000,
            'IDR 2.000.000' => 2000000,
            '1,500,000.00' => 1500000,
            '1.500.000,00' => 1500000,
            '-2.500' => -2500,
            '(1.000)' => -1000,
            '+1.250' => 1250,
        ];

        foreach ($valid as $input => $expected) {
            $this->assertSame($expected, $normalizer->parseInteger((string) $input), "Nilai salah: {$input}");
        }

        $invalid = [
            'negotiable',
            '4.900.000 - 5.000.000',
            '1.500.000,50',
            '1,5',
            '12,34,56',
            'Rp',
            '999999999999999999999999999999',
        ];

        foreach ($invalid as $input) {
            $this->assertNull($normalizer->parseInteger($input), "Seharusnya tidak valid: {$input}");
        }
    }
}
