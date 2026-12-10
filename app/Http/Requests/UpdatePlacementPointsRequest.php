<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlacementPointsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'first' => ['required', 'numeric', 'min:0'],
            'second' => ['required', 'numeric', 'min:0'],
            'third' => ['required', 'numeric', 'min:0'],
        ];
    }
}
