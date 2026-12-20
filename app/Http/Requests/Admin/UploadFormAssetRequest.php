<?php

namespace App\Http\Requests\Admin;

use App\Services\FormAssetService;
use Illuminate\Foundation\Http\FormRequest;

class UploadFormAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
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
