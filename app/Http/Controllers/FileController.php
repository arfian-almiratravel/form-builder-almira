<?php

namespace App\Http\Controllers;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Http\Requests\StoreFileRequest;
use App\Models\File;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\User;
use App\Services\FileStorageService;
use App\Services\FormSchemaReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

class FileController extends Controller
{
    public function __construct(private readonly FormSchemaReader $reader) {}

    public function store(StoreFileRequest $request, FileStorageService $storage): JsonResponse
    {
        $user = $this->actor($request);
        $validated = $request->validated();

        $versionId = $this->toInt($validated['form_version_id'] ?? null);
        $version = $versionId !== null ? FormVersion::query()->find($versionId) : null;

        if ($version === null) {
            throw ValidationException::withMessages([
                'form_version_id' => ['Versi form tidak ditemukan.'],
            ]);
        }

        $submission = null;
        $rawSubmissionId = $validated['submission_id'] ?? null;

        if ($rawSubmissionId !== null && $rawSubmissionId !== '') {
            $submissionId = $this->toInt($rawSubmissionId);

            if ($submissionId === null) {
                throw ValidationException::withMessages([
                    'submission_id' => ['Submission tidak valid.'],
                ]);
            }

            $submission = Submission::query()->find($submissionId);

            if ($submission === null) {
                throw ValidationException::withMessages([
                    'submission_id' => ['Submission aktif tidak ditemukan.'],
                ]);
            }

            if (
                $submission->form_version_id !== $version->id
                || $submission->form_id !== $version->form_id
                || $version->status === FormVersionStatus::Draft
            ) {
                throw ValidationException::withMessages([
                    'form_version_id' => ['Versi form tidak sesuai dengan submission.'],
                ]);
            }
        } else {
            $form = $version->form;

            if (
                $version->status !== FormVersionStatus::Published
                || $form->status !== FormStatus::Published
                || $form->current_version_id !== $version->id
            ) {
                throw ValidationException::withMessages([
                    'form_version_id' => ['Versi form tidak tersedia untuk draft.'],
                ]);
            }
        }

        $fieldId = (string) ($validated['field_id'] ?? '');
        $fields = $this->reader->answerableFields($version->schema);
        $field = $fields[$fieldId] ?? null;

        if ($field === null || $this->reader->typeOf($field) !== FieldType::FileUpload) {
            throw ValidationException::withMessages([
                'field_id' => ['Field bukan field unggah file pada versi form ini.'],
            ]);
        }

        $uploadedFile = $request->file('file');

        if (! $uploadedFile instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['File wajib dipilih.'],
            ]);
        }

        $file = $storage->store($uploadedFile, $version, $field, $user, $submission?->id);

        return response()->json([
            'data' => [
                'file' => $storage->meta($file),
            ],
        ], 201);
    }

    public function show(Request $request, File $file): Response
    {
        Gate::authorize('view', $file);

        return $this->serve($file, false);
    }

    public function download(Request $request, File $file): Response
    {
        Gate::authorize('download', $file);

        return $this->serve($file, true);
    }

    private function serve(File $file, bool $attachment): Response
    {
        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        $content = $disk->get($file->path);

        if (! is_string($content)) {
            abort(404);
        }

        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file->original_name) ?? 'file';
        $fallback = trim($fallback, '_');

        if ($fallback === '') {
            $fallback = 'file';
        }

        $disposition = HeaderUtils::makeDisposition(
            $attachment ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
            $file->original_name,
            $fallback,
        );

        return response($content, 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    private function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[1-9][0-9]*$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
