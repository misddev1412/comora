<?php

namespace App\Observers;

use App\Admin\Settings\AdminSettings;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Notifications\AdminNotifier;
use App\Notifications\LowStock;
use Illuminate\Support\Facades\Auth;

/** Warns catalog managers when stock of a product or variant runs low. */
class StockObserver
{
    public function updated(Product|ProductVariant $stock): void
    {
        if (! $stock->wasChanged('stock_quantity')) {
            return;
        }

        // Products with variants keep their stock on the variants.
        if ($stock instanceof Product && $stock->variants_enabled) {
            return;
        }

        $before = $stock->getOriginal('stock_quantity');
        $after = $stock->stock_quantity;
        $threshold = app(AdminSettings::class)->lowStockThreshold();

        if (! self::becameLow($before === null ? null : (int) $before, $after === null ? null : (int) $after, $threshold)) {
            return;
        }

        $product = $stock instanceof ProductVariant ? $stock->product : $stock;
        if ($product === null) {
            return;
        }

        $actor = Auth::user();
        $notification = new LowStock(
            $product->id,
            $stock instanceof ProductVariant ? $product->name.' · '.$stock->name : $product->name,
            $stock->sku,
            (int) $after,
            $threshold,
            $actor?->name,
        );

        AdminNotifier::afterCommit(fn () => AdminNotifier::toPermissionHolders($notification, $actor?->getAuthIdentifier()));
    }

    /** True when stock drops into the warning range, or runs out while already in it. */
    public static function becameLow(?int $before, ?int $after, int $threshold): bool
    {
        if ($after === null || $after > $threshold) {
            return false;
        }

        if ($before === null) {
            return true;
        }

        return $after < $before && ($before > $threshold || $after === 0);
    }
}
