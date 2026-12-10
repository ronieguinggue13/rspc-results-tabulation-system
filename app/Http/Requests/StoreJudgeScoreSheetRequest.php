<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreJudgeScoreSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('judge') ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:draft,submit'],
            'scores' => ['required', 'array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
