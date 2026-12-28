<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class DeleteTelegramBotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::TELEGRAM_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $confirmation = $this->input('confirmation_name');

        if (is_string($confirmation)) {
            $this->merge([
                'confirmation_name' => trim($confirmation),
            ]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'confirmation_name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmation_name.required' => 'Ketik username bot untuk konfirmasi penghapusan.',
            'confirmation_name.string' => 'Username bot tidak valid.',
            'confirmation_name.max' => 'Username bot maksimal 255 karakter.',
        ];
    }
}
