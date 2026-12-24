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
            'guest_token' => ['nullable', 'uuid'],
            'embed' => ['nullable', 'boolean'],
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
            'guest_token.uuid' => 'Token pengisi tidak valid.',
            'embed.boolean' => 'Mode embed tidak valid.',
            'website.size' => 'Pengiriman ditolak.',
        ];
    }
}
