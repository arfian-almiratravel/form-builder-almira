<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class SaveSubmissionImportMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::SUBMISSIONS_IMPORT);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:191'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mapping.required' => 'Mapping kolom wajib diisi.',
            'mapping.array' => 'Mapping kolom tidak valid.',
            'mapping.*.string' => 'Mapping kolom tidak valid.',
            'mapping.*.max' => 'Mapping kolom tidak valid.',
        ];
    }
}
