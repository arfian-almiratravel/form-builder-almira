<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\MetaPixelService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFormMetaPixelRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::META_PIXEL_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $pixelId = $this->input('pixel_id');

        if (is_string($pixelId)) {
            $trimmed = trim($pixelId);
            $this->merge([
                'pixel_id' => $trimmed === '' ? null : $trimmed,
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
            'pixel_id' => [
                $enabled ? 'required' : 'nullable',
                'string',
                'max:20',
                'regex:'.MetaPixelService::PIXEL_ID_PATTERN,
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
            'pixel_id.required' => 'Pixel ID wajib diisi saat integrasi diaktifkan.',
            'pixel_id.string' => 'Pixel ID tidak valid.',
            'pixel_id.max' => 'Pixel ID maksimal 20 karakter.',
            'pixel_id.regex' => 'Pixel ID hanya boleh berisi angka (10-20 digit).',
        ];
    }
}
