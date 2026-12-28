<?php

namespace App\Http\Requests\Admin;

use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateFormTelegramRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::TELEGRAM_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $recipients = $this->input('recipients');

        if (! is_array($recipients)) {
            return;
        }

        $normalized = [];

        foreach ($recipients as $recipient) {
            if (! is_array($recipient)) {
                $normalized[] = $recipient;

                continue;
            }

            if (is_string($recipient['chat_id'] ?? null)) {
                $recipient['chat_id'] = trim($recipient['chat_id']);
            }

            if (is_string($recipient['title'] ?? null)) {
                $title = trim($recipient['title']);
                $recipient['title'] = $title === '' ? null : $title;
            }

            $normalized[] = $recipient;
        }

        $this->merge(['recipients' => $normalized]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'recipients' => ['nullable', 'array', 'max:20'],
            'recipients.*' => ['array'],
            'recipients.*.chat_id' => [
                'required',
                'string',
                'max:64',
                'regex:/^-?[0-9]{1,25}$/',
                'distinct',
            ],
            'recipients.*.title' => ['nullable', 'string', 'max:255'],
            'recipients.*.type' => ['nullable', 'string', Rule::in(['private', 'group', 'supergroup', 'channel'])],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('enabled')) {
                    return;
                }

                $recipients = $this->input('recipients');

                if (! is_array($recipients) || count($recipients) === 0) {
                    $validator->errors()->add('recipients', 'Pilih minimal satu chat tujuan saat integrasi diaktifkan.');
                }

                $setting = TelegramBotSetting::current();

                if (! $setting->hasToken()) {
                    $validator->errors()->add('enabled', 'Konfigurasi bot Telegram belum diisi. Simpan token bot terlebih dahulu.');
                } elseif (! $setting->isEnabled()) {
                    $validator->errors()->add('enabled', 'Bot Telegram sedang dinonaktifkan. Aktifkan bot terlebih dahulu.');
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
            'recipients.array' => 'Daftar chat tujuan tidak valid.',
            'recipients.max' => 'Maksimal 20 chat tujuan per form.',
            'recipients.*.array' => 'Data chat tujuan tidak valid.',
            'recipients.*.chat_id.required' => 'Chat ID wajib diisi.',
            'recipients.*.chat_id.string' => 'Chat ID tidak valid.',
            'recipients.*.chat_id.max' => 'Chat ID terlalu panjang.',
            'recipients.*.chat_id.regex' => 'Chat ID harus berupa angka (boleh diawali tanda minus untuk grup).',
            'recipients.*.chat_id.distinct' => 'Chat tujuan tidak boleh duplikat.',
            'recipients.*.title.string' => 'Nama chat tidak valid.',
            'recipients.*.title.max' => 'Nama chat maksimal 255 karakter.',
            'recipients.*.type.in' => 'Tipe chat tidak valid.',
        ];
    }
}
