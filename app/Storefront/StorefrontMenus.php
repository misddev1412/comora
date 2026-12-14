<?php

namespace App\Storefront;

use App\Models\StorefrontMenu;

class StorefrontMenus
{
    public const SAFE_URL = '~^(?:/(?!/)|\#|https://[^/\x00-\x20\x5c]+)[^\x00-\x20\x5c]*$~D';

    public const ICONS = [
        'gear' => 'Bánh răng',
        'lift' => 'Xe nâng',
        'tool' => 'Dụng cụ',
        'card' => 'Thanh toán',
        'phone' => 'Điện thoại',
        'box' => 'Kiện hàng',
        'arrow' => 'Mũi tên',
    ];

    public static function defaults(string $theme): array
    {
        return config("storefront-menus.{$theme}", ['header' => [], 'footer' => []]);
    }

    public static function forTheme(string $theme): array
    {
        return (StorefrontMenu::find($theme)?->items ?? []) + self::defaults($theme);
    }
}
