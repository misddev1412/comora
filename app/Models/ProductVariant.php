<?php

namespace App\Models;

use App\Models\Concerns\RefreshesNavigationBadges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    use RefreshesNavigationBadges;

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

    public function stockLabel(): string
    {
        return match ($this->stock_quantity) {
            null => 'Cần xác nhận tồn kho',
            0 => 'Hết hàng',
            default => 'Còn '.number_format($this->stock_quantity, 0, ',', '.'),
        };
    }

    public function availabilityLabel(): string
    {
        return $this->stock_quantity > 0 ? 'Còn hàng' : $this->stockLabel();
    }

    public function quoteStockLabel(int $quantity): string
    {
        if ($this->stock_quantity > 0 && $this->stock_quantity < $quantity) {
            return $this->stockLabel().' · Cần xác nhận thêm '.($quantity - $this->stock_quantity);
        }

        return $this->stockLabel();
    }

    protected static function navigationBadgeColumns(): array
    {
        return ['stock_quantity', 'product_id'];
    }
}
