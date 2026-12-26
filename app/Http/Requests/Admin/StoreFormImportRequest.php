<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\SubmissionImport\FormImportService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFormImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::FORMS_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }

        $fields = $this->input('fields');

        if (! is_array($fields)) {
            return;
        }

        $normalized = [];

        foreach ($fields as $field) {
            if (! is_array($field)) {
                $normalized[] = $field;

                continue;
            }

            if (is_string($field['source_key'] ?? null)) {
                $field['source_key'] = trim($field['source_key']);
            }

            if (is_string($field['label'] ?? null)) {
                $field['label'] = trim($field['label']);
            }

            if (is_string($field['type'] ?? null)) {
                $field['type'] = trim($field['type']);
            }

            $normalized[] = $field;
        }

        $this->merge(['fields' => $normalized]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('form_categories', 'id')->where('is_active', true),
            ],
            'action' => ['required', 'string', Rule::in(['draft', 'publish_import'])],
            'fields' => ['required', 'array', 'min:1', 'max:200'],
            'fields.*' => ['array'],
            'fields.*.source_key' => ['required', 'string', 'max:1000'],
            'fields.*.include' => ['nullable', 'boolean'],
            'fields.*.label' => ['required', 'string', 'max:200'],
            'fields.*.type' => ['required', 'string', Rule::in(FormImportService::ALLOWED_FIELD_TYPES)],
            'fields.*.required' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama form wajib diisi.',
            'name.string' => 'Nama form tidak valid.',
            'name.max' => 'Nama form maksimal 255 karakter.',
            'category_id.integer' => 'Kategori tidak valid.',
            'category_id.exists' => 'Kategori tidak tersedia.',
            'action.required' => 'Aksi simpan wajib dipilih.',
            'action.in' => 'Aksi simpan tidak valid.',
            'fields.required' => 'Pilih minimal satu field untuk dibuat.',
            'fields.array' => 'Daftar field tidak valid.',
            'fields.min' => 'Pilih minimal satu field untuk dibuat.',
            'fields.max' => 'Jumlah field maksimal 200.',
            'fields.*.array' => 'Data field tidak valid.',
            'fields.*.source_key.required' => 'Kolom sumber field tidak valid.',
            'fields.*.source_key.string' => 'Kolom sumber field tidak valid.',
            'fields.*.source_key.max' => 'Kolom sumber field terlalu panjang.',
            'fields.*.include.boolean' => 'Pilihan sertakan field tidak valid.',
            'fields.*.label.required' => 'Label field wajib diisi.',
            'fields.*.label.string' => 'Label field tidak valid.',
            'fields.*.label.max' => 'Label field maksimal 200 karakter.',
            'fields.*.type.required' => 'Tipe field wajib dipilih.',
            'fields.*.type.in' => 'Tipe field tidak didukung pada wizard import.',
            'fields.*.required.boolean' => 'Pilihan wajib field tidak valid.',
        ];
    }
}
