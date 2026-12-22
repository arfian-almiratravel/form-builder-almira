<?php

namespace App\Services;

use App\Models\File;
use App\Models\FormVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Private submission file storage (docs/02-data-model.md §2.9).
 */
final class FileStorageService
{
    public const DISK = 'files';

    public const MAX_BYTES = 4_194_304;

    /**
     * Supported upload MIME types mapped to a safe server-side extension.
     *
     * @var array<string, string>
     */
    public const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private readonly FormSchemaReader $reader) {}

    /**
     * Store an uploaded file privately and create its metadata row.
     *
     * @param  array<string, mixed>  $field
     */
    public function store(
        UploadedFile $file,
        FormVersion $version,
        array $field,
        ?User $uploader,
        ?int $submissionId = null,
        ?string $guestToken = null,
    ): File {
        $size = $file->getSize();

        if ($size === false || $size <= 0) {
            throw ValidationException::withMessages([
                'file' => ['File kosong atau tidak dapat dibaca.'],
            ]);
        }

        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran file maksimal 4 MB.'],
            ]);
        }

        $mimeType = $file->getMimeType();

        if (! is_string($mimeType) || ! isset(self::MIME_EXTENSIONS[$mimeType])) {
            throw ValidationException::withMessages([
                'file' => ['Tipe file tidak diizinkan.'],
            ]);
        }

        $accept = $this->reader->acceptFor($field);

        if (! in_array($mimeType, $accept, true)) {
            throw ValidationException::withMessages([
                'file' => ['Tipe file tidak diizinkan untuk field ini.'],
            ]);
        }

        $extension = self::MIME_EXTENSIONS[$mimeType];
        $directory = 'files/'.$version->form_id.'/'.$version->id;
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = Storage::disk(self::DISK)->putFileAs($directory, $file, $filename);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Gagal menyimpan file.');
        }

        $checksum = null;
        $realPath = $file->getRealPath();

        if (is_string($realPath) && is_file($realPath)) {
            $hash = hash_file('sha256', $realPath);

            if (is_string($hash)) {
                $checksum = $hash;
            }
        }

        return File::query()->create([
            'form_version_id' => $version->id,
            'field_id' => (string) ($field['id'] ?? ''),
            'uploaded_by' => $uploader?->id,
            'guest_token' => $uploader === null ? $guestToken : null,
            'submission_id' => $submissionId,
            'original_name' => $this->sanitizeOriginalName($file->getClientOriginalName()),
            'disk' => self::DISK,
            'path' => $path,
            'mime_type' => $mimeType,
            'size_bytes' => $size,
            'checksum_sha256' => $checksum,
        ]);
    }

    /**
     * @return array{
     *     id: int,
     *     original_name: string,
     *     mime_type: string,
     *     size_bytes: int,
     *     preview_url: string,
     *     download_url: string
     * }
     */
    public function meta(File $file, bool $signed = false): array
    {
        return [
            'id' => $file->id,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size_bytes' => $file->size_bytes,
            'preview_url' => $signed
                ? URL::temporarySignedRoute('files.guest.show', now()->addDay(), ['file' => $file->id])
                : $file->previewUrl(),
            'download_url' => $signed
                ? URL::temporarySignedRoute('files.guest.download', now()->addDay(), ['file' => $file->id])
                : $file->downloadUrl(),
        ];
    }

    private function sanitizeOriginalName(string $name): string
    {
        $normalized = str_replace('\\', '/', $name);
        $base = basename($normalized);
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $base);

        if (! is_string($clean) || trim($clean) === '') {
            $clean = 'file';
        }

        return mb_substr(trim($clean), 0, 255);
    }
}
