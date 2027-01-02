<?php

namespace App\Http\Requests\Admin;

use App\Models\SocialMediaSetting;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\PublicHttpsUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSocialMediaSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission(PermissionCatalog::SOCIAL_MEDIA_MANAGE);
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (SocialMediaSetting::urlFields() as $field) {
            $value = $this->input($field);

            if ($value === null || is_string($value)) {
                $normalized[$field] = PublicHttpsUrl::normalize($value);
            }
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (SocialMediaSetting::urlFields() as $field) {
            $rules[$field] = ['nullable', 'string', 'max:'.PublicHttpsUrl::MAX_LENGTH];
        }

        return $rules;
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (SocialMediaSetting::PLATFORMS as $platform) {
                    $field = $platform['field'];

                    if ($validator->errors()->has($field)) {
                        continue;
                    }

                    $value = $this->input($field);

                    if ($value === null) {
                        continue;
                    }

                    if (! is_string($value) || ! PublicHttpsUrl::isValid($value)) {
                        $validator->errors()->add(
                            $field,
                            "URL {$platform['label']} harus berupa URL HTTPS publik yang valid (tanpa http://, localhost, atau IP privat).",
                        );
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [];

        foreach (SocialMediaSetting::PLATFORMS as $platform) {
            $field = $platform['field'];
            $messages[$field.'.string'] = "URL {$platform['label']} tidak valid.";
            $messages[$field.'.max'] = "URL {$platform['label']} maksimal 2048 karakter.";
        }

        return $messages;
    }
}
