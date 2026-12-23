<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\GoogleSheetSyncService;
use App\Support\PermissionCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class FormSheetConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::GOOGLE_SHEETS_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }

        $spreadsheetId = $this->input('spreadsheet_id');

        if (is_string($spreadsheetId)) {
            $normalized = GoogleSheetSyncService::normalizeSpreadsheetId($spreadsheetId);
            $this->merge(['spreadsheet_id' => $normalized ?? trim($spreadsheetId)]);
        }

        $sheetName = $this->input('sheet_name');

        if (is_string($sheetName)) {
            $this->merge(['sheet_name' => trim($sheetName)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function connectionRules(): array
    {
        return [
            'spreadsheet_id' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9_-]{20,}$/'],
            'sheet_name' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && preg_match('/[\[\]:*?\/\\\\]/', $value) === 1) {
                        $fail('Nama tab tidak boleh mengandung karakter [ ] : * ? / \\');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function connectionWithNameRules(): array
    {
        return array_merge($this->connectionRules(), [
            'name' => ['required', 'string', 'max:100'],
            'auth_type' => [
                'sometimes',
                'string',
                Rule::in(['service_account', 'oauth']),
            ],
            'google_account_id' => [
                'nullable',
                'integer',
                'required_if:auth_type,oauth',
                Rule::exists('google_accounts', 'id'),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama koneksi wajib diisi.',
            'name.max' => 'Nama koneksi maksimal 100 karakter.',
            'auth_type.in' => 'Jenis autentikasi tidak valid.',
            'google_account_id.required_if' => 'Pilih akun Google untuk koneksi OAuth.',
            'google_account_id.exists' => 'Akun Google tidak ditemukan.',
            'spreadsheet_id.required' => 'Link atau ID spreadsheet wajib diisi.',
            'spreadsheet_id.regex' => 'Link atau ID spreadsheet tidak valid.',
            'spreadsheet_id.max' => 'Link atau ID spreadsheet terlalu panjang.',
            'sheet_name.required' => 'Nama tab wajib diisi.',
            'sheet_name.max' => 'Nama tab maksimal 100 karakter.',
            'is_active.boolean' => 'Status aktif tidak valid.',
            'export_existing.boolean' => 'Opsi sinkronisasi submission lama tidak valid.',
        ];
    }
}
