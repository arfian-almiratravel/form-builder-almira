<?php

namespace App\Services;

use App\Enums\RegionLevel;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class RegionService
{
    /**
     * List regions for an endpoint request, ordered by name.
     *
     * @return list<array{code: string, name: string}>
     */
    public function list(
        RegionLevel $level,
        ?string $parentCode = null,
        ?string $search = null,
        int $limit = 50,
    ): array {
        $query = $this->queryFor($level);

        if ($level !== RegionLevel::Province) {
            $parentColumn = $this->parentColumn($level);

            if ($parentCode === null || $parentCode === '') {
                return [];
            }

            $query->where($parentColumn, $parentCode);
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search));
            $query->where('name', 'like', '%'.$escaped.'%');
        }

        $rows = $query->orderBy('name')->orderBy('code')->limit(max(1, min(100, $limit)))->get();

        $result = [];

        foreach ($rows as $row) {
            /** @var Model $row */
            $code = $row->getAttribute('code');
            $name = $row->getAttribute('name');

            if (! is_string($code) || ! is_string($name)) {
                continue;
            }

            $result[] = ['code' => $code, 'name' => $name];
        }

        return $result;
    }

    /**
     * Whether a region code exists at the given level.
     */
    /**
     * Cari kode wilayah berdasarkan nama (case-insensitive). Bila parentCode
     * diberikan (level selain provinsi), pencarian dibatasi ke induk tersebut.
     *
     * @return list<string> maksimal $limit kode (urut kode)
     */
    public function findCodesByName(
        RegionLevel $level,
        string $name,
        ?string $parentCode = null,
        int $limit = 2,
    ): array {
        $trimmed = trim($name);

        if ($trimmed === '') {
            return [];
        }

        $query = $this->queryFor($level);

        if ($level !== RegionLevel::Province && $parentCode !== null && $parentCode !== '') {
            $query->where($this->parentColumn($level), $parentCode);
        }

        $query->whereRaw('LOWER(name) = ?', [mb_strtolower($trimmed, 'UTF-8')]);

        $codes = [];

        foreach ($query->orderBy('code')->limit(max(1, min(10, $limit)))->get() as $row) {
            $code = $row->getAttribute('code');

            if (is_string($code)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    public function exists(RegionLevel $level, string $code): bool
    {
        return $this->queryFor($level)->whereKey($code)->exists();
    }

    /**
     * Look up the direct parent code of a region code. Returns false when the
     * code does not exist at that level, and null when the level has no parent.
     */
    public function parentCodeOf(RegionLevel $level, string $code): string|null|false
    {
        $model = $this->queryFor($level)->whereKey($code)->first();

        if ($model === null) {
            return false;
        }

        if ($level === RegionLevel::Province) {
            return null;
        }

        $parent = $model->getAttribute($this->parentColumn($level));

        return is_string($parent) ? $parent : false;
    }

    /**
     * Batch existence/parent lookup: code => parent code (null for provinces).
     * Missing codes are absent from the returned map.
     *
     * @param  list<string>  $codes
     * @return array<string, string|null>
     */
    public function parentCodesFor(RegionLevel $level, array $codes): array
    {
        $unique = array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '')));

        if ($unique === []) {
            return [];
        }

        $query = $this->queryFor($level)->whereIn('code', $unique);
        $result = [];

        if ($level === RegionLevel::Province) {
            foreach ($query->get() as $row) {
                /** @var Model $row */
                $code = $row->getAttribute('code');

                if (is_string($code)) {
                    $result[$code] = null;
                }
            }

            return $result;
        }

        $parentColumn = $this->parentColumn($level);

        foreach ($query->get() as $row) {
            /** @var Model $row */
            $code = $row->getAttribute('code');
            $parent = $row->getAttribute($parentColumn);

            if (is_string($code) && is_string($parent)) {
                $result[$code] = $parent;
            }
        }

        return $result;
    }

    public function nameOf(RegionLevel $level, string $code): ?string
    {
        $model = $this->queryFor($level)->whereKey($code)->first();

        if ($model === null) {
            return null;
        }

        $name = $model->getAttribute('name');

        return is_string($name) ? $name : null;
    }

    /**
     * Batch name lookup for export/diff formatting: code => name. Missing
     * codes are absent from the returned map.
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    public function namesFor(RegionLevel $level, array $codes): array
    {
        $unique = array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '')));

        if ($unique === []) {
            return [];
        }

        $result = [];

        foreach ($this->queryFor($level)->whereIn('code', $unique)->get() as $row) {
            /** @var Model $row */
            $code = $row->getAttribute('code');
            $name = $row->getAttribute('name');

            if (is_string($code) && is_string($name)) {
                $result[$code] = $name;
            }
        }

        return $result;
    }

    /**
     * @return Builder<Model>
     */
    private function queryFor(RegionLevel $level): Builder
    {
        /** @var Builder<Model> $builder */
        $builder = match ($level) {
            RegionLevel::Province => Province::query(),
            RegionLevel::Regency => Regency::query(),
            RegionLevel::District => District::query(),
            RegionLevel::Village => Village::query(),
        };

        return $builder;
    }

    private function parentColumn(RegionLevel $level): string
    {
        return match ($level) {
            RegionLevel::Province => '',
            RegionLevel::Regency => 'province_code',
            RegionLevel::District => 'regency_code',
            RegionLevel::Village => 'district_code',
        };
    }
}
