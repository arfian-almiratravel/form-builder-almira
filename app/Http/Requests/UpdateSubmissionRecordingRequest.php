<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSubmissionRecordingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasAnyPermission([
            PermissionCatalog::SUBMISSIONS_VIEW,
            PermissionCatalog::SUBMISSIONS_DELETE,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'recorded' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'recorded.required' => 'Status pencatatan wajib dipilih.',
            'recorded.boolean' => 'Status pencatatan tidak valid.',
        ];
    }
}
