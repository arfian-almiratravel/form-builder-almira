<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTelegramBotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::TELEGRAM_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $token = $this->input('bot_token');

        if (is_string($token)) {
            $this->merge([
                'bot_token' => trim($token),
            ]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'bot_token' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bot_token.required' => 'Token bot Telegram wajib diisi.',
            'bot_token.string' => 'Token bot Telegram tidak valid.',
            'bot_token.max' => 'Token bot Telegram maksimal 255 karakter.',
        ];
    }
}
