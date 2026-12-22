<?php

namespace Tests\Feature\T02;

use App\Models\Form;
use App\Models\FormAsset;
use App\Models\FormCategory;
use App\Models\FormTemplate;
use App\Models\User;
use App\Services\FormAssetService;
use App\Services\FormPublisher;
use App\Services\FormTemplateService;
use App\Support\Iso8601;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormTemplateTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('form_assets');
    }

    /**
     * @return array<string, mixed>
     */
    private function schemaWithAssets(int $headerAssetId, int $imageAssetId): array
    {
        $settings = $this->baseSettings('Judul Lama Template');
        $settings['submitLabel'] = 'Kirim Pendaftaran';
        $settings['successMessage'] = 'Pendaftaran berhasil dikirim.';
        $settings['header']['assetId'] = $headerAssetId;
        $settings['header']['subtitle'] = 'Subjudul khusus template';
        $settings['theme']['primaryColor'] = '#0f766e';
        $settings['footer']['text'] = 'Footer Khusus Template';
        $settings['footer']['backgroundColor'] = '#7c2d12';

        return $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => true,
                'validation' => ['minLength' => 2, 'maxLength' => 120],
            ]),
            [
                'id' => 'fld_paket',
                'type' => 'select',
                'key' => 'paket',
                'label' => 'Paket',
                'placeholder' => 'Pilih paket',
                'helpText' => 'Pilih salah satu paket.',
                'required' => true,
                'width' => 6,
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler'],
                    ['value' => 'premium', 'label' => 'Premium'],
                ],
                'defaultValue' => 'reguler',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_catatan_tambahan',
                'type' => 'text',
                'key' => 'catatan_tambahan',
                'label' => 'Catatan Tambahan',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [
                        [
                            'fieldId' => 'fld_paket',
                            'operator' => 'eq',
                            'value' => 'premium',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'fld_gambar_template',
                'type' => 'image',
                'width' => 12,
                'assetId' => $imageAssetId,
                'alt' => 'Gambar Template',
                'caption' => 'Keterangan gambar template',
            ],
        ], $settings);
    }

    private function uploadAsset(Form $form, User $admin, string $name): FormAsset
    {
        return app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image($name, 24, 24),
        );
    }

    private function createCategory(string $name, int $sortOrder): FormCategory
    {
        return FormCategory::query()->create([
            'name' => $name,
            'sort_order' => $sortOrder,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_save_working_draft_as_template_and_see_it_in_index(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Closingan Haji Plus 2027');

        // Versi published berbeda dari draft kerja terbaru.
        $draft = $this->workingDraft($form);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        $form->refresh();

        $logo = $this->uploadAsset($form, $admin, 'logo.png');
        $gambar = $this->uploadAsset($form, $admin, 'gambar.png');
        $draftSchema = $this->schemaWithAssets($logo->id, $gambar->id);
        $this->setDraftSchema($form, $draftSchema);

        $this->actingAs($admin)
            ->post("/admin/forms/{$form->slug}/template", [
                'name' => '  Template Closingan Haji Plus  ',
                'description' => '  Dipakai untuk form closingan tahunan.  ',
            ])
            ->assertRedirect(route('admin.templates.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Template dibuat.');

        $template = FormTemplate::query()->firstOrFail();
        $this->assertSame('Template Closingan Haji Plus', $template->name);
        $this->assertSame('Dipakai untuk form closingan tahunan.', $template->description);
        $this->assertSame($admin->id, $template->created_by);
        $this->assertEquals($draftSchema, $template->schema);
        $this->assertSame(4, count($template->schema['sections'][0]['fields'] ?? []));
        $this->assertSame(
            'Nama Lengkap',
            $template->schema['sections'][0]['fields'][0]['label'] ?? null,
        );

        // Snapshot tidak berubah saat form sumber diubah setelahnya.
        $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $this->assertEquals($draftSchema, $template->fresh()->schema);

        $this->actingAs($admin)
            ->get('/admin/templates')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/templates/index')
                ->has('templates', 1)
                ->where('templates.0.id', $template->id)
                ->where('templates.0.name', 'Template Closingan Haji Plus')
                ->where('templates.0.description', 'Dipakai untuk form closingan tahunan.')
                ->where('templates.0.sections_count', 1)
                ->where('templates.0.fields_count', 4)
                ->where('templates.0.updated_at', Iso8601::utcRequired($template->updated_at))
                ->has('categories', 1)
            );

        $this->actingAs($admin)
            ->get('/admin/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/index')
                ->where('templates', [
                    ['id' => $template->id, 'name' => 'Template Closingan Haji Plus'],
                ])
            );
    }

    public function test_admin_can_create_form_from_template_copies_schema_assets_and_replaces_header_title(): void
    {
        $admin = User::factory()->admin()->create();
        $umum = $this->createCategory('Umum', 1);
        $haji = $this->createCategory('Haji', 2);

        $source = $this->createFormViaService($admin, 'Form Sumber Template');
        $logo = $this->uploadAsset($source, $admin, 'logo.png');
        $gambar = $this->uploadAsset($source, $admin, 'gambar.png');
        $sourceSchema = $this->schemaWithAssets($logo->id, $gambar->id);
        $this->setDraftSchema($source, $sourceSchema);
        $template = app(FormTemplateService::class)->createFromForm(
            $source,
            $admin,
            'Template Sumber',
            'Deskripsi sumber',
        );

        $logoPath = $logo->path;
        $gambarPath = $gambar->path;

        // Jalur 1: halaman Template -> Gunakan Template.
        $response = $this->actingAs($admin)->post("/admin/templates/{$template->id}/use", [
            'name' => 'Form Baru Dari Template',
            'category_id' => $haji->id,
        ]);

        $form = Form::query()->where('name', 'Form Baru Dari Template')->firstOrFail();
        $response->assertRedirect(route('admin.forms.builder', $form))
            ->assertSessionHasNoErrors();

        $this->assertSame('form-baru-dari-template', $form->slug);
        $this->assertSame($haji->id, $form->category_id);
        $this->assertSame('draft', $form->status->value);
        $this->assertNull($form->current_version_id);

        $draft = $this->workingDraft($form);
        $schema = $draft->schema;

        $this->assertSame(1, $draft->version_no);
        $this->assertSame('Form Baru Dari Template', $schema['settings']['header']['title'] ?? null);
        $this->assertSame('Subjudul khusus template', $schema['settings']['header']['subtitle'] ?? null);
        $this->assertSame('Kirim Pendaftaran', $schema['settings']['submitLabel'] ?? null);
        $this->assertSame('Pendaftaran berhasil dikirim.', $schema['settings']['successMessage'] ?? null);
        $this->assertSame('#0f766e', $schema['settings']['theme']['primaryColor'] ?? null);
        $this->assertSame('Footer Khusus Template', $schema['settings']['footer']['text'] ?? null);
        $this->assertSame('#7c2d12', $schema['settings']['footer']['backgroundColor'] ?? null);

        $fields = $schema['sections'][0]['fields'] ?? [];
        $this->assertCount(4, $fields);
        $this->assertSame('fld_nama_lengkap', $fields[0]['id'] ?? null);
        $this->assertEquals(['minLength' => 2, 'maxLength' => 120], $fields[0]['validation'] ?? null);
        $this->assertEquals([
            ['value' => 'reguler', 'label' => 'Reguler'],
            ['value' => 'premium', 'label' => 'Premium'],
        ], $fields[1]['options'] ?? null);
        $this->assertSame('premium', $fields[2]['visibleWhen']['conditions'][0]['value'] ?? null);

        // Aset disalin ke form baru dan seluruh assetId di schema di-remap.
        $newAssets = FormAsset::query()
            ->where('form_id', $form->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $newAssets);
        $this->assertSame([$logo->id, $gambar->id], FormAsset::query()
            ->where('form_id', $source->id)
            ->orderBy('id')
            ->pluck('id')
            ->all());

        $newLogo = $newAssets->firstWhere('original_name', 'logo.png');
        $newGambar = $newAssets->firstWhere('original_name', 'gambar.png');
        $this->assertInstanceOf(FormAsset::class, $newLogo);
        $this->assertInstanceOf(FormAsset::class, $newGambar);
        $this->assertNotSame($logo->id, $newLogo->id);
        $this->assertNotSame($gambar->id, $newGambar->id);
        $this->assertSame($admin->id, $newLogo->uploaded_by);
        $this->assertSame('form_assets', $newLogo->disk);
        $this->assertStringStartsWith('forms/'.$form->id.'/', $newLogo->path);
        $this->assertStringStartsWith('forms/'.$form->id.'/', $newGambar->path);
        $this->assertNotSame($logoPath, $newLogo->path);
        $this->assertNotSame($gambarPath, $newGambar->path);
        Storage::disk('form_assets')->assertExists($logoPath);
        Storage::disk('form_assets')->assertExists($gambarPath);
        Storage::disk('form_assets')->assertExists($newLogo->path);
        Storage::disk('form_assets')->assertExists($newGambar->path);
        $this->assertSame(
            Storage::disk('form_assets')->get($logoPath),
            Storage::disk('form_assets')->get($newLogo->path),
        );
        $this->assertSame(
            Storage::disk('form_assets')->get($gambarPath),
            Storage::disk('form_assets')->get($newGambar->path),
        );

        $this->assertSame($newLogo->id, $schema['settings']['header']['assetId'] ?? null);
        $this->assertSame($newGambar->id, $fields[3]['assetId'] ?? null);

        // Template dan form sumber tidak berubah.
        $this->assertSame($logo->id, $template->fresh()->schema['settings']['header']['assetId'] ?? null);
        $this->assertSame($gambar->id, $template->fresh()->schema['sections'][0]['fields'][3]['assetId'] ?? null);
        $this->assertEquals($sourceSchema, $this->workingDraft($source)->schema);

        // Schema hasil salinan valid untuk dipublish (aset milik form baru).
        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        $this->assertSame('published', $form->fresh()->status->value);

        // Jalur 2: dialog Buat Form Baru di Kelola Form dengan template_id.
        $secondResponse = $this->actingAs($admin)->post('/admin/forms', [
            'name' => 'Form Kedua Dari Template',
            'category_id' => $umum->id,
            'template_id' => $template->id,
        ]);
        $secondForm = Form::query()->where('name', 'Form Kedua Dari Template')->firstOrFail();
        $secondResponse->assertRedirect(route('admin.forms.builder', $secondForm))
            ->assertSessionHasNoErrors();

        $secondDraft = $this->workingDraft($secondForm);
        $secondSchema = $secondDraft->schema;
        $secondAssets = FormAsset::query()
            ->where('form_id', $secondForm->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $secondAssets);
        $this->assertSame('Form Kedua Dari Template', $secondSchema['settings']['header']['title'] ?? null);
        $this->assertSame($umum->id, $secondForm->category_id);
        $this->assertSame(
            $secondAssets->firstWhere('original_name', 'logo.png')?->id,
            $secondSchema['settings']['header']['assetId'] ?? null,
        );
        $this->assertSame(
            $secondAssets->firstWhere('original_name', 'gambar.png')?->id,
            $secondSchema['sections'][0]['fields'][3]['assetId'] ?? null,
        );
        $this->assertNotContains(
            $secondAssets->firstWhere('original_name', 'logo.png')?->id,
            [$logo->id, $newLogo->id],
        );
        $this->assertCount(2, FormAsset::query()->where('form_id', $source->id)->get());

        // Template id tidak valid ditolak.
        $this->actingAs($admin)->post('/admin/forms', [
            'name' => 'Form Template Tidak Ada',
            'category_id' => $umum->id,
            'template_id' => 999999,
        ])->assertSessionHasErrors('template_id');
        $this->assertDatabaseMissing('forms', ['name' => 'Form Template Tidak Ada']);
    }

    public function test_admin_can_update_and_delete_template_with_validation_and_duplicate_name_guard(): void
    {
        $admin = User::factory()->admin()->create();
        $source = $this->createFormViaService($admin, 'Form Sumber');
        $this->setDraftSchema($source, $this->validSingleFieldSchema());
        $service = app(FormTemplateService::class);

        $templateA = $service->createFromForm($source, $admin, 'Template A', 'Deskripsi A');
        $templateB = $service->createFromForm($source, $admin, 'Template B');

        // Validasi create from form.
        $this->actingAs($admin)->post("/admin/forms/{$source->slug}/template", [])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post("/admin/forms/{$source->slug}/template", [
            'name' => str_repeat('a', 151),
        ])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post("/admin/forms/{$source->slug}/template", [
            'name' => 'Template A',
        ])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post("/admin/forms/{$source->slug}/template", [
            'name' => 'Template Deskripsi Panjang',
            'description' => str_repeat('b', 501),
        ])->assertSessionHasErrors('description');
        $this->assertSame(2, FormTemplate::query()->count());

        $originalSchema = $templateA->schema;

        // Update nama dan deskripsi (trim).
        $this->actingAs($admin)->from('/admin/templates')->put("/admin/templates/{$templateA->id}", [
            'name' => '  Template A Baru  ',
            'description' => '  Deskripsi Baru  ',
        ])->assertRedirect('/admin/templates')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Template diperbarui.');

        $templateA->refresh();
        $this->assertSame('Template A Baru', $templateA->name);
        $this->assertSame('Deskripsi Baru', $templateA->description);
        $this->assertEquals($originalSchema, $templateA->schema);

        // Nama sendiri boleh dipertahankan; deskripsi kosong menjadi null.
        $this->actingAs($admin)->from('/admin/templates')->put("/admin/templates/{$templateA->id}", [
            'name' => 'Template A Baru',
            'description' => '   ',
        ])->assertRedirect('/admin/templates')
            ->assertSessionHasNoErrors();
        $this->assertNull($templateA->fresh()->description);

        // Nama duplikat template lain ditolak.
        $this->actingAs($admin)->put("/admin/templates/{$templateA->id}", [
            'name' => 'Template B',
            'description' => null,
        ])->assertSessionHasErrors('name');

        // Hapus template tidak memengaruhi form yang dibuat darinya.
        $createdForm = $service->createFormFromTemplate(
            $templateA->fresh(),
            $admin,
            'Form Hasil Template A',
        );
        $createdSchema = $this->workingDraft($createdForm)->schema;

        $this->actingAs($admin)->from('/admin/templates')
            ->delete("/admin/templates/{$templateA->id}")
            ->assertRedirect('/admin/templates')
            ->assertSessionHas('success', 'Template dihapus.');

        $this->assertDatabaseMissing('form_templates', ['id' => $templateA->id]);
        $this->assertDatabaseHas('form_templates', ['id' => $templateB->id]);
        $this->assertDatabaseHas('forms', ['id' => $createdForm->id, 'name' => 'Form Hasil Template A']);
        $this->assertEquals($createdSchema, $this->workingDraft($createdForm)->schema);
    }

    public function test_template_routes_are_admin_only(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $source = $this->createFormViaService($admin, 'Form Sumber Admin');
        $this->setDraftSchema($source, $this->validSingleFieldSchema());
        $template = app(FormTemplateService::class)->createFromForm($source, $admin, 'Template Admin');

        $this->get('/admin/templates')->assertRedirect(route('login'));
        $this->post("/admin/forms/{$source->slug}/template", ['name' => 'Guest Template'])
            ->assertRedirect(route('login'));
        $this->post("/admin/templates/{$template->id}/use", ['name' => 'Guest Form'])
            ->assertRedirect(route('login'));
        $this->put("/admin/templates/{$template->id}", ['name' => 'Guest Edit'])
            ->assertRedirect(route('login'));
        $this->delete("/admin/templates/{$template->id}")->assertRedirect(route('login'));

        $this->actingAs($cs)->get('/admin/templates')->assertForbidden();
        $this->actingAs($cs)
            ->post("/admin/forms/{$source->slug}/template", ['name' => 'CS Template'])
            ->assertForbidden();
        $this->actingAs($cs)
            ->post("/admin/templates/{$template->id}/use", ['name' => 'CS Form'])
            ->assertForbidden();
        $this->actingAs($cs)
            ->put("/admin/templates/{$template->id}", ['name' => 'CS Edit'])
            ->assertForbidden();
        $this->actingAs($cs)
            ->delete("/admin/templates/{$template->id}")
            ->assertForbidden();
        $this->actingAs($cs)->post('/admin/forms', [
            'name' => 'CS Form via Store',
            'template_id' => $template->id,
        ])->assertForbidden();

        $this->assertSame(1, FormTemplate::query()->count());
        $this->assertSame('Template Admin', $template->fresh()->name);
        $this->assertSame(1, Form::query()->count());
    }

    public function test_using_template_with_missing_asset_references_maps_asset_ids_to_null(): void
    {
        $admin = User::factory()->admin()->create();
        $source = $this->createFormViaService($admin, 'Form Sumber Aset Hilang');
        $schema = $this->validSingleFieldSchema();
        $schema['settings']['header']['assetId'] = 999991;
        $schema['sections'][0]['fields'][] = [
            'id' => 'fld_gambar_hilang',
            'type' => 'image',
            'width' => 12,
            'assetId' => 999992,
            'alt' => 'Gambar hilang',
            'caption' => null,
        ];
        $this->setDraftSchema($source, $schema);
        $template = app(FormTemplateService::class)->createFromForm($source, $admin, 'Template Aset Hilang');

        $form = app(FormTemplateService::class)->createFormFromTemplate(
            $template,
            $admin,
            'Form Dari Template Aset Hilang',
        );
        $newSchema = $this->workingDraft($form)->schema;

        $this->assertArrayHasKey('assetId', $newSchema['settings']['header']);
        $this->assertNull($newSchema['settings']['header']['assetId']);
        $this->assertArrayHasKey('assetId', $newSchema['sections'][0]['fields'][1]);
        $this->assertNull($newSchema['sections'][0]['fields'][1]['assetId']);
        $this->assertSame(0, FormAsset::query()->where('form_id', $form->id)->count());
        $this->assertSame(999991, $template->fresh()->schema['settings']['header']['assetId'] ?? null);
    }
}
