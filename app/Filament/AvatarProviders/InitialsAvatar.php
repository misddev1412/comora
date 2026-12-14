<?php

namespace App\Filament\AvatarProviders;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

class InitialsAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = Filament::getNameForDefaultAvatar($record);
        preg_match_all('/[\p{L}\p{N}]+/u', $name, $matches);
        $words = $matches[0];
        $initials = $words === [] ? '?' : mb_substr($words[0], 0, 1);
        if (count($words) > 1) {
            $initials .= mb_substr($words[array_key_last($words)], 0, 1);
        }

        $label = e(mb_strtoupper($initials));
        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40">
              <circle cx="20" cy="20" r="20" fill="#17283e"/>
              <text x="20" y="21" fill="#fff" font-family="system-ui,sans-serif" font-size="15" font-weight="700" dominant-baseline="middle" text-anchor="middle">{$label}</text>
            </svg>
            SVG;

        return 'data:image/svg+xml,'.rawurlencode($svg);
    }
}
