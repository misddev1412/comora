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

    public const DEFAULT_SHARE_DESCRIPTION = 'Chuyên Cung Cấp Phụ Tùng Xe Nâng Chính Hãng. Với Kinh Nghiệm Trên 30 năm trên thị trường cung cấp Phụ Tùng Và Xe Nâng tại Việt Nam.';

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

    public function heroIsFullWidth(): bool
    {
        return (bool) ($this->optionsForTheme($this->theme)['hero_full_width'] ?? $this->theme === 'classic');
    }

    public function heroImages(): array
    {
        $options = $this->optionsForTheme($this->theme);
        $single = [[
            'desktop' => $options['hero_url'] ?? null,
            'mobile' => $options['hero_mobile_url'] ?? null,
        ]];

        if (($options['hero_mode'] ?? null) !== 'slides') {
            return $single;
        }

        $slides = collect($options['hero_slides'] ?? [])
            ->filter(fn ($slide): bool => is_array($slide) && filled($slide['desktop'] ?? null))
            ->map(fn (array $slide): array => ['desktop' => $slide['desktop'], 'mobile' => $slide['mobile'] ?? null])
            ->take(6)->values()->all();

        return count($slides) >= 2 ? $slides : $single;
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
        $contactLayout = $this->theme === 'forklift' ? $data['homeLayout'] : new HomeLayout('forklift');
        $phones = $contactLayout->outerPhones() + ['body' => $contactLayout->items('phones')];

        return view()->first([$name, "store.{$page}"], $data + [
            'storefront' => $this,
            'storeName' => $this->option('name', 'MGA Forklift'),
            'storeLogo' => $logo,
            'storePhones' => $phones,
            'storeFooter' => FooterContact::forView($contactLayout),
            'storePhoneUrls' => array_map(static function (array $items): ?string {
                $phone = $items[0]['number'] ?? null;

                return filled($phone) ? 'tel:'.preg_replace('/[^+0-9]/', '', $phone) : null;
            }, $phones),
            'storeMenus' => StorefrontMenus::linksForTheme($this->theme, (bool) ($data['homePreview'] ?? false)),
        ]);
    }

    public function option(string $key, ?string $default = null): ?string
    {
        $options = $this->optionsForTheme($this->theme);

        return filled($options[$key] ?? null) ? $options[$key] : $default;
    }
}
