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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

class FileController extends Controller
{
    public function __construct(private readonly FormSchemaReader $reader) {}

    public function store(StoreFileRequest $request, FileStorageService $storage): JsonResponse
    {
        return $this->storeInternal($request, $storage, false);
    }

    public function storeEmbed(StoreFileRequest $request, FileStorageService $storage): JsonResponse
    {
        return $this->storeInternal($request, $storage, true);
    }

    private function storeInternal(StoreFileRequest $request, FileStorageService $storage, bool $forceGuest): JsonResponse
    {
        $embed = $forceGuest || $request->boolean('embed');
        $rawUser = $request->user();
        $user = $embed ? null : ($rawUser instanceof User ? $rawUser : null);
        $isGuest = $user === null;
        $validated = $request->validated();
        $guestToken = null;

        if ($isGuest) {
            $rawGuestSubmissionId = $validated['submission_id'] ?? null;

            if ($rawGuestSubmissionId !== null && $rawGuestSubmissionId !== '') {
                throw ValidationException::withMessages([
                    'submission_id' => ['Pengisi publik tidak dapat mengunggah untuk submission yang sudah ada.'],
                ]);
            }

            $guestTokenValue = $validated['guest_token'] ?? null;

            if (! is_string($guestTokenValue) || ! Str::isUuid($guestTokenValue)) {
                throw ValidationException::withMessages([
                    'guest_token' => ['Token pengisi tidak valid.'],
                ]);
            }

            $guestToken = strtolower($guestTokenValue);
        }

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

        $file = $storage->store($uploadedFile, $version, $field, $user, $submission?->id, $guestToken);

        return response()->json([
            'data' => [
                'file' => $storage->meta($file, $isGuest),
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

    public function guestShow(File $file): Response
    {
        if ($file->uploaded_by !== null) {
            abort(404);
        }

        return $this->serve($file, false);
    }

    public function guestDownload(File $file): Response
    {
        if ($file->uploaded_by !== null) {
            abort(404);
        }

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
