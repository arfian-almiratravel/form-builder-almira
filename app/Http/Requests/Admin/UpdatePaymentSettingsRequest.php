<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentSetting;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::PAYMENT_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $accounts = $this->input('accounts');

        if (is_array($accounts)) {
            $normalizedAccounts = [];

            foreach ($accounts as $key => $account) {
                if (! is_array($account)) {
                    $normalizedAccounts[$key] = $account;

                    continue;
                }

                $normalizedAccounts[$key] = [
                    'bank' => is_string($account['bank'] ?? null) ? trim($account['bank']) : ($account['bank'] ?? null),
                    'branch' => is_string($account['branch'] ?? null)
                        ? (trim($account['branch']) === '' ? null : trim($account['branch']))
                        : ($account['branch'] ?? null),
                    'currency' => is_string($account['currency'] ?? null)
                        ? (trim($account['currency']) === '' ? null : strtoupper(trim($account['currency'])))
                        : ($account['currency'] ?? null),
                    'account_number' => is_string($account['account_number'] ?? null)
                        ? preg_replace('/[\s-]+/u', '', trim($account['account_number']))
                        : ($account['account_number'] ?? null),
                    'account_holder' => is_string($account['account_holder'] ?? null) ? trim($account['account_holder']) : ($account['account_holder'] ?? null),
                ];
            }

            $this->merge(['accounts' => $normalizedAccounts]);
        }

        if ($this->exists('guide')) {
            $guide = $this->input('guide');

            if (is_string($guide)) {
                $trimmed = trim($guide);
                $this->merge(['guide' => $trimmed === '' ? null : $trimmed]);
            } elseif ($guide === null) {
                $this->merge(['guide' => null]);
            }
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'accounts' => ['present', 'array', 'max:'.PaymentSetting::MAX_ACCOUNTS],
            'accounts.*' => ['array'],
            'accounts.*.bank' => ['required', 'string', 'max:80'],
            'accounts.*.branch' => ['nullable', 'string', 'max:80'],
            'accounts.*.currency' => ['nullable', 'string', Rule::in(['IDR', 'USD'])],
            'accounts.*.account_number' => ['required', 'string', 'regex:/^\d{4,30}$/'],
            'accounts.*.account_holder' => ['required', 'string', 'max:100'],
            'guide' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accounts.present' => 'Daftar rekening wajib dikirim.',
            'accounts.array' => 'Daftar rekening tidak valid.',
            'accounts.max' => 'Maksimal '.PaymentSetting::MAX_ACCOUNTS.' rekening.',
            'accounts.*.bank.required' => 'Nama bank wajib diisi.',
            'accounts.*.bank.string' => 'Nama bank tidak valid.',
            'accounts.*.bank.max' => 'Nama bank maksimal 80 karakter.',
            'accounts.*.branch.string' => 'Nama cabang tidak valid.',
            'accounts.*.branch.max' => 'Nama cabang maksimal 80 karakter.',
            'accounts.*.currency.in' => 'Mata uang harus IDR atau USD.',
            'accounts.*.account_number.required' => 'Nomor rekening wajib diisi.',
            'accounts.*.account_number.regex' => 'Nomor rekening harus berupa 4–30 digit angka.',
            'accounts.*.account_holder.required' => 'Nama pemilik rekening wajib diisi.',
            'accounts.*.account_holder.string' => 'Nama pemilik rekening tidak valid.',
            'accounts.*.account_holder.max' => 'Nama pemilik rekening maksimal 100 karakter.',
            'guide.string' => 'Panduan pembayaran tidak valid.',
            'guide.max' => 'Panduan pembayaran maksimal 5000 karakter.',
        ];
    }
}
