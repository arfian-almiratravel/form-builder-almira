<?php

namespace Tests\Feature\T03;

use App\Models\File;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\FormPublisher;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

abstract class T03TestCase extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('files');
        Storage::fake('form_assets');
        Mail::fake();
    }

    /**
     * Create a form with the given full schema and publish version 1.
     *
     * @param  array<string, mixed>  $schema
     */
    protected function publishForm(User $admin, array $schema, string $name = 'Form Uji'): Form
    {
        $form = $this->createFormViaService($admin, $name);
        $draft = $this->workingDraft($form);
        $draft->schema = $schema;
        $draft->save();

        app(FormPublisher::class)->publish($form, $draft->id, $admin);

        return Form::query()->findOrFail($form->id);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    protected function publishFields(User $admin, array $fields, string $name = 'Form Uji'): Form
    {
        return $this->publishForm(
            $admin,
            $this->schemaWithFields($fields, $this->baseSettings($name)),
            $name,
        );
    }

    /**
     * Publish a new version of an existing form with the given fields.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    protected function publishNewVersion(User $admin, Form $form, array $fields): Form
    {
        $draft = $this->workingDraft($form);
        $schema = $this->schemaWithFields($fields, $this->baseSettings($form->name));
        $draft->schema = $schema;
        $draft->save();

        app(FormPublisher::class)->publish($form, $draft->id, $admin);

        return Form::query()->findOrFail($form->id);
    }

    protected function seedRegionFixtures(): void
    {
        (new RegionSeeder)->usingDataPath(base_path('tests/Fixtures/regions'))->run();
    }

    /**
     * Create a stored private file record directly for validation/access tests.
     */
    protected function createStoredFile(
        FormVersion $version,
        string $fieldId,
        User $uploader,
        string $originalName = 'berkas.jpg',
        string $mimeType = 'image/jpeg',
        int $sizeBytes = 128,
        ?int $submissionId = null,
    ): File {
        $extension = match ($mimeType) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => 'jpg',
        };
        $path = 'files/'.$version->form_id.'/'.$version->id.'/'.Str::uuid()->toString().'.'.$extension;
        Storage::disk('files')->put($path, 'dummy-file-content');

        return File::query()->create([
            'form_version_id' => $version->id,
            'field_id' => $fieldId,
            'uploaded_by' => $uploader->id,
            'submission_id' => $submissionId,
            'original_name' => $originalName,
            'disk' => 'files',
            'path' => $path,
            'mime_type' => $mimeType,
            'size_bytes' => $sizeBytes,
            'checksum_sha256' => hash('sha256', 'dummy-file-content'),
        ]);
    }

    protected function publishedVersion(Form $form): FormVersion
    {
        /** @var FormVersion $version */
        $version = FormVersion::query()->findOrFail($form->current_version_id);

        return $version;
    }

    /**
     * Compare answer maps ignoring key order (MySQL JSON reorders object keys).
     *
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     */
    protected function assertAnswerMapSame(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    protected function makeUploadedJpeg(string $name = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 12, 12);
    }

    protected function makeUploadedPng(string $name = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 12, 12);
    }

    protected function makeUploadedPdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');

        if ($path === false) {
            $this->fail('Tidak dapat membuat file PDF sementara.');
        }

        file_put_contents($path, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /**
     * Create a text file with arbitrary content for spoofed-MIME tests.
     */
    protected function makeSpoofedUpload(string $name, string $content = '<?php echo "not an image";'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'spoof');

        if ($path === false) {
            $this->fail('Tidak dapat membuat file sementara.');
        }

        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }
}
