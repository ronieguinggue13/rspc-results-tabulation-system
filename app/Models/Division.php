<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Division extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
    ];

    public function contestants(): HasMany
    {
        return $this->hasMany(Contestant::class);
    }

    public function overallPoints(): HasMany
    {
        return $this->hasMany(OverallPoint::class);
    }
}
