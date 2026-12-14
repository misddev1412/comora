<?php

namespace App\Admin;

use App\Models\AdminTheme;
use App\Storefront\Storefront;
use Filament\Support\Colors\Color;

class AdminAppearance
{
    public const HEX = '/^#[0-9a-fA-F]{6}$/D';

    public const PALETTES = [
        'neutral' => ['accent' => '#476486', 'sidebar' => '#26303c', 'canvas' => '#f5f6f8'],
        'forklift' => ['accent' => '#ffca19', 'sidebar' => '#101d31', 'canvas' => '#f6f7fa'],
        'classic' => ['accent' => '#f69a28', 'sidebar' => '#2c3339', 'canvas' => '#f7f7f5'],
    ];

    public const RADII = ['square' => '4px', 'soft' => '10px', 'round' => '16px'];

    public readonly ?AdminTheme $activeTheme;

    public readonly string $preset;

    public readonly bool $followsStorefront;

    public readonly array $settings;

    public function __construct(Storefront $storefront)
    {
        $this->activeTheme = AdminTheme::where('is_active', true)->first();
        $selected = $storefront->option('admin_theme', Storefront::FOLLOW_STOREFRONT);
        $followsPreset = $selected === Storefront::FOLLOW_STOREFRONT;
        $this->followsStorefront = $followsPreset && $this->activeTheme === null;
        $preset = $followsPreset ? $storefront->theme : $selected;
        $this->preset = isset(self::PALETTES[$preset]) ? $preset : 'neutral';
        $settings = self::PALETTES[$this->preset];
        if ($this->followsStorefront) {
            $settings['brand'] = $storefront->option('name', $storefront->theme === 'forklift' ? 'MGA Forklift' : 'Comora');
            $settings['logo'] = $storefront->option('logo_url');
        }
        $this->settings = self::normalize($this->activeTheme?->published_settings ?? $this->activeTheme?->settings ?? $settings);
    }

    public function label(): string
    {
        return $this->activeTheme?->published_settings['name'] ?? $this->activeTheme?->name ?? (Storefront::THEMES[$this->preset] ?? 'Trung tính');
    }

    public static function normalize(array $settings): array
    {
        $colors = self::PALETTES['neutral'];
        foreach ($colors as $key => $default) {
            $value = $settings[$key] ?? null;
            $colors[$key] = is_string($value) && preg_match(self::HEX, $value) ? $value : $default;
        }

        $radius = $settings['radius'] ?? 'soft';
        $logo = $settings['logo'] ?? null;

        return $colors + [
            'radius' => is_string($radius) && isset(self::RADII[$radius]) ? $radius : 'soft',
            'brand' => is_string($settings['brand'] ?? null) && filled($settings['brand']) ? $settings['brand'] : 'Comora',
            'logo' => is_string($logo) && str_starts_with($logo, 'https://') && filter_var($logo, FILTER_VALIDATE_URL) ? $logo : null,
        ];
    }

    public static function cssVariables(array $settings): array
    {
        $settings = self::normalize($settings);

        $markText = self::contrast($settings['accent']);

        return [
            'admin-accent' => $settings['accent'],
            'admin-sidebar' => $settings['sidebar'],
            'admin-canvas-light' => $settings['canvas'],
            'admin-radius' => self::RADII[$settings['radius']],
            'admin-mark-text' => $markText,
            'admin-accent-hover-mix' => $markText === '#000000' ? '#ffffff' : '#000000',
            'admin-sidebar-text' => self::contrast($settings['sidebar']),
        ];
    }

    public static function primaryPalette(string $accent): array
    {
        return Color::hex($accent);
    }

    private static function contrast(string $hex): string
    {
        $channels = array_map(function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2] > 0.179
            ? '#000000'
            : '#ffffff';
    }
}
