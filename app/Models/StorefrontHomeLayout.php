<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontHomeLayout extends Model
{
    protected $primaryKey = 'theme';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['theme', 'revision', 'layout'];

    protected function casts(): array
    {
        return ['layout' => 'array'];
    }
}
