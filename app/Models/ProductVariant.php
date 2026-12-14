<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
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

    public function priceLabel(): string
    {
        return Product::formatPrice($this->price_vnd);
    }

    public function stockLabel(): string
    {
        return match ($this->stock_quantity) {
            null => 'Liên hệ kiểm tra',
            0 => 'Hết hàng',
            default => number_format($this->stock_quantity, 0, ',', '.'),
        };
    }
}
