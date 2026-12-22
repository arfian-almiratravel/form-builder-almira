<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array'],
            'idempotency_key' => ['required', 'string', 'uuid'],
            'respondent_name' => ['nullable', 'string', 'max:255'],
            'respondent_contact' => ['nullable', 'string', 'max:255'],
            'guest_token' => ['nullable', 'uuid'],
            'website' => ['nullable', 'string', 'size:0'],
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
            'idempotency_key.required' => 'Kunci pengiriman wajib diisi.',
            'idempotency_key.string' => 'Kunci pengiriman tidak valid.',
            'idempotency_key.uuid' => 'Kunci pengiriman harus berupa UUID yang valid.',
            'respondent_name.string' => 'Nama pengisi tidak valid.',
            'respondent_name.max' => 'Nama pengisi maksimal 255 karakter.',
            'respondent_contact.string' => 'Kontak pengisi tidak valid.',
            'respondent_contact.max' => 'Kontak pengisi maksimal 255 karakter.',
            'guest_token.uuid' => 'Token pengisi tidak valid.',
            'website.size' => 'Pengiriman ditolak.',
        ];
    }
}
