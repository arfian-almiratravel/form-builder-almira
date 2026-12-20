<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeds Indonesian master regions (provinces, regencies, districts, villages).
 *
 * Dataset source:
 * - Repository: https://github.com/cahyadsn/wilayah
 * - File: db/wilayah.sql (Kepmendagri No. 300.2.2-2138 Tahun 2025)
 * - Commit: d68e8d5516f969d1905d0b2940f20034becb0db7 (2026-02-13, MIT License)
 * - Converted to gzipped TSV under database/seeders/data/regions/:
 *   `code<TAB>name` per line; parent codes are derived from the dotted
 *   Kemendagri code prefix. No postal code data was present in the source.
 *
 * Idempotent: each level is upserted by primary key `code` in chunks.
 */
class RegionSeeder extends Seeder
{
    private const CHUNK_SIZE = 500;

    private string $dataPath;

    public function __construct(?string $dataPath = null)
    {
        $this->dataPath = $dataPath ?? database_path('seeders/data/regions');
    }

    /**
     * Override the dataset directory (used by tests with a small subset).
     */
    public function usingDataPath(string $path): self
    {
        $this->dataPath = $path;

        return $this;
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedRows('provinces', static function (array $chunk): void {
                Province::query()->upsert($chunk, ['code'], ['name']);
            }, static function (string $code, string $name): array {
                return ['code' => $code, 'name' => $name];
            });

            $this->seedRows('regencies', static function (array $chunk): void {
                Regency::query()->upsert($chunk, ['code'], ['province_code', 'name']);
            }, static function (string $code, string $name): array {
                return ['code' => $code, 'province_code' => self::parentCode($code), 'name' => $name];
            });

            $this->seedRows('districts', static function (array $chunk): void {
                District::query()->upsert($chunk, ['code'], ['regency_code', 'name']);
            }, static function (string $code, string $name): array {
                return ['code' => $code, 'regency_code' => self::parentCode($code), 'name' => $name];
            });

            $this->seedRows('villages', static function (array $chunk): void {
                Village::query()->upsert($chunk, ['code'], ['district_code', 'name']);
            }, static function (string $code, string $name): array {
                return ['code' => $code, 'district_code' => self::parentCode($code), 'name' => $name];
            });
        });

        $this->command?->info(sprintf(
            'RegionSeeder selesai: provinsi=%d, kabupaten/kota=%d, kecamatan=%d, desa/kelurahan=%d.',
            Province::query()->count(),
            Regency::query()->count(),
            District::query()->count(),
            Village::query()->count(),
        ));
    }

    /**
     * @param  callable(list<array<string, mixed>>): void  $upsert
     * @param  callable(string, string): array<string, mixed>  $mapRow
     */
    private function seedRows(string $name, callable $upsert, callable $mapRow): void
    {
        $path = $this->dataPath.'/'.$name.'.tsv.gz';

        if (! is_file($path)) {
            throw new RuntimeException("Berkas dataset wilayah tidak ditemukan: {$path}");
        }

        $handle = gzopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Gagal membuka berkas dataset wilayah: {$path}");
        }

        $chunk = [];

        try {
            while (($line = gzgets($handle)) !== false) {
                $line = rtrim($line, "\r\n");

                if ($line === '') {
                    continue;
                }

                $parts = explode("\t", $line, 2);

                if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                    throw new RuntimeException("Baris dataset wilayah tidak valid pada {$name}.");
                }

                $chunk[] = $mapRow($parts[0], $parts[1]);

                if (count($chunk) >= self::CHUNK_SIZE) {
                    $upsert($chunk);
                    $chunk = [];
                }
            }
        } finally {
            gzclose($handle);
        }

        if ($chunk !== []) {
            $upsert($chunk);
        }
    }

    private static function parentCode(string $code): string
    {
        $position = strrpos($code, '.');

        if ($position === false) {
            throw new RuntimeException("Kode wilayah tidak memiliki induk: {$code}");
        }

        return substr($code, 0, $position);
    }
}
