<?php

namespace App\Media;

class ImageSize
{
    public const PHOTO = [1200, 900];

    public const HERO = [1920, 800];

    public const MOBILE_HERO = [1080, 1350];

    public const WIDE = [1280, 720];

    public const LOGO = [600, 200];

    public const SQUARE = [800, 800];

    public static function label(array $size): string
    {
        return implode(' × ', $size).' px';
    }
}
