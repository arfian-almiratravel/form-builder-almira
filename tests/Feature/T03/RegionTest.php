<?php

namespace Tests\Feature\T03;

use App\Enums\Role;
use App\Models\User;
use App\Services\FormSchemaValidator;
use Illuminate\Support\Facades\DB;

class RegionTest extends T03TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRegionFixtures();
    }

    public function test_region_endpoint_is_accessible_without_login_for_public_forms(): void
    {
        $this->getJson('/regions/province')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31', 'name' => 'Daerah Khusus Ibukota Jakarta'],
                ['code' => '32', 'name' => 'Jawa Barat'],
            ]]);

        $this->getJson('/regions/regency?parent_code=31')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31.01', 'name' => 'Kabupaten Administrasi Kepulauan Seribu'],
                ['code' => '31.71', 'name' => 'Kota Administrasi Jakarta Pusat'],
            ]]);

        $this->get('/regions/province')
            ->assertOk()
            ->assertJsonStructure(['data' => [['code', 'name']]]);
    }

    public function test_region_endpoint_returns_sorted_codes_and_names_for_all_levels(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/regions/province')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31', 'name' => 'Daerah Khusus Ibukota Jakarta'],
                ['code' => '32', 'name' => 'Jawa Barat'],
            ]]);

        $this->actingAs($user)->getJson('/regions/regency?parent_code=31')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31.01', 'name' => 'Kabupaten Administrasi Kepulauan Seribu'],
                ['code' => '31.71', 'name' => 'Kota Administrasi Jakarta Pusat'],
            ]]);

        $this->actingAs($user)->getJson('/regions/district?parent_code=31.71')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31.71.01', 'name' => 'Gambir'],
                ['code' => '31.71.02', 'name' => 'Sawah Besar'],
            ]]);

        $this->actingAs($user)->getJson('/regions/village?parent_code=31.71.01')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31.71.01.1002', 'name' => 'Cideng'],
                ['code' => '31.71.01.1001', 'name' => 'Gambir'],
            ]]);
    }

    public function test_unknown_level_returns_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/regions/country')->assertNotFound();
        $this->actingAs($user)->getJson('/regions/PROVINCE')->assertNotFound();
        $this->actingAs($user)->getJson('/regions/')->assertNotFound();
    }

    public function test_parent_code_rules_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/regions/province?parent_code=31')
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_code');

        // Empty parent_code is treated as absent and is allowed for province.
        $this->actingAs($user)->getJson('/regions/province?parent_code=')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        foreach (['regency', 'district', 'village'] as $level) {
            $this->actingAs($user)->getJson('/regions/'.$level)
                ->assertStatus(422)
                ->assertJsonValidationErrors('parent_code');

            $this->actingAs($user)->getJson('/regions/'.$level.'?parent_code[]=31')
                ->assertStatus(422)
                ->assertJsonValidationErrors('parent_code');
        }
    }

    public function test_unknown_parent_returns_empty_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/regions/regency?parent_code=99')
            ->assertOk()
            ->assertExactJson(['data' => []]);

        $this->actingAs($user)->getJson('/regions/district?parent_code=31.01')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($user)->getJson('/regions/village?parent_code=32.73.01')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_search_is_case_insensitive_contains_and_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/regions/province?search=JAKARTA')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31', 'name' => 'Daerah Khusus Ibukota Jakarta'],
            ]]);

        $this->actingAs($user)->getJson('/regions/regency?parent_code=31&search=kota')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['code' => '31.71', 'name' => 'Kota Administrasi Jakarta Pusat'],
            ]]);

        $this->actingAs($user)->getJson('/regions/province?search=tidak-ada')
            ->assertOk()
            ->assertExactJson(['data' => []]);

        $this->actingAs($user)->getJson('/regions/province?search='.str_repeat('a', 101))
            ->assertStatus(422)
            ->assertJsonValidationErrors('search');

        $this->actingAs($user)->getJson('/regions/province?search[]=a')
            ->assertStatus(422)
            ->assertJsonValidationErrors('search');
    }

    public function test_limit_defaults_to_50_and_accepts_one_to_hundred(): void
    {
        $user = User::factory()->create();

        $rows = [];

        for ($i = 1; $i <= 60; $i++) {
            $rows[] = [
                'code' => sprintf('%02d', 40 + $i),
                'name' => sprintf('Provinsi Uji %02d', $i),
            ];
        }

        DB::table('provinces')->insert($rows);

        $this->actingAs($user)->getJson('/regions/province')
            ->assertOk()
            ->assertJsonCount(50, 'data');

        $this->actingAs($user)->getJson('/regions/province?limit=2')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($user)->getJson('/regions/province?limit=100')
            ->assertOk()
            ->assertJsonCount(62, 'data');

        foreach (['0', '101', 'abc'] as $invalid) {
            $this->actingAs($user)->getJson('/regions/province?limit='.$invalid)
                ->assertStatus(422)
                ->assertJsonValidationErrors('limit');
        }
    }

    public function test_publish_validates_region_default_value_exists_in_master(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Default Wilayah');

        $province = [
            'id' => 'fld_provinsi',
            'type' => 'region_select',
            'key' => 'provinsi',
            'label' => 'Provinsi',
            'placeholder' => null,
            'helpText' => null,
            'required' => true,
            'width' => 12,
            'level' => 'province',
            'dependsOn' => null,
            'defaultValue' => '31',
            'visibleWhen' => null,
        ];
        $regency = [
            'id' => 'fld_kota',
            'type' => 'region_select',
            'key' => 'kota',
            'label' => 'Kota',
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'level' => 'regency',
            'dependsOn' => 'fld_provinsi',
            'defaultValue' => '31.71',
            'visibleWhen' => null,
        ];

        $validator = app(FormSchemaValidator::class);

        $errors = $validator->validateForPublish(
            $this->schemaWithFields([$province, $regency], $this->baseSettings('Form Default Wilayah')),
            $form,
        );
        $this->assertSame([], $errors);

        $badProvince = $province;
        $badProvince['defaultValue'] = '99';
        $errors = $validator->validateForPublish(
            $this->schemaWithFields([$badProvince], $this->baseSettings('Form Default Wilayah')),
            $form,
        );
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('defaultValue', implode(' ', $errors));
    }

    public function test_admin_and_cs_can_access_region_endpoint(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['role' => Role::Cs]);

        $this->actingAs($admin)->getJson('/regions/province')->assertOk();
        $this->actingAs($cs)->getJson('/regions/province')->assertOk();
    }
}
