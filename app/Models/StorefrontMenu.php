<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontMenu extends Model
{
    protected $primaryKey = 'theme';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['theme', 'items'];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }
}
