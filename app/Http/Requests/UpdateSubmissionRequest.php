<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $changeReason = $this->input('change_reason');

        if (is_string($changeReason)) {
            $trimmed = trim($changeReason);
            $this->merge([
                'change_reason' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array'],
            'base_revision_no' => ['required', 'integer', 'min:1'],
            'change_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answers.present' => 'Jawaban wajib dikirim.',
            'answers.array' => 'Jawaban harus berupa objek.',
            'base_revision_no.required' => 'Nomor revisi dasar wajib diisi.',
            'base_revision_no.integer' => 'Nomor revisi dasar tidak valid.',
            'base_revision_no.min' => 'Nomor revisi dasar tidak valid.',
            'change_reason.string' => 'Alasan perubahan harus berupa teks.',
            'change_reason.max' => 'Alasan perubahan maksimal 500 karakter.',
        ];
    }
}
