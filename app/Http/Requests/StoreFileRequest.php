<?php

namespace App\Http\Requests;

use App\Services\FileStorageService;
use Illuminate\Foundation\Http\FormRequest;

class StoreFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.(FileStorageService::MAX_BYTES / 1024),
            ],
            'field_id' => ['required', 'string', 'max:64'],
            'form_version_id' => ['required', 'integer'],
            'submission_id' => ['nullable', 'integer'],
            'guest_token' => ['nullable', 'uuid'],
            'embed' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'File wajib dipilih.',
            'file.file' => 'File tidak valid.',
            'file.max' => 'Ukuran file maksimal 4 MB.',
            'field_id.required' => 'Field wajib diisi.',
            'field_id.string' => 'Field tidak valid.',
            'form_version_id.required' => 'Versi form wajib diisi.',
            'form_version_id.integer' => 'Versi form tidak valid.',
            'submission_id.integer' => 'Submission tidak valid.',
            'guest_token.uuid' => 'Token pengisi tidak valid.',
            'embed.boolean' => 'Mode embed tidak valid.',
        ];
    }
}
