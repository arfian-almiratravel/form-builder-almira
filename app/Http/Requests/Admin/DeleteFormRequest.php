<?php

namespace App\Http\Requests\Admin;

use App\Models\Form;
use App\Models\User;
use App\Support\PermissionCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class DeleteFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::FORMS_MANAGE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'confirmation_name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $form = $this->route('form');

                    if (! $form instanceof Form || trim((string) $value) !== $form->name) {
                        $fail('Nama form yang diketik tidak sesuai.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmation_name.required' => 'Ketik nama form untuk konfirmasi penghapusan.',
            'confirmation_name.string' => 'Nama form tidak valid.',
            'confirmation_name.max' => 'Nama form maksimal 255 karakter.',
        ];
    }
}
