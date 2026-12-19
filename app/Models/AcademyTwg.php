<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AcademyTwg extends Model
{
    protected $fillable = ['name', 'designation', 'employee_number', 'division_id', 'school_office', 'categories_not_applicable'];

    protected function casts(): array
    {
        return ['categories_not_applicable' => 'boolean'];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ContestCategory::class, 'academy_twg_contest_category');
    }
}
