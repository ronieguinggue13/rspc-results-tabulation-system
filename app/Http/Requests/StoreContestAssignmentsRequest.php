<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreContestAssignmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'judges' => ['nullable', 'array'],
            'judges.*.judge_id' => ['nullable', 'integer', 'exists:judges,id'],
            'judges.*.phase' => ['nullable', 'in:1,2,3,0'],
            'registrars' => ['nullable', 'array'],
            'registrars.*' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
