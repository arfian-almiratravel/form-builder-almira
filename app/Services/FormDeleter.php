<?php

namespace App\Services;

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
use Throwable;

final class FormDeleter
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * Hapus permanen form dalam status apa pun (draft/published/archived),
     * termasuk seluruh versi, draft pengguna, aset, file, submission beserta
     * revisinya, integrasi, dan file import yang bergantung padanya.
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

            $versionIds = FormVersion::query()
                ->where('form_id', $locked->id)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $submissionIds = Submission::withTrashed()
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

            $fileQuery = File::query()->where(function ($query) use ($versionIds, $submissionIds): void {
                if ($versionIds !== []) {
                    $query->whereIn('form_version_id', $versionIds);
                }

                if ($submissionIds !== []) {
                    $method = $versionIds !== [] ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('submission_id', $submissionIds);
                }
            });

            if ($versionIds !== [] || $submissionIds !== []) {
                foreach ($fileQuery->get(['disk', 'path']) as $file) {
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

            // Hard delete seluruh submission (termasuk yang sudah di sampah);
            // FK cascade menghapus revisi, log Telegram, dan log sinkronisasi.
            if ($submissionIds !== []) {
                Submission::withTrashed()->where('form_id', $locked->id)->forceDelete();
            }

            // Import beserta baris error-nya dihapus sebelum form dihapus.
            SubmissionImport::query()->where('form_id', $locked->id)->delete();

            // Hapus form; cascade menghapus versi, draft, aset, file, dan
            // integrasi/form yang bergantung padanya.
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
