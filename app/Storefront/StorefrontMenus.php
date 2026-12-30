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

    public const PLACEMENTS = [
        'dropdown' => 'Menu thả xuống',
        'sidebar' => 'Sidebar danh mục',
        'both' => 'Menu thả xuống và sidebar',
    ];

    public const SAFE_URL = '~^(?:/(?!/)|\#|https://[^/\x00-\x20\x5c]+)[^\x00-\x20\x5c]*$~D';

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
        return self::fromSavedItems($theme, StorefrontMenu::find($theme)?->items ?? []);
    }

    public static function fromSavedItems(string $theme, array $items): array
    {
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
            $directory += ['children' => $items['sidebar'], 'placement' => 'both'];
            unset($items['sidebar']);
        }
        $items['header'] = [$directory, ...array_values($header)];

        return $items;
    }

    public static function directory(string $theme, array $items): array
    {
        $directory = ($theme === 'forklift' ? $items['header'][0] : ($items['directory'] ?? [])) + [
            'label' => 'Danh mục phụ tùng',
            'icon' => 'menu',
        ];
        $directory['placement'] = isset(self::PLACEMENTS[$directory['placement'] ?? ''])
            ? $directory['placement']
            : ($theme === 'forklift' ? 'both' : 'sidebar');

        return $directory;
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
        $directory = self::directory($theme, $menus);
        $automaticDirectory = ! array_key_exists('children', $directory);
        if ($automaticDirectory) {
            $directory['children'] = self::defaultDirectoryItems();
        }
        if ($theme === 'forklift') {
            array_shift($menus['header']);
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
        foreach ([$menus['header'], $menus['footer'], $directory['children']] as $items) {
            $collect($items);
        }

        $slugs = [];
        $linkedCategories = collect();
        foreach ($references as $type => $ids) {
            $query = self::targetQuery($type)->whereKey(array_unique($ids));
            if ($type === 'category') {
                $linkedCategories = $query->get(['id', 'slug', 'image_url', 'icon'])->keyBy('id');
                $slugs[$type] = $linkedCategories->pluck('slug', 'id');
            } else {
                $slugs[$type] = $query->pluck('slug', 'id');
            }
        }

        $resolve = function (array $items, ?string $path = null) use (&$resolve, $slugs, $linkedCategories): array {
            $links = [];
            foreach ($items as $index => $item) {
                $itemPath = $path === null ? null : $path.$index;
                if ($itemPath !== null) {
                    $item['editor_key'] = $itemPath.':'.self::itemFingerprint($item);
                }
                if (isset($item['children'])) {
                    $item['children'] = $resolve($item['children'], $itemPath === null ? null : $itemPath.'.children.');
                }
                $type = $item['link_type'] ?? '';
                if (isset(self::TARGETS[$type])) {
                    $slug = $slugs[$type][$item['target_id'] ?? 0] ?? null;
                    if ($slug === null && empty($item['children'])) {
                        continue;
                    }
                    $item['url'] = $slug === null ? '#' : self::TARGETS[$type]['path'].rawurlencode($slug);
                    if ($type === 'category' && ! filled($item['icon'] ?? null)) {
                        $category = $linkedCategories[$item['target_id'] ?? 0] ?? null;
                        $item['image_url'] = $category?->image_url;
                        $item['icon'] = $category?->icon;
                    }
                }
                if (($item['url'] ?? null) === 'https://phutungxenangvn.net/order-tracking') {
                    $item['url'] = '/tra-cuu-don-hang';
                }
                $links[] = $item;
            }

            return $links;
        };

        $menus['header'] = $resolve($menus['header']);
        $menus['footer'] = $resolve($menus['footer']);
        $path = $theme === 'forklift' ? 'header.0.children.' : 'directory.children.';
        $directory['children'] = $resolve($directory['children'], $editor && ! $automaticDirectory ? $path : null);
        $menus['directory'] = $directory;
        if ($theme === 'forklift') {
            array_unshift($menus['header'], $directory);
        }

        return $menus;
    }

    /** Whether a menu link opens the page being shown. Links to a section or a filtered list never count. */
    public static function isCurrentUrl(?string $url): bool
    {
        $parts = parse_url((string) $url);
        if (! is_array($parts) || ! isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        return ($parts['host'] ?? request()->getHost()) === request()->getHost()
            && trim(rawurldecode($parts['path']), '/') === trim(request()->decodedPath(), '/');
    }

    public static function itemFingerprint(array $item): string
    {
        return substr(hash('sha256', json_encode($item, JSON_THROW_ON_ERROR)), 0, 16);
    }
}
