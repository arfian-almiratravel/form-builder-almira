<?php

namespace Tests\Feature\T02;

use App\Models\FormAsset;
use App\Models\User;
use App\Services\FormAssetService;
use App\Services\FormPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormAssetTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('form_assets');
    }

    public function test_admin_can_upload_private_form_asset(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Aset');

        $response = $this->actingAs($admin)->post(
            route('admin.forms.assets.store', $form),
            ['file' => UploadedFile::fake()->image('logo.png', 24, 24)],
            ['Accept' => 'application/json'],
        );

        $response->assertStatus(201)
            ->assertJsonStructure(['data' => ['asset' => ['id', 'url', 'name', 'mime_type', 'size_bytes']]])
            ->assertJsonPath('data.asset.name', 'logo.png')
            ->assertJsonPath('data.asset.mime_type', 'image/png');

        $asset = FormAsset::query()->firstOrFail();

        $response->assertJsonPath('data.asset.id', $asset->id)
            ->assertJsonPath('data.asset.url', '/form-assets/'.$asset->id)
            ->assertJsonPath('data.asset.size_bytes', $asset->size_bytes);

        $this->assertSame($form->id, $asset->form_id);
        $this->assertSame($admin->id, $asset->uploaded_by);
        $this->assertSame('form_assets', $asset->disk);
        $this->assertStringStartsWith('forms/'.$form->id.'/', $asset->path);
        $this->assertStringNotContainsString('logo', $asset->path);
        Storage::disk('form_assets')->assertExists($asset->path);
    }

    public function test_admin_can_upload_jpeg_and_exact_four_megabyte_file(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Aset Batas');

        $jpeg = $this->actingAs($admin)->post(
            route('admin.forms.assets.store', $form),
            ['file' => UploadedFile::fake()->image('foto.jpg', 20, 20)],
            ['Accept' => 'application/json'],
        );

        $jpeg->assertStatus(201)->assertJsonPath('data.asset.mime_type', 'image/jpeg');

        $boundary = UploadedFile::fake()->image('pas.png', 10, 10)->size(4096);

        $this->actingAs($admin)->post(
            route('admin.forms.assets.store', $form),
            ['file' => $boundary],
            ['Accept' => 'application/json'],
        )->assertStatus(201);

        $this->assertSame(4194304, FormAsset::query()->where('original_name', 'pas.png')->value('size_bytes'));
        $this->assertSame(2, FormAsset::query()->count());
    }

    public function test_asset_upload_rejects_invalid_mime_oversize_missing_and_spoofed_files(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Aset Invalid');

        $this->actingAs($admin)->post(
            route('admin.forms.assets.store', $form),
            [],
            ['Accept' => 'application/json'],
        )->assertStatus(422)->assertJsonValidationErrors('file');

        $this->actingAs($admin)->post(
            route('admin.forms.assets.store', $form),
            ['file' => UploadedFile::fake()->create('dokumen.pdf', 50, 'application/pdf')],
            ['Accept' => 'application/json'],
        )->assertStatus(422)->assertJsonValidationErrors('file');

        $spoofPath = tempnam(sys_get_temp_dir(), 'spoof');
        $this->assertIsString($spoofPath);
        file_put_contents($spoofPath, '<?php echo "not an image";');
        $spoof = new UploadedFile($spoofPath, 'spoof.png', 'image/png', null, true);

        try {
            $this->actingAs($admin)->post(
                route('admin.forms.assets.store', $form),
                ['file' => $spoof],
                ['Accept' => 'application/json'],
            )->assertStatus(422)->assertJsonValidationErrors('file');
        } finally {
            @unlink($spoofPath);
        }

        $this->actingAs($admin)->post(
            route('admin.forms.assets.store', $form),
            ['file' => UploadedFile::fake()->image('besar.png', 20, 20)->size(4097)],
            ['Accept' => 'application/json'],
        )->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(0, FormAsset::query()->count());
        $this->assertSame([], Storage::disk('form_assets')->allFiles());
    }

    public function test_form_asset_show_is_public_for_published_forms_and_404_for_draft_for_guests(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $draftForm = $this->createFormViaService($admin, 'Form Aset Draft');
        $draftAsset = app(FormAssetService::class)->store(
            $draftForm,
            $admin,
            UploadedFile::fake()->image('draft.png', 16, 16),
        );

        // Form masih draft: tamu tidak boleh melihat aset.
        $this->get('/form-assets/'.$draftAsset->id)->assertNotFound();

        // Form published: aset dapat diakses publik untuk halaman isi form.
        $form = $this->createFormViaService($admin, 'Form Aset Akses');
        $file = UploadedFile::fake()->image('logo.png', 16, 16);
        $content = $file->getContent();
        $asset = app(FormAssetService::class)->store($form, $admin, $file);
        $draft = $this->workingDraft($form);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        app(FormPublisher::class)->publish($form, $draft->id, $admin);

        $this->get('/form-assets/'.$asset->id)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent($content);

        $response = $this->actingAs($cs)
            ->get('/form-assets/'.$asset->id);

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent($content);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $this->actingAs($admin)
            ->get('/form-assets/'.$asset->id)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_form_asset_show_returns_404_for_missing_record_or_missing_file(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Aset Hilang');

        $this->actingAs($admin)
            ->get('/form-assets/999999')
            ->assertNotFound();

        $asset = FormAsset::query()->create([
            'form_id' => $form->id,
            'uploaded_by' => $admin->id,
            'original_name' => 'hilang.png',
            'disk' => 'form_assets',
            'path' => 'forms/'.$form->id.'/missing.png',
            'mime_type' => 'image/png',
            'size_bytes' => 100,
        ]);

        $this->actingAs($admin)
            ->get('/form-assets/'.$asset->id)
            ->assertNotFound();
    }

    public function test_cs_cannot_upload_form_asset_and_guest_gets_unauthorized_json(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->createFormViaService($admin, 'Form Aset Role');

        $this->post(
            route('admin.forms.assets.store', $form),
            ['file' => UploadedFile::fake()->image('logo.png', 10, 10)],
            ['Accept' => 'application/json'],
        )->assertUnauthorized()->assertJsonStructure(['message']);

        $this->actingAs($cs)->post(
            route('admin.forms.assets.store', $form),
            ['file' => UploadedFile::fake()->image('logo.png', 10, 10)],
            ['Accept' => 'application/json'],
        )->assertForbidden()->assertJsonStructure(['message']);

        $this->assertSame(0, FormAsset::query()->count());
    }

    public function test_uploads_for_different_forms_are_isolated_in_payload(): void
    {
        $admin = User::factory()->admin()->create();
        $formA = $this->createFormViaService($admin, 'Form A');
        $formB = $this->createFormViaService($admin, 'Form B');

        app(FormAssetService::class)->store($formA, $admin, UploadedFile::fake()->image('a.png', 10, 10));
        $assetB = app(FormAssetService::class)->store($formB, $admin, UploadedFile::fake()->image('b.png', 10, 10));

        $this->actingAs($admin)
            ->get(route('admin.forms.builder', $formA))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('assets', 1)->where('assets.0.name', 'a.png'));

        $this->actingAs($admin)
            ->get(route('admin.forms.builder', $formB))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assets', 1)
                ->where('assets.0.id', $assetB->id)
                ->where('assets.0.name', 'b.png')
            );
    }
}
