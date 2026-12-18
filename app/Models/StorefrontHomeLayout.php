<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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

    public static function publishRevision(string $theme, ?string $previousRevision, array $layout): ?string
    {
        $revision = (string) Str::uuid();
        $values = ['revision' => $revision, 'layout' => json_encode($layout, JSON_THROW_ON_ERROR), 'updated_at' => now()];
        $written = $previousRevision === null
            ? self::query()->insertOrIgnore($values + ['theme' => $theme, 'created_at' => now()])
            : self::query()->whereKey($theme)->where('revision', $previousRevision)->update($values);

        return $written ? $revision : null;
    }
}
