<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminTheme extends Model
{
    protected $fillable = ['name', 'settings', 'is_active'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'published_settings' => 'array', 'is_active' => 'boolean'];
    }
}
