<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontSetting extends Model
{
    protected $fillable = ['id', 'theme', 'options'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}
