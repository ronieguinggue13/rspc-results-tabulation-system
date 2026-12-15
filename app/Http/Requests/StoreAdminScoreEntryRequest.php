<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAdminScoreEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'judge_id' => ['required', 'integer', 'exists:judges,id'],
            'phase' => ['nullable', 'integer', 'in:1,2,3'],
            'action' => ['required', 'in:draft,submit'],
            'scores' => ['nullable', 'array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0'],
            'components' => ['nullable', 'array'],
            'components.*' => ['array'],
            'components.*.*' => ['array'],
            'components.*.*.*' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
