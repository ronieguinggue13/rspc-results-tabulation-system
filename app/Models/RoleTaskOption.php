<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoleTaskOption extends Model
{
    protected $fillable = ['name', 'normalized_name'];

    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
