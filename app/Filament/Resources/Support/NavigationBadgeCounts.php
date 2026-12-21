<?php

namespace App\Filament\Resources\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use WeakMap;

/**
 * Counts shown as admin navigation badges. All counts come from one query that
 * is cached briefly and shared by every admin, and they are memoized for the
 * current request because the sidebar asks for each badge, color and tooltip.
 * Callers decide which counts a user may see.
 */
final class NavigationBadgeCounts
{
    private const TTL_SECONDS = 60;

    /** @var WeakMap<object, array<string, int>>|null */
    private static ?WeakMap $memo = null;

    public static function get(string $count): int
    {
        return self::all()[$count] ?? 0;
    }

    /** Drop the cached counts; called by the models whose changes move a badge. */
    public static function forget(): void
    {
        self::$memo = null;
        Cache::forget(self::key());
        // A concurrent request may cache counts read before this transaction commits.
        DB::afterCommit(static fn () => Cache::forget(self::key()));
    }

    public static function lowStockThreshold(): int
    {
        return max(0, (int) config('admin-notifications.low_stock_threshold', 5));
    }

    /** @return array<string, int> */
    private static function all(): array
    {
        self::$memo ??= new WeakMap;
        $request = Request::instance();

        return self::$memo[$request] ??= Cache::remember(self::key(), self::TTL_SECONDS, self::query(...));
    }

    /** @return array<string, int> */
    private static function query(): array
    {
        $threshold = self::lowStockThreshold();

        $row = DB::selectOne(<<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM orders WHERE status = 'pending') AS pending_orders,
                (SELECT COUNT(*) FROM orders WHERE status IN ('confirmed', 'processing')) AS orders_to_fulfill,
                (SELECT COUNT(*) FROM quote_requests WHERE status = 'new') AS new_quotes,
                (SELECT COUNT(*) FROM products WHERE
                    (NOT variants_enabled AND stock_quantity IS NOT NULL AND stock_quantity <= ?)
                    OR (variants_enabled AND EXISTS (
                        SELECT 1 FROM product_variants
                        WHERE product_variants.product_id = products.id
                            AND product_variants.stock_quantity IS NOT NULL
                            AND product_variants.stock_quantity <= ?
                    ))
                ) AS low_stock_products
            SQL, [$threshold, $threshold]);

        return array_map(intval(...), (array) $row);
    }

    private static function key(): string
    {
        return 'admin.navigation-badge-counts.'.self::lowStockThreshold();
    }
}
