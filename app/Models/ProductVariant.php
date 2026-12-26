<?php

namespace App\Models;

use App\Models\Concerns\DescribesStock;
use App\Models\Concerns\RefreshesNavigationBadges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    use DescribesStock, RefreshesNavigationBadges;

    protected $fillable = ['name', 'sku', 'price_vnd', 'stock_quantity', 'sort_order', 'option_values', 'combination_key'];

    protected function casts(): array
    {
        return [
            'price_vnd' => 'integer',
            'stock_quantity' => 'integer',
            'sort_order' => 'integer',
            'option_values' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function priceLabel(): string
    {
        return Product::formatPrice($this->price_vnd);
    }

    protected static function navigationBadgeColumns(): array
    {
        return ['stock_quantity', 'product_id'];
    }
}
