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
            'judges.*' => ['array'],
            'judges.*.*' => ['integer', 'exists:judges,id'],
            'registrars' => ['nullable', 'array'],
            'registrars.*' => ['integer', 'exists:users,id'],
        ];
    }
}
