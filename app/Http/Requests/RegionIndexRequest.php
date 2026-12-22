<?php

namespace App\Http\Requests;

use App\Enums\RegionLevel;
use Illuminate\Foundation\Http\FormRequest;

class RegionIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Endpoint read-only master wilayah; dapat diakses tamu untuk form publik.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $level = RegionLevel::tryFrom((string) $this->route('level'));

        if ($level === RegionLevel::Province) {
            $parentRules = ['nullable', 'prohibited'];
        } else {
            $parentRules = ['required', 'string', 'max:10'];
        }

        return [
            'parent_code' => $parentRules,
            'search' => ['nullable', 'string', 'min:1', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_code.required' => 'Kode induk wilayah wajib diisi.',
            'parent_code.prohibited' => 'Kode induk wilayah tidak boleh diisi untuk provinsi.',
            'parent_code.string' => 'Kode induk wilayah tidak valid.',
            'parent_code.max' => 'Kode induk wilayah tidak valid.',
            'search.string' => 'Kata kunci pencarian tidak valid.',
            'search.min' => 'Kata kunci pencarian minimal 1 karakter.',
            'search.max' => 'Kata kunci pencarian maksimal 100 karakter.',
            'limit.integer' => 'Batas jumlah harus berupa bilangan bulat.',
            'limit.min' => 'Batas jumlah minimal 1.',
            'limit.max' => 'Batas jumlah maksimal 100.',
        ];
    }
}
