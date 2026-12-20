<?php

namespace App\Http\Requests;

class SubmissionIndexRequest extends SubmissionFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge($this->filterRules(), [
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}
