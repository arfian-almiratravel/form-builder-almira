<?php

namespace App\Http\Requests\Admin;

use App\Models\FormTemplate;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFormTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::FORMS_TEMPLATES_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }

        $description = $this->input('description');

        if (is_string($description)) {
            $description = trim($description);
            $this->merge(['description' => $description === '' ? null : $description]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $template = $this->route('template');
        $ignoreId = $template instanceof FormTemplate ? $template->id : null;

        return [
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('form_templates', 'name')->ignore($ignoreId),
            ],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama template wajib diisi.',
            'name.max' => 'Nama template maksimal 150 karakter.',
            'name.unique' => 'Nama template sudah digunakan.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
        ];
    }
}
