<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\DateYmd;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class SubmissionFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User || ! $user->is_active) {
            return false;
        }

        $trashedParam = $this->query->get('trashed');

        if (
            $trashedParam !== null
            && $trashedParam !== ''
            && ! $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE)
        ) {
            abort(403);
        }

        return true;
    }

    /**
     * Shared filter rules for GET /submissions and GET /submissions/export.
     *
     * @return array<string, mixed>
     */
    protected function filterRules(): array
    {
        return [
            'form_id' => ['nullable', 'integer', 'exists:forms,id'],
            'created_by' => ['nullable', 'integer', 'exists:users,id'],
            'date_from' => ['nullable', 'string', new DateYmd],
            'date_to' => ['nullable', 'string', new DateYmd],
            'trashed' => ['nullable', 'string', 'in:only,with'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'form_id.integer' => 'Form tidak valid.',
            'form_id.exists' => 'Form tidak ditemukan.',
            'created_by.integer' => 'Pengguna tidak valid.',
            'created_by.exists' => 'Pengguna tidak ditemukan.',
            'trashed.in' => 'Filter sampah tidak valid.',
            'page.integer' => 'Halaman tidak valid.',
            'page.min' => 'Halaman minimal 1.',
            'format.in' => 'Format export harus xlsx atau csv.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $from = $this->query('date_from');
            $to = $this->query('date_to');

            if (
                is_string($from)
                && is_string($to)
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1
                && ! $validator->errors()->has('date_from')
                && ! $validator->errors()->has('date_to')
                && $from > $to
            ) {
                $validator->errors()->add('date_to', 'Tanggal akhir tidak boleh sebelum tanggal awal.');
            }
        });
    }
}
