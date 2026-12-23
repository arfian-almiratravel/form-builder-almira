<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class TestFormSheetConnectionRequest extends FormSheetConfigRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return array_merge($this->connectionRules(), [
            'auth_type' => [
                'sometimes',
                'string',
                Rule::in(['service_account', 'oauth']),
            ],
            'google_account_id' => [
                'nullable',
                'integer',
                'required_if:auth_type,oauth',
                Rule::exists('google_accounts', 'id'),
            ],
        ]);
    }
}
