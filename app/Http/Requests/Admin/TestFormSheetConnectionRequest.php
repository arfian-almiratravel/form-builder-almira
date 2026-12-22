<?php

namespace App\Http\Requests\Admin;

class TestFormSheetConnectionRequest extends FormSheetConfigRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->connectionRules();
    }
}
