<?php

namespace App\Storefront;

use App\Models\Article;
use App\Models\Category;
use App\Models\Product;
use App\Models\StorefrontMenu;
use Illuminate\Database\Eloquent\Builder;

class StorefrontMenus
{
    public const DIRECTORY = 'parts-directory';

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

    public const TARGETS = [
        'product' => ['label' => 'Sản phẩm', 'model' => Product::class, 'name' => 'name', 'path' => '/san-pham/'],
        'category' => ['label' => 'Danh mục', 'model' => Category::class, 'name' => 'name', 'path' => '/danh-muc/'],
        'article' => ['label' => 'Tin tức', 'model' => Article::class, 'name' => 'title', 'path' => '/tin-tuc/'],
    ];

    public static function defaults(string $theme): array
    {
        return config("storefront-menus.{$theme}", ['header' => [], 'footer' => []]);
    }

    public static function forTheme(string $theme): array
    {
        $items = StorefrontMenu::find($theme)?->items ?? [];

        return $theme === 'forklift' ? self::withDirectory($items) : $items + self::defaults($theme);
    }

    public static function withDirectory(array $items): array
    {
        $items += self::defaults('forklift');
        $header = $items['header'];
        $directory = ['kind' => self::DIRECTORY, 'label' => 'Danh mục phụ tùng'];
        foreach ($header as $key => $item) {
            if (($item['kind'] ?? null) === self::DIRECTORY) {
                $directory = $item;
                unset($header[$key]);
                break;
            }
        }
        if (array_key_exists('sidebar', $items)) {
            $directory += ['children' => $items['sidebar']];
            unset($items['sidebar']);
        }
        $items['header'] = [$directory, ...array_values($header)];

        return $items;
    }

    public static function defaultDirectoryItems(): array
    {
        $categories = Category::query()->where('show_in_sidebar', true)->inTreeOrder()->get()->groupBy('parent_id');
        $link = fn (Category $category): array => [
            'label' => $category->name,
            'link_type' => 'category',
            'target_id' => $category->id,
        ];

        return collect($categories[''] ?? [])->map(fn (Category $category): array => $link($category) + [
            'children' => collect($categories[$category->id] ?? [])->map($link)->all(),
        ])->all();
    }

    public static function targetQuery(string $type): Builder
    {
        $query = self::TARGETS[$type]['model']::query();

        return $type === 'category' ? $query : $query->published();
    }

    public static function linksForTheme(string $theme, bool $editor = false): array
    {
        $menus = self::forTheme($theme);
        $automaticDirectory = $theme === 'forklift' && ! array_key_exists('children', $menus['header'][0]);
        if ($automaticDirectory) {
            $menus['header'][0]['children'] = self::defaultDirectoryItems();
        }
        $references = [];
        $collect = function (array $items) use (&$collect, &$references): void {
            foreach ($items as $item) {
                $type = $item['link_type'] ?? '';
                if (isset(self::TARGETS[$type]) && isset($item['target_id'])) {
                    $references[$type][] = $item['target_id'];
                }
                $collect($item['children'] ?? []);
            }
        };
        foreach ($menus as $items) {
            $collect($items);
        }

        $slugs = [];
        foreach ($references as $type => $ids) {
            $slugs[$type] = self::targetQuery($type)->whereKey(array_unique($ids))->pluck('slug', 'id');
        }

        $resolve = function (array $items, ?string $path = null) use (&$resolve, $slugs, $editor, $automaticDirectory): array {
            $links = [];
            foreach ($items as $index => $item) {
                $itemPath = $path === null ? null : $path.$index;
                if ($itemPath !== null) {
                    $item['editor_key'] = $itemPath.':'.self::itemFingerprint($item);
                }
                if (isset($item['children'])) {
                    $childPath = $itemPath === null ? null : $itemPath.'.children.';
                    if (($item['kind'] ?? null) === self::DIRECTORY && $editor && ! $automaticDirectory) {
                        $childPath = 'header.0.children.';
                    }
                    $item['children'] = $resolve($item['children'], $childPath);
                }
                $type = $item['link_type'] ?? '';
                if (isset(self::TARGETS[$type])) {
                    $slug = $slugs[$type][$item['target_id'] ?? 0] ?? null;
                    if ($slug === null && empty($item['children'])) {
                        continue;
                    }
                    $item['url'] = $slug === null ? '#' : self::TARGETS[$type]['path'].rawurlencode($slug);
                }
                $links[] = $item;
            }

            return $links;
        };

        return array_map($resolve, $menus);
    }

    public static function itemFingerprint(array $item): string
    {
        return substr(hash('sha256', json_encode($item, JSON_THROW_ON_ERROR)), 0, 16);
    }
}
