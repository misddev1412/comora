<?php

namespace App\Inventory;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Read-only row per stocked item: a simple product, or one variant of a configurable product. */
class StockItem extends Model
{
    public const STATUSES = [
        'in_stock' => 'Còn hàng',
        'low' => 'Sắp hết',
        'out' => 'Hết hàng',
        'untracked' => 'Chưa kiểm kê',
    ];

    protected $table = 'stock_items';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'variant_id' => 'integer', 'stock_quantity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(fn () => throw new LogicException('Stock items are read-only; use AdjustStock.'));
        static::deleting(fn () => throw new LogicException('Stock items are read-only.'));
    }

    /** Every query, including a refresh of one row, reads from products and variants. */
    public function newModelQuery(): Builder
    {
        $products = Product::query()->toBase()->where('variants_enabled', false)
            ->selectRaw("'p' || id AS id, id AS product_id, NULL::bigint AS variant_id, name AS product_name, NULL::varchar AS variant_name, sku, stock_quantity");
        $variants = ProductVariant::query()->toBase()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.variants_enabled', true)
            ->selectRaw("'v' || product_variants.id, products.id, product_variants.id, products.name, product_variants.name, product_variants.sku, product_variants.stock_quantity");

        return parent::newModelQuery()->fromSub($products->unionAll($variants), $this->getTable());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function scopeStatus(Builder $query, string $status, int $threshold): Builder
    {
        return match ($status) {
            'in_stock' => $query->where('stock_quantity', '>', $threshold),
            'low' => $query->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', $threshold),
            'out' => $query->where('stock_quantity', 0),
            'untracked' => $query->whereNull('stock_quantity'),
            default => $query,
        };
    }

    public function status(int $threshold): string
    {
        return match (true) {
            $this->stock_quantity === null => 'untracked',
            $this->stock_quantity === 0 => 'out',
            $this->stock_quantity <= $threshold => 'low',
            default => 'in_stock',
        };
    }
}
