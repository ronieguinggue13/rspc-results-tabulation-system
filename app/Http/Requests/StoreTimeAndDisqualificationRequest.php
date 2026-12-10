<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTimeAndDisqualificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin', 'tabulator']) ?? false;
    }

    public function rules(): array
    {
        return [
            'seconds_over_under' => ['nullable', 'integer', 'min:-86400', 'max:86400'],
            'is_disqualified' => ['nullable', 'boolean'],
            'dq_reason' => ['nullable', 'required_if:is_disqualified,1', 'in:plagiarism,late_laptop_submission,unauthorized_equipment,identifying_marks,copyrighted_music_in_infomercial'],
        ];
    }
}
