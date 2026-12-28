<?php

namespace Tests\Feature\T02;

use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\User;
use App\Services\FormAssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormSchemaPublishValidationTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    public function test_full_all_field_types_schema_can_be_saved_and_published_when_assets_belong_to_form(): void
    {
        Storage::fake('form_assets');
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Lengkap');
        $asset = app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image('logo.png', 20, 20),
        );

        $schema = $this->allFieldTypesSchema($asset->id);
        $draft = $this->workingDraft($form);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $schema,
        ])->assertOk();

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertOk()->assertJsonPath('data.form.status', 'published');

        $this->assertEquals($schema, $draft->fresh()->schema);
        $this->assertSame(FormStatus::Published, $form->fresh()->status);
    }

    public function test_publish_accepts_valid_visible_when_operators_and_any_logic(): void
    {
        $schema = $this->validSingleFieldSchema();
        $schema['sections'][0]['fields'][] = [
            'id' => 'fld_berkas',
            'type' => 'file_upload',
            'key' => 'berkas_pendukung',
            'label' => 'Berkas',
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'multiple' => false,
            'maxFiles' => 1,
            'accept' => ['image/jpeg', 'image/png'],
            'visibleWhen' => null,
        ];
        $schema['sections'][0]['fields'][] = $this->textField('fld_anak', 'nama_anak', [
            'label' => 'Nama Anak',
            'visibleWhen' => [
                'logic' => 'any',
                'conditions' => [
                    ['fieldId' => 'fld_nama_lengkap', 'operator' => 'neq', 'value' => 'x'],
                    ['fieldId' => 'fld_nama_lengkap', 'operator' => 'in', 'value' => ['a', 'b']],
                ],
            ],
        ]);
        $schema['sections'][0]['fields'][] = $this->textField('fld_berkas_note', 'catatan_berkas', [
            'label' => 'Catatan Berkas',
            'visibleWhen' => [
                'logic' => 'all',
                'conditions' => [
                    ['fieldId' => 'fld_berkas', 'operator' => 'not_empty'],
                    ['fieldId' => 'fld_berkas', 'operator' => 'empty'],
                ],
            ],
        ]);

        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin);
        $draft = $this->setDraftSchema($form, $schema);

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertOk();
    }

    public function test_publish_rejects_schema_without_sections_or_answerable_fields(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertPublishRejected($admin, ['schemaVersion' => 1, 'sections' => [], 'settings' => $this->baseSettings()], 'Minimal satu section');
        $this->assertPublishRejected($admin, $this->schemaWithFields([
            ['id' => 'fld_heading', 'type' => 'heading', 'width' => 12, 'text' => 'Judul'],
        ]), 'answerable');
    }

    public function test_publish_rejects_visible_when_referencing_missing_field_self_or_presentation(): void
    {
        $admin = User::factory()->admin()->create();

        $missing = $this->validSingleFieldSchema();
        $missing['sections'][0]['fields'][0]['visibleWhen'] = [
            'logic' => 'all',
            'conditions' => [['fieldId' => 'fld_tidak_ada', 'operator' => 'empty']],
        ];
        $this->assertPublishRejected($admin, $missing, 'tidak ditemukan');

        $self = $this->validSingleFieldSchema();
        $self['sections'][0]['fields'][0]['visibleWhen'] = [
            'logic' => 'all',
            'conditions' => [['fieldId' => 'fld_nama_lengkap', 'operator' => 'empty']],
        ];
        $this->assertPublishRejected($admin, $self, 'dirinya sendiri');

        $presentation = $this->validSingleFieldSchema();
        $presentation['sections'][0]['fields'][] = [
            'id' => 'fld_heading',
            'type' => 'heading',
            'width' => 12,
            'text' => 'Judul',
        ];
        $presentation['sections'][0]['fields'][0]['visibleWhen'] = [
            'logic' => 'all',
            'conditions' => [['fieldId' => 'fld_heading', 'operator' => 'empty']],
        ];
        $this->assertPublishRejected($admin, $presentation, 'presentasi');
    }

    public function test_publish_rejects_visible_when_cycles(): void
    {
        $admin = User::factory()->admin()->create();

        $twoCycle = $this->schemaWithFields([
            $this->textField('fld_alpha', 'alpha', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_beta', 'operator' => 'not_empty']],
                ],
            ]),
            $this->textField('fld_beta', 'beta', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_alpha', 'operator' => 'not_empty']],
                ],
            ]),
        ]);
        $this->assertPublishRejected($admin, $twoCycle, 'siklus');

        $threeCycle = $this->schemaWithFields([
            $this->textField('fld_alpha', 'alpha', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_beta', 'operator' => 'empty']],
                ],
            ]),
            $this->textField('fld_beta', 'beta', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_gamma', 'operator' => 'empty']],
                ],
            ]),
            $this->textField('fld_gamma', 'gamma', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_alpha', 'operator' => 'empty']],
                ],
            ]),
        ]);
        $this->assertPublishRejected($admin, $threeCycle, 'siklus');
    }

    public function test_publish_rejects_invalid_visible_when_logic_conditions_and_operators(): void
    {
        $admin = User::factory()->admin()->create();

        $badLogic = $this->validSingleFieldSchema();
        $badLogic['sections'][0]['fields'][0]['visibleWhen'] = [
            'logic' => 'xor',
            'conditions' => [['fieldId' => 'fld_nama_lengkap', 'operator' => 'empty']],
        ];
        $this->assertPublishRejected($admin, $badLogic, 'logic');

        $tooManyConditions = $this->validSingleFieldSchema();
        $conditions = [];
        for ($i = 0; $i < 11; $i++) {
            $conditions[] = ['fieldId' => 'fld_nama_lengkap', 'operator' => 'empty'];
        }
        $tooManyConditions['sections'][0]['fields'][0]['visibleWhen'] = [
            'logic' => 'all',
            'conditions' => $conditions,
        ];
        $this->assertPublishRejected($admin, $tooManyConditions, 'conditions');

        $fileEq = $this->schemaWithFields([
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'required' => false,
                'width' => 12,
                'multiple' => false,
                'maxFiles' => 1,
                'accept' => ['image/jpeg'],
                'visibleWhen' => null,
            ],
            $this->textField('fld_catatan', 'catatan', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_berkas', 'operator' => 'eq', 'value' => 'x']],
                ],
            ]),
        ]);
        $this->assertPublishRejected($admin, $fileEq, 'file_upload');

        $gtText = $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'nama_lengkap'),
            $this->textField('fld_catatan', 'catatan', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_nama_lengkap', 'operator' => 'gt', 'value' => '1']],
                ],
            ]),
        ]);
        $this->assertPublishRejected($admin, $gtText, 'tidak didukung');

        $numberString = $this->schemaWithFields([
            [
                'id' => 'fld_umur',
                'type' => 'number',
                'key' => 'umur',
                'label' => 'Umur',
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
            $this->textField('fld_catatan', 'catatan', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_umur', 'operator' => 'eq', 'value' => '18']],
                ],
            ]),
        ]);
        $this->assertPublishRejected($admin, $numberString, 'tidak cocok');

        $badDate = $this->schemaWithFields([
            [
                'id' => 'fld_tanggal',
                'type' => 'date_parts',
                'key' => 'tanggal',
                'label' => 'Tanggal',
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
            $this->textField('fld_catatan', 'catatan', [
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_tanggal', 'operator' => 'gte', 'value' => '2025-02-30']],
                ],
            ]),
        ]);
        $this->assertPublishRejected($admin, $badDate, 'tanggal ISO');
    }

    public function test_publish_rejects_invalid_region_depends_on(): void
    {
        $admin = User::factory()->admin()->create();

        $provinceField = [
            'id' => 'fld_provinsi',
            'type' => 'region_select',
            'key' => 'provinsi',
            'label' => 'Provinsi',
            'required' => true,
            'width' => 12,
            'level' => 'province',
            'dependsOn' => null,
        ];
        $regencyField = [
            'id' => 'fld_kota',
            'type' => 'region_select',
            'key' => 'kota',
            'label' => 'Kota',
            'required' => true,
            'width' => 12,
            'level' => 'regency',
            'dependsOn' => 'fld_provinsi',
        ];

        $missingParent = $regencyField;
        $missingParent['dependsOn'] = null;
        $this->assertPublishRejected($admin, $this->schemaWithFields([$provinceField, $missingParent]), 'dependsOn');

        $unknownParent = $regencyField;
        $unknownParent['dependsOn'] = 'fld_tidak_ada';
        $this->assertPublishRejected($admin, $this->schemaWithFields([$provinceField, $unknownParent]), 'tidak ditemukan');

        $textParent = $this->textField('fld_teks', 'teks');
        $toText = $regencyField;
        $toText['dependsOn'] = 'fld_teks';
        $this->assertPublishRejected($admin, $this->schemaWithFields([$textParent, $toText]), 'region_select');

        $districtToProvince = [
            'id' => 'fld_kecamatan',
            'type' => 'region_select',
            'key' => 'kecamatan',
            'label' => 'Kecamatan',
            'required' => true,
            'width' => 12,
            'level' => 'district',
            'dependsOn' => 'fld_provinsi',
        ];
        $this->assertPublishRejected($admin, $this->schemaWithFields([$provinceField, $districtToProvince]), 'level');

        $provinceWithParent = $provinceField;
        $provinceWithParent['dependsOn'] = 'fld_kota';
        $this->assertPublishRejected($admin, $this->schemaWithFields([$provinceWithParent, $regencyField]), 'province');

        $selfDepends = [
            'id' => 'fld_kota',
            'type' => 'region_select',
            'key' => 'kota',
            'label' => 'Kota',
            'required' => true,
            'width' => 12,
            'level' => 'regency',
            'dependsOn' => 'fld_kota',
        ];
        $this->assertPublishRejected($admin, $this->schemaWithFields([$selfDepends]), 'dirinya sendiri');

        // Field induk harus berada di atas field anak (urutan terbalik ditolak).
        $this->assertPublishRejected(
            $admin,
            $this->schemaWithFields([$regencyField, $provinceField]),
            'urutan terbalik',
        );
    }

    public function test_publish_rejects_invalid_options_and_layout(): void
    {
        $admin = User::factory()->admin()->create();

        $base = function (array $options, array $overrides = []): array {
            return [
                'id' => 'fld_pilihan',
                'type' => 'select',
                'key' => 'pilihan',
                'label' => 'Pilihan',
                'required' => true,
                'width' => 12,
                'options' => $options,
                ...$overrides,
            ];
        };

        $this->assertPublishRejected($admin, $this->schemaWithFields([$base([])]), 'options');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$base([
            ['value' => 'a', 'label' => 'A'],
            ['value' => 'a', 'label' => 'A2'],
        ])]), 'duplikat');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$base([
            ['value' => 'Bad Value', 'label' => 'A'],
        ])]), 'value');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$base([
            ['value' => 'a', 'label' => ''],
        ])]), 'label');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$base([
            ['value' => 'a', 'label' => 'A'],
        ], ['defaultValue' => 'b'])]), 'defaultValue');

        $many = [];
        for ($i = 0; $i < 101; $i++) {
            $many[] = ['value' => 'opsi_'.$i, 'label' => 'Opsi '.$i];
        }
        $this->assertPublishRejected($admin, $this->schemaWithFields([$base($many)]), 'options');

        $radio = [
            'id' => 'fld_radio',
            'type' => 'radio',
            'key' => 'pilih_radio',
            'label' => 'Radio',
            'required' => true,
            'width' => 12,
            'layout' => ['optionColumns' => 4],
            'options' => [['value' => 'ya', 'label' => 'Ya']],
        ];
        $this->assertPublishRejected($admin, $this->schemaWithFields([$radio]), 'optionColumns');
    }

    public function test_publish_rejects_invalid_file_upload_configuration(): void
    {
        $admin = User::factory()->admin()->create();

        $fileUpload = fn (array $overrides = []): array => array_merge([
            'id' => 'fld_berkas',
            'type' => 'file_upload',
            'key' => 'berkas',
            'label' => 'Berkas',
            'required' => false,
            'width' => 12,
            'multiple' => false,
            'maxFiles' => 1,
            'accept' => ['image/jpeg'],
        ], $overrides);

        $this->assertPublishRejected($admin, $this->schemaWithFields([$fileUpload(['maxFiles' => 2])]), 'maxFiles');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$fileUpload(['multiple' => true, 'maxFiles' => 6])]), 'maxFiles');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$fileUpload(['accept' => []])]), 'accept');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$fileUpload(['accept' => ['image/gif']])]), 'accept');
        $this->assertPublishRejected($admin, $this->schemaWithFields([$fileUpload(['defaultValue' => ['1']])]), 'defaultValue');
    }

    public function test_publish_rejects_invalid_settings_colors_and_text_lengths(): void
    {
        $admin = User::factory()->admin()->create();

        $badColor = $this->validSingleFieldSchema();
        $badColor['settings']['theme']['primaryColor'] = 'blue';
        $this->assertPublishRejected($admin, $badColor, 'primaryColor');

        $badFooter = $this->validSingleFieldSchema();
        $badFooter['settings']['footer']['backgroundColor'] = '#12345';
        $this->assertPublishRejected($admin, $badFooter, 'backgroundColor');

        $longSubmit = $this->validSingleFieldSchema();
        $longSubmit['settings']['submitLabel'] = str_repeat('a', 81);
        $this->assertPublishRejected($admin, $longSubmit, 'submitLabel');

        $emptyMessage = $this->validSingleFieldSchema();
        $emptyMessage['settings']['successMessage'] = '   ';
        $this->assertPublishRejected($admin, $emptyMessage, 'successMessage');

        $emptyHeader = $this->validSingleFieldSchema();
        $emptyHeader['settings']['header']['title'] = '';
        $this->assertPublishRejected($admin, $emptyHeader, 'header.title');

        $longSubtitle = $this->validSingleFieldSchema();
        $longSubtitle['settings']['header']['subtitle'] = str_repeat('a', 301);
        $this->assertPublishRejected($admin, $longSubtitle, 'subtitle');

        $longFooter = $this->validSingleFieldSchema();
        $longFooter['settings']['footer']['text'] = str_repeat('a', 301);
        $this->assertPublishRejected($admin, $longFooter, 'footer.text');

        $missingSettings = $this->validSingleFieldSchema();
        unset($missingSettings['settings']);
        $this->assertPublishRejected($admin, $missingSettings, 'settings');

        $longLabel = $this->validSingleFieldSchema();
        $longLabel['sections'][0]['fields'][0]['label'] = str_repeat('a', 201);
        $this->assertPublishRejected($admin, $longLabel, 'label');

        $longHelp = $this->validSingleFieldSchema();
        $longHelp['sections'][0]['fields'][0]['helpText'] = str_repeat('a', 501);
        $this->assertPublishRejected($admin, $longHelp, 'helpText');

        $emptySectionTitle = $this->validSingleFieldSchema();
        $emptySectionTitle['sections'][0]['title'] = '';
        $this->assertPublishRejected($admin, $emptySectionTitle, 'title');
    }

    public function test_publish_accepts_and_persists_valid_submit_redirect_settings(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Redirect');
        $schema = $this->validSingleFieldSchema();
        $schema['settings']['submitRedirectEnabled'] = true;
        $schema['settings']['submitRedirectUrl'] = 'https://wa.me/628123456789?text=Halo%20saya%20ingin%20mendaftar';
        $draft = $this->setDraftSchema($form, $schema);

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertOk();

        $publishedSchema = $draft->fresh()->schema;

        $this->assertTrue($publishedSchema['settings']['submitRedirectEnabled']);
        $this->assertSame(
            'https://wa.me/628123456789?text=Halo%20saya%20ingin%20mendaftar',
            $publishedSchema['settings']['submitRedirectUrl'],
        );
    }

    public function test_publish_rejects_invalid_submit_redirect_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $missingUrl = $this->validSingleFieldSchema();
        $missingUrl['settings']['submitRedirectEnabled'] = true;
        $missingUrl['settings']['submitRedirectUrl'] = null;
        $this->assertPublishRejected($admin, $missingUrl, 'submitRedirectUrl');

        $emptyUrl = $this->validSingleFieldSchema();
        $emptyUrl['settings']['submitRedirectEnabled'] = true;
        $emptyUrl['settings']['submitRedirectUrl'] = '   ';
        $this->assertPublishRejected($admin, $emptyUrl, 'submitRedirectUrl');

        $httpUrl = $this->validSingleFieldSchema();
        $httpUrl['settings']['submitRedirectEnabled'] = true;
        $httpUrl['settings']['submitRedirectUrl'] = 'http://wa.me/628123456789';
        $this->assertPublishRejected($admin, $httpUrl, 'submitRedirectUrl');

        $javascriptUrl = $this->validSingleFieldSchema();
        $javascriptUrl['settings']['submitRedirectEnabled'] = true;
        $javascriptUrl['settings']['submitRedirectUrl'] = 'javascript:alert(1)';
        $this->assertPublishRejected($admin, $javascriptUrl, 'submitRedirectUrl');

        $spaceUrl = $this->validSingleFieldSchema();
        $spaceUrl['settings']['submitRedirectEnabled'] = true;
        $spaceUrl['settings']['submitRedirectUrl'] = 'https://wa.me/628123456789?text=Halo saya';
        $this->assertPublishRejected($admin, $spaceUrl, 'submitRedirectUrl');

        $tooLongUrl = $this->validSingleFieldSchema();
        $tooLongUrl['settings']['submitRedirectEnabled'] = true;
        $tooLongUrl['settings']['submitRedirectUrl'] = 'https://wa.me/'.str_repeat('a', 2048);
        $this->assertPublishRejected($admin, $tooLongUrl, 'submitRedirectUrl');

        $nonBooleanFlag = $this->validSingleFieldSchema();
        $nonBooleanFlag['settings']['submitRedirectEnabled'] = 'ya';
        $this->assertPublishRejected($admin, $nonBooleanFlag, 'submitRedirectEnabled');

        $nonStringUrl = $this->validSingleFieldSchema();
        $nonStringUrl['settings']['submitRedirectUrl'] = ['https://wa.me/628123456789'];
        $this->assertPublishRejected($admin, $nonStringUrl, 'submitRedirectUrl');
    }

    public function test_publish_rejects_invalid_default_values_and_validation_bounds(): void
    {
        $admin = User::factory()->admin()->create();

        $stepperOutOfRange = $this->schemaWithFields([
            [
                'id' => 'fld_langkah',
                'type' => 'stepper',
                'key' => 'langkah',
                'label' => 'Langkah',
                'required' => false,
                'width' => 12,
                'defaultValue' => 10000,
            ],
        ]);
        $this->assertPublishRejected($admin, $stepperOutOfRange, 'defaultValue');

        $numberString = $this->schemaWithFields([
            [
                'id' => 'fld_umur',
                'type' => 'number',
                'key' => 'umur',
                'label' => 'Umur',
                'required' => false,
                'width' => 12,
                'defaultValue' => '18',
            ],
        ]);
        $this->assertPublishRejected($admin, $numberString, 'defaultValue');

        $invalidDate = $this->schemaWithFields([
            [
                'id' => 'fld_tanggal',
                'type' => 'date_parts',
                'key' => 'tanggal',
                'label' => 'Tanggal',
                'required' => false,
                'width' => 12,
                'validation' => ['minDate' => '2030-01-01', 'maxDate' => '2020-01-01'],
            ],
        ]);
        $this->assertPublishRejected($admin, $invalidDate, 'minDate');

        $badCalendarDate = $this->schemaWithFields([
            [
                'id' => 'fld_tanggal',
                'type' => 'date_parts',
                'key' => 'tanggal',
                'label' => 'Tanggal',
                'required' => false,
                'width' => 12,
                'defaultValue' => '2025-02-30',
            ],
        ]);
        $this->assertPublishRejected($admin, $badCalendarDate, 'defaultValue');

        $textTooLong = $this->schemaWithFields([
            $this->textField('fld_teks', 'teks', [
                'validation' => ['maxLength' => 256],
            ]),
        ]);
        $this->assertPublishRejected($admin, $textTooLong, 'maxLength');

        $invalidPhone = $this->schemaWithFields([
            [
                'id' => 'fld_telepon',
                'type' => 'phone',
                'key' => 'telepon',
                'label' => 'Telepon',
                'required' => false,
                'width' => 12,
                'defaultValue' => 'abc',
            ],
        ]);
        $this->assertPublishRejected($admin, $invalidPhone, 'defaultValue');
    }

    public function test_publish_rejects_assets_owned_by_another_form_or_missing(): void
    {
        Storage::fake('form_assets');
        $admin = User::factory()->admin()->create();
        $otherForm = $this->createFormViaService($admin, 'Form Lain');
        $otherAsset = app(FormAssetService::class)->store(
            $otherForm,
            $admin,
            UploadedFile::fake()->image('other.png', 10, 10),
        );

        $schemaWithForeignImage = $this->validSingleFieldSchema();
        $schemaWithForeignImage['sections'][0]['fields'][] = [
            'id' => 'fld_gambar',
            'type' => 'image',
            'width' => 12,
            'assetId' => $otherAsset->id,
        ];
        $this->assertPublishRejected($admin, $schemaWithForeignImage, 'bukan milik');

        $schemaWithForeignHeader = $this->validSingleFieldSchema();
        $schemaWithForeignHeader['settings']['header']['assetId'] = $otherAsset->id;
        $this->assertPublishRejected($admin, $schemaWithForeignHeader, 'bukan milik');

        $schemaWithMissingImage = $this->validSingleFieldSchema();
        $schemaWithMissingImage['sections'][0]['fields'][] = [
            'id' => 'fld_gambar',
            'type' => 'image',
            'width' => 12,
            'assetId' => 999999,
        ];
        $this->assertPublishRejected($admin, $schemaWithMissingImage, 'bukan milik');
    }

    public function test_publish_rejects_invalid_field_ids_keys_and_duplicates(): void
    {
        $admin = User::factory()->admin()->create();

        $shortId = $this->schemaWithFields([
            $this->textField('fld_ab', 'nama'),
        ]);
        $this->assertPublishRejected($admin, $shortId, 'format id');

        $badKey = $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'NamaLengkap'),
        ]);
        $this->assertPublishRejected($admin, $badKey, 'nama internal field tidak valid');

        $duplicateKey = $this->schemaWithFields([
            $this->textField('fld_nama_satu', 'nama'),
            $this->textField('fld_nama_dua', 'nama'),
        ]);
        $this->assertPublishRejected($admin, $duplicateKey, 'duplikat');

        $duplicateId = $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'nama_satu'),
            $this->textField('fld_nama_lengkap', 'nama_dua'),
        ]);
        $this->assertPublishRejected($admin, $duplicateId, 'duplikat');
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function assertPublishRejected(User $admin, array $schema, ?string $messageContains = null): array
    {
        $form = $this->createFormViaService($admin, 'Form Validasi');
        $draft = $this->setDraftSchema($form, $schema);

        $response = $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('schema');

        $errors = $response->json('errors.schema');
        $this->assertIsArray($errors);
        $this->assertNotEmpty($errors);

        $messages = array_values(array_map(
            static fn (mixed $error): string => is_string($error) ? $error : '',
            $errors,
        ));

        if ($messageContains !== null) {
            $this->assertStringContainsString($messageContains, implode(' ', $messages));
        }

        $this->assertSame(FormStatus::Draft, $form->fresh()->status);
        $this->assertNull($form->fresh()->current_version_id);
        $this->assertSame(FormVersionStatus::Draft, $draft->fresh()->status);
        $this->assertSame(1, $form->versions()->count());

        return $messages;
    }
}
