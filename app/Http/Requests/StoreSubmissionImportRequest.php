<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PermissionCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSubmissionImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::SUBMISSIONS_IMPORT);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'form_id' => ['required', 'integer', 'exists:forms,id'],
            'file' => [
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('File import tidak valid.');

                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());

                    if (! in_array($extension, ['csv', 'txt', 'xlsx'], true)) {
                        $fail('Format file harus CSV atau XLSX.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'form_id.required' => 'Form tujuan wajib dipilih.',
            'form_id.integer' => 'Form tujuan tidak valid.',
            'form_id.exists' => 'Form tujuan tidak ditemukan.',
            'file.required' => 'File import wajib dipilih.',
            'file.file' => 'File import tidak valid.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
            'file.uploaded' => 'File gagal diunggah. Pastikan ukuran file di bawah batas server.',
        ];
    }
}
