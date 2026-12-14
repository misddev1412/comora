<?php

namespace App\Storefront;

use App\Models\StorefrontSetting;
use Illuminate\Contracts\View\View;

class Storefront
{
    public const THEMES = [
        'forklift' => 'Phụ Tùng Xe Nâng · MGA',
        'classic' => 'Classic',
    ];

    public const FOLLOW_STOREFRONT = 'storefront';

    public const DEFAULT_THEME = 'forklift';

    private const GENERIC_PRODUCT_IMAGE = 'catalog/product-placeholder-generic.webp';

    private const THEME_PRODUCT_IMAGES = [
        'forklift' => 'catalog/product-placeholder.webp',
    ];

    public readonly string $theme;

    public readonly array $options;

    public function __construct(?string $theme = null, ?array $options = null)
    {
        $settings = StorefrontSetting::find(1);
        $theme ??= $settings?->theme;
        $this->theme = isset(self::THEMES[$theme]) ? $theme : self::DEFAULT_THEME;
        $this->options = $options ?? $settings?->options ?? [];
    }

    public function optionsForTheme(string $theme): array
    {
        return array_replace($this->options, $this->options['themes'][$theme] ?? []);
    }

    public function productFallbackUrl(): string
    {
        return self::resolveProductFallbackUrl($this->theme, $this->options['product_placeholders'][$this->theme] ?? []);
    }

    public static function resolveProductFallbackUrl(string $theme, array $settings): string
    {
        $mode = $settings['mode'] ?? 'theme';
        $url = $settings['url'] ?? null;

        if ($mode === 'custom' && is_string($url) && str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL)) {
            return $url;
        }

        return asset($mode === 'generic'
            ? self::GENERIC_PRODUCT_IMAGE
            : (self::THEME_PRODUCT_IMAGES[$theme] ?? self::GENERIC_PRODUCT_IMAGE));
    }

    public function view(string $page, array $data): View
    {
        $name = "store.themes.{$this->theme}.{$page}";
        $logo = $this->option('logo_url');

        if ($this->theme === 'forklift') {
            $data['homeLayout'] ??= new HomeLayout($this->theme);
        }

        return view()->first([$name, "store.{$page}"], $data + [
            'storefront' => $this,
            'storeName' => $this->option('name', 'MGA Forklift'),
            'storeLogo' => $logo,
            'storeMenus' => StorefrontMenus::forTheme($this->theme),
        ]);
    }

    public function option(string $key, ?string $default = null): ?string
    {
        $options = $this->optionsForTheme($this->theme);

        return filled($options[$key] ?? null) ? $options[$key] : $default;
    }
}
