<?php

namespace App\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

class QuoteCart
{
    public static function key(int $productId, ?int $variantId): int|string
    {
        return $variantId === null ? $productId : "{$productId}:{$variantId}";
    }

    public static function lines(array $cart, bool $lock = false): Collection
    {
        $keys = collect(array_keys($cart))->mapWithKeys(function (int|string $key): array {
            [$productId, $variantId] = array_pad(explode(':', (string) $key, 2), 2, null);

            return [$key => [(int) $productId, $variantId === null ? null : (int) $variantId]];
        });

        // Product editing locks the parent before writing its variants.
        $products = Product::published()->whereKey($keys->pluck(0)->unique()->values()->all())
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()->keyBy('id');
        $variantIds = $keys->pluck(1)->filter()->unique()->values();
        $variants = $variantIds->isEmpty() ? collect() : ProductVariant::query()
            ->whereKey($variantIds->all())->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()->keyBy('id');

        return $keys->sortBy(fn (array $ids): int => $ids[0])->map(function (array $ids, int|string $key) use ($cart, $products, $variants): ?array {
            [$productId, $variantId] = $ids;
            $product = $products->get($productId);
            $variant = $variants->get($variantId);

            if (! $product || ($product->variants_enabled
                ? (! $variant || (int) $variant->product_id !== $productId)
                : $variantId !== null)) {
                return null;
            }

            return [
                'product' => $product,
                'variant' => $variant,
                'quantity' => $cart[$key],
                'price' => $variant ? $variant->price_vnd : $product->price_vnd,
                'sku' => $variant ? $variant->sku : $product->sku,
                'stock_label' => $product->show_stock ? ($variant ?? $product)->quoteStockLabel($cart[$key]) : null,
            ];
        })->filter();
    }
}
