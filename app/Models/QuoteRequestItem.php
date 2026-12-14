<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteRequestItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'product_variant_id', 'product_name', 'variant_name', 'sku', 'quantity', 'price_vnd'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'price_vnd' => 'integer'];
    }
}
