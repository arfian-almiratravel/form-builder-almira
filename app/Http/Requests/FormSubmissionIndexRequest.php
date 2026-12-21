<?php

namespace App\Http\Requests;

/**
 * Filters for the per-form responses page (GET /forms/{form}/submissions).
 * The form is fixed by the route, so form_id is not accepted from query input.
 */
class FormSubmissionIndexRequest extends SubmissionFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = $this->filterRules();
        unset($rules['form_id']);

        $rules['page'] = ['nullable', 'integer', 'min:1'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = parent::messages();
        unset($messages['form_id.integer'], $messages['form_id.exists']);

        return $messages;
    }
}
