<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\N8nWebhookUrl;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFormN8nRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::N8N_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $url = N8nWebhookUrl::normalize($this->input('webhook_url'));

        $this->merge([
            'webhook_url' => $url,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'webhook_url' => ['nullable', 'string', 'max:'.N8nWebhookUrl::MAX_LENGTH],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $enabled = $this->boolean('enabled');
                $url = $this->input('webhook_url');

                if ($url === null) {
                    if ($enabled) {
                        $validator->errors()->add(
                            'webhook_url',
                            'URL webhook n8n wajib diisi saat integrasi diaktifkan.',
                        );
                    }

                    return;
                }

                if (! is_string($url) || ! N8nWebhookUrl::isValid($url)) {
                    $validator->errors()->add(
                        'webhook_url',
                        'URL webhook harus berupa URL HTTPS publik yang valid (tanpa http://, localhost, atau IP privat).',
                    );
                }
            },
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
            'webhook_url.string' => 'URL webhook tidak valid.',
            'webhook_url.max' => 'URL webhook maksimal 2048 karakter.',
        ];
    }
}
