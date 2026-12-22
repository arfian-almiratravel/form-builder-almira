<?php

namespace App\Http\Requests\Admin;

class UpdateFormSheetIntegrationRequest extends FormSheetConfigRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return array_merge($this->connectionRules(), [
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
