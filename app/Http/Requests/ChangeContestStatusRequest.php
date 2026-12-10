<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangeContestStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:lock,unlock,publish'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
