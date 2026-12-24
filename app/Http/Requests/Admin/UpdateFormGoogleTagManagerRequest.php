<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\GoogleTagManagerService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFormGoogleTagManagerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $containerId = $this->input('container_id');

        if (is_string($containerId)) {
            $trimmed = strtoupper(trim($containerId));
            $this->merge([
                'container_id' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $enabled = $this->boolean('enabled');

        return [
            'enabled' => ['required', 'boolean'],
            'container_id' => [
                $enabled ? 'required' : 'nullable',
                'string',
                'max:20',
                'regex:'.GoogleTagManagerService::CONTAINER_PATTERN,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'enabled.required' => 'Status integrasi wajib dipilih.',
            'enabled.boolean' => 'Status integrasi tidak valid.',
            'container_id.required' => 'Container ID wajib diisi saat integrasi diaktifkan.',
            'container_id.string' => 'Container ID tidak valid.',
            'container_id.max' => 'Container ID maksimal 20 karakter.',
            'container_id.regex' => 'Format Container ID harus GTM-XXXXXXX (huruf kapital dan angka).',
        ];
    }
}
