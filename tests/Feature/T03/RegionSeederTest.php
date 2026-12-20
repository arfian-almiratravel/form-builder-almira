<?php

namespace Tests\Feature\T03;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Database\Seeders\RegionSeeder;

class RegionSeederTest extends T03TestCase
{
    public function test_region_seeder_is_idempotent_on_subset_dataset(): void
    {
        $path = base_path('tests/Fixtures/regions');

        $seeder = new RegionSeeder($path);
        $seeder->run();

        $counts = [
            Province::query()->count(),
            Regency::query()->count(),
            District::query()->count(),
            Village::query()->count(),
        ];

        $this->assertSame([2, 3, 5, 10], $counts);

        // Running the same seeder again must not duplicate or change counts.
        (new RegionSeeder($path))->run();
        (new RegionSeeder)->usingDataPath($path)->run();

        $this->assertSame($counts, [
            Province::query()->count(),
            Regency::query()->count(),
            District::query()->count(),
            Village::query()->count(),
        ]);

        $province = Province::query()->findOrFail('31');
        $this->assertSame('Daerah Khusus Ibukota Jakarta', $province->name);

        $regency = Regency::query()->findOrFail('31.71');
        $this->assertSame('Kota Administrasi Jakarta Pusat', $regency->name);
        $this->assertSame('31', $regency->province_code);
        $this->assertSame('31', $regency->province->code);

        $district = District::query()->findOrFail('31.71.01');
        $this->assertSame('Gambir', $district->name);
        $this->assertSame('31.71', $district->regency_code);
        $this->assertSame('31.71', $district->regency->code);

        $village = Village::query()->findOrFail('31.71.01.1001');
        $this->assertSame('Gambir', $village->name);
        $this->assertSame('31.71.01', $village->district_code);
        $this->assertSame('31.71.01', $village->district->code);
        $this->assertNull($village->postal_code);
    }
}
