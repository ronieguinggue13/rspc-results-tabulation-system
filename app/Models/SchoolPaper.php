<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolPaper extends Model
{
    protected $fillable = ['name', 'name_key', 'blind_code'];

    public function contestants(): HasMany
    {
        return $this->hasMany(Contestant::class);
    }

    public static function nameKey(string $name): string
    {
        return hash('sha256', mb_strtolower(trim($name)));
    }
}
