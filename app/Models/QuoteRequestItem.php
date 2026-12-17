<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteRequestItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'product_variant_id', 'product_name', 'variant_name', 'sku', 'quantity', 'price_vnd'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'price_vnd' => 'integer'];
    }

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
