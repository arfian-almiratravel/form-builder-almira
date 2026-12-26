<?php

namespace App\Services;

use App\Enums\FormStatus;
use App\Models\File;
use App\Models\Form;
use App\Models\FormAsset;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class FormDeleter
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * Hapus permanen form berstatus draft atau arsip yang belum pernah
     * memiliki submission, termasuk versi, draft pengguna, aset, file draft,
     * dan integrasi yang bergantung padanya.
     *
     * @throws ValidationException
     */
    public function deleteDraft(Form $form, User $actor, ?string $ipAddress = null): void
    {
        /** @var list<array{disk: string, path: string}> $storedFiles */
        $storedFiles = [];

        DB::transaction(function () use ($form, $actor, $ipAddress, &$storedFiles): void {
            /** @var Form|null $locked */
            $locked = Form::query()->whereKey($form->id)->lockForUpdate()->first();

            if ($locked === null) {
                abort(404);
            }

            if (! in_array($locked->status, [FormStatus::Draft, FormStatus::Archived], true)) {
                throw ValidationException::withMessages([
                    'form' => ['Form yang sudah dipublikasikan harus diarsipkan terlebih dahulu sebelum dapat dihapus permanen.'],
                ]);
            }

            if (Submission::withTrashed()->where('form_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'form' => ['Form yang sudah memiliki submission tidak dapat dihapus permanen.'],
                ]);
            }

            $versionIds = FormVersion::query()
                ->where('form_id', $locked->id)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            foreach (FormAsset::query()->where('form_id', $locked->id)->get(['disk', 'path']) as $asset) {
                $storedFiles[] = [
                    'disk' => (string) $asset->disk,
                    'path' => (string) $asset->path,
                ];
            }

            foreach (SubmissionImport::query()->where('form_id', $locked->id)->get(['disk', 'file_path']) as $import) {
                $storedFiles[] = [
                    'disk' => (string) $import->disk,
                    'path' => (string) $import->file_path,
                ];
            }

            if ($versionIds !== []) {
                foreach (File::query()->whereIn('form_version_id', $versionIds)->get(['disk', 'path']) as $file) {
                    $storedFiles[] = [
                        'disk' => (string) $file->disk,
                        'path' => (string) $file->path,
                    ];
                }
            }

            $this->activityLogger->log($actor, 'form_deleted', $locked, [
                'form_id' => $locked->id,
                'form_name' => $locked->name,
                'form_slug' => $locked->slug,
            ], $ipAddress);

            // Import yang belum/tidak menghasilkan submission ikut dibersihkan;
            // file fisiknya dihapus setelah commit bersama file form lainnya.
            SubmissionImport::query()->where('form_id', $locked->id)->delete();

            $locked->delete();
        });

        foreach ($storedFiles as $file) {
            try {
                Storage::disk($file['disk'])->delete($file['path']);
            } catch (Throwable $exception) {
                Log::warning('Failed to delete stored form file after form deletion.', [
                    'disk' => $file['disk'],
                    'exception' => $exception::class,
                ]);
            }
        }
    }
}
