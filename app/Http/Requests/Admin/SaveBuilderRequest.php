<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class SaveBuilderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::FORMS_MANAGE);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version_id' => ['required', 'integer'],
            'schema' => ['required', 'array'],
        ];
    }
}
