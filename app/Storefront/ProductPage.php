<?php

namespace App\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\EditorialHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProductPage
{
    public function __construct(private Storefront $storefront, private EditorialHtml $editorial) {}

    public function view(Product $product, Collection $variants, mixed $requestedVariant = null, ?string $canonical = null): View
    {
        $selectedVariant = $variants->first(fn (ProductVariant $variant): bool => (string) $variant->id === $requestedVariant
            || $variant->id === $requestedVariant)
            ?? $variants->first(fn (ProductVariant $variant): bool => $variant->stock_quantity > 0)
            ?? $variants->firstWhere('stock_quantity', '===', null)
            ?? $variants->first();
        $description = $product->seo_description ?: ($product->summary ?: ($product->description ?: $product->name.' – tra cứu thông tin và gửi yêu cầu báo giá tại MGA Forklift.'));
        $image = $product->imageUrl();
        $preview = $canonical === null;

        return $this->storefront->view('product', [
            'title' => $product->seo_title ?: $product->name.' | '.$this->storefront->option('name', 'MGA Forklift'),
            'description' => Str::limit(strip_tags($description), 155),
            'canonical' => $canonical,
            'image' => $image,
            'product' => $product,
            'variants' => $variants,
            'selectedVariant' => $selectedVariant,
            'productBody' => $product->description_html ? $this->editorial->clean($product->description_html) : null,
            'productPreview' => $preview,
            'noindex' => $preview,
            'structuredData' => $preview ? null : array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $product->name,
                'url' => $canonical,
                'description' => $description,
                'category' => $product->category->name,
                'image' => $image,
                'sku' => $product->sku,
                'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
                'offers' => $product->variants_enabled || $product->price_vnd === null ? null : [
                    '@type' => 'Offer',
                    'url' => $canonical,
                    'price' => $product->price_vnd,
                    'priceCurrency' => 'VND',
                ],
            ], fn ($value) => $value !== null),
        ]);
    }
}
