<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class SubmissionExportRequest extends SubmissionFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = $this->filterRules();
        $rules['form_id'] = ['required', 'integer', 'exists:forms,id'];
        $rules['format'] = ['nullable', 'string', 'in:xlsx,csv'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'form_id.required' => 'Form wajib dipilih untuk export.',
            'form_id.integer' => 'Form tidak valid.',
            'form_id.exists' => 'Form tidak ditemukan.',
        ]);
    }

    protected function failedValidation(Validator $validator): void
    {
        $message = $validator->errors()->first();

        if ($message !== '') {
            session()->flash('error', $message);
        }

        parent::failedValidation($validator);
    }
}
