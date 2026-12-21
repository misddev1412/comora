<?php

namespace App\Notifications;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\UserResource;
use Filament\Facades\Filament;
use Throwable;

/**
 * Admin links for notifications. Notifications are also sent from the
 * storefront surface, where the Filament panel and its routes are not
 * registered, so links fall back to the panel's known paths. Paths are
 * relative to the admin host; see absolute() for email links.
 */
final class AdminUrl
{
    public static function order(string $number, int $id): string
    {
        return self::resource(OrderResource::class, '/orders', ['search' => $number, 'tableAction' => 'edit', 'tableActionRecord' => $id]);
    }

    public static function quote(string $reference, int $id): string
    {
        return self::resource(QuoteRequestResource::class, '/quote-requests', ['search' => $reference, 'tableAction' => 'edit', 'tableActionRecord' => $id]);
    }

    public static function product(int $id): string
    {
        return self::resource(ProductResource::class, '/products/'.$id.'/edit', ['record' => $id], 'edit');
    }

    public static function user(int $id): string
    {
        return self::resource(UserResource::class, '/users/'.$id.'/edit', ['record' => $id], 'edit');
    }

    public static function profile(): string
    {
        if (self::panelIsRegistered()) {
            try {
                $url = Filament::getPanel('admin')->getProfileUrl();
                if ($url !== null) {
                    return self::relative($url);
                }
            } catch (Throwable) {
                // Fall back to the panel's default profile path.
            }
        }

        return '/profile';
    }

    /** Absolute address for emails, or null when the admin host is unknown on this surface. */
    public static function absolute(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $base = config('admin-notifications.admin_url')
            ?: (config('app.surface') === 'admin' ? config('app.url') : null);

        return filled($base) ? rtrim((string) $base, '/').'/'.ltrim($path, '/') : null;
    }

    /** @param class-string $resource */
    private static function resource(string $resource, string $fallbackPath, array $parameters, string $page = 'index'): string
    {
        if (self::panelIsRegistered()) {
            try {
                return self::relative($resource::getUrl($page, $parameters, isAbsolute: false, panel: 'admin'));
            } catch (Throwable) {
                // Fall back to the known path below.
            }
        }

        $query = array_diff_key($parameters, ['record' => true]);

        return $fallbackPath.($query === [] ? '' : '?'.http_build_query($query));
    }

    private static function panelIsRegistered(): bool
    {
        return config('app.surface') === 'admin' && array_key_exists('admin', Filament::getPanels());
    }

    private static function relative(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
