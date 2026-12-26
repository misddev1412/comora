<?php

namespace App\Models\Concerns;

/** Vietnamese labels for a model with a nullable stock_quantity. */
trait DescribesStock
{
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
}
