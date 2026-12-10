<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCriteriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'criteria' => ['required', 'array', 'min:1'],
            'criteria.*.id' => ['required', 'integer', 'exists:criteria,id'],
            'criteria.*.group_name' => ['required', 'string', 'max:255'],
            'criteria.*.name' => ['required', 'string', 'max:255'],
            'criteria.*.weight_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'criteria.*.max_points' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'criteria.*.sort' => ['required', 'integer', 'min:0'],
        ];
    }
}
