<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTabulationTieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'tiebreak_note' => ['required', 'string', 'max:2000'],
            'ranks' => ['required', 'array'],
            'ranks.*' => ['required', 'integer', 'min:1'],
        ];
    }
}
