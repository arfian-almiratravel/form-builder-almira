<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\FormAssetService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class UploadFormAssetRequest extends FormRequest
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
            'file' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.(FormAssetService::MAX_BYTES / 1024),
            ],
        ];
    }
}
