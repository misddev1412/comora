<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class UniqueSlug
{
    /** @param class-string<Model> $model */
    public static function make(string $model, string $name, string $fallback): string
    {
        $base = Str::slug($name) ?: $fallback;
        $slug = rtrim(substr($base, 0, 255), '-');

        for ($number = 2; $model::query()->where('slug', $slug)->exists(); $number++) {
            $suffix = '-'.$number;
            $slug = rtrim(substr($base, 0, 255 - strlen($suffix)), '-').$suffix;
        }

        return $slug;
    }
}
