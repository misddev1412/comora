<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['product_id', 'product_name', 'variant_id', 'variant_name', 'sku', 'quantity_before', 'quantity_after', 'reason', 'actor_id', 'actor_name'])]
class StockAdjustment extends Model
{
    public const UPDATED_AT = null;

    public static function record(Product $product, Product|ProductVariant $stock, ?int $before, string $reason, User $actor): void
    {
        $variant = $stock instanceof ProductVariant ? $stock : null;

        self::create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'variant_id' => $variant?->id,
            'variant_name' => $variant?->name,
            'sku' => $stock->sku,
            'quantity_before' => $before,
            'quantity_after' => $stock->stock_quantity,
            'reason' => $reason,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
        ]);
    }
}
