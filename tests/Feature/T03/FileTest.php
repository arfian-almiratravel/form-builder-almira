<?php

namespace Tests\Feature\T03;

use App\Models\File;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Services\FormArchiver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

class FileTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function fileFields(): array
    {
        return [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => false,
            ]),
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => true,
                'maxFiles' => 2,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_png_only',
                'type' => 'file_upload',
                'key' => 'png_saja',
                'label' => 'PNG Saja',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => false,
                'maxFiles' => 1,
                'accept' => ['image/png'],
                'visibleWhen' => null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upload(User $user, array $payload): TestResponse
    {
        return $this->actingAs($user)->post('/files', $payload, ['Accept' => 'application/json']);
    }

    public function test_cs_can_upload_private_draft_file_and_receive_file_meta(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Upload');
        $version = $this->publishedVersion($form);

        $response = $this->upload($cs, [
            'file' => $this->makeUploadedJpeg('KTP Saya.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ]);

        $file = File::query()->firstOrFail();

        $response->assertStatus(201)
            ->assertJsonPath('data.file.id', $file->id)
            ->assertJsonPath('data.file.original_name', 'KTP Saya.jpg')
            ->assertJsonPath('data.file.mime_type', 'image/jpeg')
            ->assertJsonPath('data.file.size_bytes', $file->size_bytes)
            ->assertJsonPath('data.file.preview_url', '/files/'.$file->id)
            ->assertJsonPath('data.file.download_url', '/files/'.$file->id.'/download');

        $this->assertSame($version->id, $file->form_version_id);
        $this->assertSame('fld_berkas', $file->field_id);
        $this->assertSame($cs->id, $file->uploaded_by);
        $this->assertNull($file->submission_id);
        $this->assertSame('files', $file->disk);
        $this->assertSame('image/jpeg', $file->mime_type);
        $this->assertGreaterThan(0, $file->size_bytes);
        $this->assertLessThanOrEqual(4_194_304, $file->size_bytes);
        $this->assertStringStartsWith('files/'.$form->id.'/'.$version->id.'/', $file->path);
        $this->assertStringNotContainsString('KTP', $file->path);
        $this->assertNotNull($file->checksum_sha256);
        $this->assertSame(64, strlen($file->checksum_sha256));

        Storage::disk('files')->assertExists($file->path);
        $storedContent = Storage::disk('files')->get($file->path);
        $this->assertIsString($storedContent);
        $this->assertSame(hash('sha256', $storedContent), $file->checksum_sha256);
        $this->assertStringNotContainsString($file->path, $response->getContent() ?: '');
        $this->assertStringNotContainsString('storage/', $response->getContent() ?: '');

        // Original name is sanitized to its base name.
        $temp = $this->makeUploadedJpeg('foto-asli.jpg');
        $path = $temp->getPathname();
        $pathTraversal = new UploadedFile($path, '..\\..\\evil.jpg', 'image/jpeg', null, true);

        $this->upload($cs, [
            'file' => $pathTraversal,
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ])->assertStatus(201)
            ->assertJsonPath('data.file.original_name', 'evil.jpg');
    }

    public function test_file_upload_accepts_exact_size_boundary_and_pdf(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Batas');
        $version = $this->publishedVersion($form);

        $boundary = $this->makeUploadedJpeg('pas.jpg')->size(4096);

        $this->upload($cs, [
            'file' => $boundary,
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ])->assertStatus(201)->assertJsonPath('data.file.size_bytes', 4_194_304);

        $this->upload($cs, [
            'file' => $this->makeUploadedPdf('dokumen.pdf'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ])->assertStatus(201)->assertJsonPath('data.file.mime_type', 'application/pdf');

        $this->upload($cs, [
            'file' => $this->makeUploadedPng('gambar.png'),
            'field_id' => 'fld_png_only',
            'form_version_id' => $version->id,
        ])->assertStatus(201)->assertJsonPath('data.file.mime_type', 'image/png');
    }

    public function test_file_upload_rejects_oversize_spoofed_mime_and_disallowed_accept(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Tolak');
        $version = $this->publishedVersion($form);

        $this->upload($cs, [
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ])->assertStatus(422)->assertJsonValidationErrors('file');

        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg('besar.jpg')->size(4097),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ])->assertStatus(422)->assertJsonValidationErrors('file');

        $spoof = $this->makeSpoofedUpload('palsu.jpg');
        $spoofPath = $spoof->getPathname();

        try {
            $this->upload($cs, [
                'file' => $spoof,
                'field_id' => 'fld_berkas',
                'form_version_id' => $version->id,
            ])->assertStatus(422)->assertJsonValidationErrors('file');
        } finally {
            @unlink($spoofPath);
        }

        // JPEG is not allowed on the PNG-only field.
        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg('foto.jpg'),
            'field_id' => 'fld_png_only',
            'form_version_id' => $version->id,
        ])->assertStatus(422)->assertJsonValidationErrors('file');

        // PDF is not allowed on the PNG-only field.
        $this->upload($cs, [
            'file' => $this->makeUploadedPdf('dokumen.pdf'),
            'field_id' => 'fld_png_only',
            'form_version_id' => $version->id,
        ])->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(0, File::query()->count());
        $this->assertSame([], Storage::disk('files')->allFiles());
    }

    public function test_file_upload_validates_field_form_version_and_submission_params(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Parameter');
        $version = $this->publishedVersion($form);

        $this->upload($cs, [])->assertStatus(422)
            ->assertJsonValidationErrors(['file', 'field_id', 'form_version_id']);

        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_asing',
            'form_version_id' => $version->id,
        ])->assertStatus(422)->assertJsonValidationErrors('field_id');

        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_nama_lengkap',
            'form_version_id' => $version->id,
        ])->assertStatus(422)->assertJsonValidationErrors('field_id');

        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('form_version_id');

        // Draft version (form not yet published) cannot receive draft uploads.
        $draftForm = $this->createFormViaService($admin, 'Form Draft Upload');
        $draftVersion = $this->workingDraft($draftForm);
        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $draftVersion->id,
        ])->assertStatus(422)->assertJsonValidationErrors('form_version_id');

        // Archived form's published version cannot receive new draft uploads.
        $archivedForm = $this->publishFields($admin, $this->fileFields(), 'Form Arsip Upload');
        $archivedVersion = $this->publishedVersion($archivedForm);
        app(FormArchiver::class)->archive($archivedForm, $admin);
        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $archivedVersion->id,
        ])->assertStatus(422)->assertJsonValidationErrors('form_version_id');

        // Submission parameter validation.
        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'submission_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('submission_id');

        $otherForm = $this->publishFields($admin, $this->fileFields(), 'Form Lain Parameter');
        $otherVersion = $this->publishedVersion($otherForm);
        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $otherVersion->id,
            'submission_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('submission_id');

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $version->id,
            'created_by' => $cs->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '44444444-4444-4444-8444-444444444444',
        ]);

        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $otherVersion->id,
            'submission_id' => $submission->id,
        ])->assertStatus(422)->assertJsonValidationErrors('form_version_id');

        // Matching active submission and version succeeds and binds immediately.
        $bound = $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'submission_id' => $submission->id,
        ])->assertStatus(201);

        $file = File::query()->findOrFail($bound->json('data.file.id'));
        $this->assertSame($submission->id, $file->submission_id);
        $this->assertSame($version->id, $file->form_version_id);

        // Soft-deleted submission is not active for uploads.
        $submission->delete();

        $this->upload($cs, [
            'file' => $this->makeUploadedJpeg(),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'submission_id' => $submission->id,
        ])->assertStatus(422)->assertJsonValidationErrors('submission_id');
    }

    public function test_guest_file_upload_requires_guest_token_and_returns_signed_urls(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Upload Publik');
        $version = $this->publishedVersion($form);
        $payload = [
            'file' => $this->makeUploadedJpeg('ktp-publik.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ];

        $this->post('/files', $payload, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guest_token');

        $this->post('/files', [...$payload, 'guest_token' => 'bukan-uuid'], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guest_token');

        $token = '11111111-1111-4111-8111-111111111111';
        $response = $this->post('/files', [...$payload, 'guest_token' => $token], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.file.original_name', 'ktp-publik.jpg');

        $file = File::query()->firstOrFail();
        $this->assertNull($file->uploaded_by);
        $this->assertSame($token, $file->guest_token);

        $previewUrl = (string) $response->json('data.file.preview_url');
        $downloadUrl = (string) $response->json('data.file.download_url');
        $this->assertStringContainsString('/guest-files/'.$file->id.'?', $previewUrl);
        $this->assertStringContainsString('signature=', $previewUrl);
        $this->assertStringContainsString('/guest-files/'.$file->id.'/download?', $downloadUrl);

        $previewPath = parse_url($previewUrl, PHP_URL_PATH).'?'.parse_url($previewUrl, PHP_URL_QUERY);
        $downloadPath = parse_url($downloadUrl, PHP_URL_PATH).'?'.parse_url($downloadUrl, PHP_URL_QUERY);

        $this->get($previewPath)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($downloadPath)->assertOk();
        $this->get('/guest-files/'.$file->id)->assertForbidden();
        $this->get('/files/'.$file->id)->assertRedirect(route('login'));
    }

    public function test_draft_file_access_is_restricted_to_uploader_and_served_with_private_headers(): void
    {
        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create();
        $csB = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Akses File');
        $version = $this->publishedVersion($form);

        $upload = $this->makeUploadedJpeg('ktp.jpg');
        $expectedContent = $upload->getContent();

        $fileId = $this->upload($csA, [
            'file' => $upload,
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ])->assertStatus(201)->json('data.file.id');

        $file = File::query()->findOrFail($fileId);

        $show = $this->actingAs($csA)->get('/files/'.$file->id);
        $show->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertContent($expectedContent);

        $cacheControl = (string) $show->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('inline', (string) $show->headers->get('Content-Disposition'));

        $download = $this->actingAs($csA)->get('/files/'.$file->id.'/download');
        $download->assertOk()->assertContent($expectedContent);
        $disposition = (string) $download->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('ktp.jpg', $disposition);

        $this->actingAs($csB)->get('/files/'.$file->id)->assertForbidden();
        $this->actingAs($csB)->get('/files/'.$file->id.'/download')->assertForbidden();
        $this->actingAs($admin)->get('/files/'.$file->id)->assertForbidden();

        auth()->logout();
        $this->get('/files/'.$file->id)->assertRedirect(route('login'));
        $this->getJson('/files/'.$file->id)->assertUnauthorized();
    }

    public function test_submission_file_is_accessible_to_all_logged_in_users_except_when_submission_is_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $uploader = User::factory()->create();
        $other = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form Akses Submission');
        $version = $this->publishedVersion($form);

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $version->id,
            'created_by' => $uploader->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '55555555-5555-4555-8555-555555555555',
        ]);

        $file = $this->createStoredFile($version, 'fld_berkas', $uploader, 'bukti.jpg', 'image/jpeg', 300, $submission->id);

        $this->actingAs($other)->get('/files/'.$file->id)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($other)->get('/files/'.$file->id.'/download')->assertOk();
        $this->actingAs($admin)->get('/files/'.$file->id)->assertOk();

        $submission->delete();

        $this->actingAs($other)->get('/files/'.$file->id)->assertForbidden();
        $this->actingAs($other)->get('/files/'.$file->id.'/download')->assertForbidden();

        $adminResponse = $this->actingAs($admin)->get('/files/'.$file->id);
        $adminResponse->assertOk();

        $submission->restore();

        $this->actingAs($other)->get('/files/'.$file->id)->assertOk();
    }

    public function test_missing_file_record_or_physical_file_returns_404(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fileFields(), 'Form File Hilang');
        $version = $this->publishedVersion($form);
        $file = $this->createStoredFile($version, 'fld_berkas', $cs);

        $this->actingAs($cs)->get('/files/999999')->assertNotFound();
        $this->actingAs($cs)->get('/files/999999/download')->assertNotFound();

        Storage::disk('files')->delete($file->path);

        $this->actingAs($cs)->get('/files/'.$file->id)->assertNotFound();
        $this->actingAs($cs)->get('/files/'.$file->id.'/download')->assertNotFound();
    }
}
