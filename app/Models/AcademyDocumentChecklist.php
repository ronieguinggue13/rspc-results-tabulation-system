<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademyDocumentChecklist extends Model
{
    protected $fillable = ['participant_key', 'authority_to_travel', 'legal_basis'];

    protected function casts(): array
    {
        return ['authority_to_travel' => 'boolean', 'legal_basis' => 'boolean'];
    }
}
