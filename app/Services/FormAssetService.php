<?php

namespace App\Services;

use App\Models\Form;
use App\Models\FormAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class FormAssetService
{
    public const DISK = 'form_assets';

    public const MAX_BYTES = 4_194_304;

    /**
     * @var array<string, string>
     */
    public const ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function store(Form $form, User $uploader, UploadedFile $file): FormAsset
    {
        $mimeType = $file->getMimeType();
        $size = $file->getSize();

        if (! is_string($mimeType) || ! isset(self::ALLOWED_MIME_EXTENSIONS[$mimeType])) {
            throw ValidationException::withMessages([
                'file' => ['Tipe file harus JPG, PNG, atau WebP.'],
            ]);
        }

        if ($size === false || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran file maksimal 4 MB.'],
            ]);
        }

        $extension = self::ALLOWED_MIME_EXTENSIONS[$mimeType];
        $directory = 'forms/'.$form->id;
        $filename = Str::uuid()->toString().'.'.$extension;

        $path = Storage::disk(self::DISK)->putFileAs($directory, $file, $filename);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Gagal menyimpan aset form.');
        }

        return FormAsset::query()->create([
            'form_id' => $form->id,
            'uploaded_by' => $uploader->id,
            'original_name' => $this->sanitizeOriginalName($file->getClientOriginalName()),
            'disk' => self::DISK,
            'path' => $path,
            'mime_type' => $mimeType,
            'size_bytes' => $size,
        ]);
    }

    /**
     * Salin file aset ke form lain (dipakai saat membuat form dari template).
     */
    public function copyToForm(FormAsset $source, Form $targetForm, User $uploader): ?FormAsset
    {
        $disk = Storage::disk($source->disk);

        if (! $disk->exists($source->path)) {
            return null;
        }

        $extension = pathinfo($source->path, PATHINFO_EXTENSION);
        $extension = $extension !== ''
            ? $extension
            : (self::ALLOWED_MIME_EXTENSIONS[$source->mime_type] ?? 'img');

        $newPath = 'forms/'.$targetForm->id.'/'.Str::uuid()->toString().'.'.$extension;

        if (! $disk->copy($source->path, $newPath)) {
            return null;
        }

        return FormAsset::query()->create([
            'form_id' => $targetForm->id,
            'uploaded_by' => $uploader->id,
            'original_name' => $source->original_name,
            'disk' => $source->disk,
            'path' => $newPath,
            'mime_type' => $source->mime_type,
            'size_bytes' => $source->size_bytes,
        ]);
    }

    /**
     * @return array{id: int, url: string, name: string, mime_type: string, size_bytes: int}
     */
    public function payload(FormAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'url' => $asset->url(),
            'name' => $asset->original_name,
            'mime_type' => $asset->mime_type,
            'size_bytes' => $asset->size_bytes,
        ];
    }

    private function sanitizeOriginalName(string $name): string
    {
        $normalized = str_replace('\\', '/', $name);
        $base = basename($normalized);
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $base);

        if (! is_string($clean) || trim($clean) === '') {
            $clean = 'image';
        }

        return mb_substr(trim($clean), 0, 255);
    }
}
