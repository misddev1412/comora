<?php

namespace App\Filament\Forms;

use App\Media\MediaStorage;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Storefront\ProductPage;
use Illuminate\Support\Arr;

class ProductPreview
{
    public function __construct(private ProductPage $page) {}

    public function render(array $draft, ?Product $record): string
    {
        $product = new Product;
        foreach (['name', 'sku', 'summary', 'description_html', 'seo_title', 'seo_description'] as $field) {
            $product->{$field} = $this->text($draft[$field] ?? null);
        }
        foreach (['price_vnd', 'compare_at_price_vnd', 'stock_quantity'] as $field) {
            $product->{$field} = $this->number($draft[$field] ?? null);
        }

        $product->name ??= 'Sản phẩm chưa đặt tên';
        $product->description = $record?->description;
        $product->variants_enabled = (bool) ($draft['variants_enabled'] ?? false);
        $product->show_stock = (bool) ($draft['show_stock'] ?? false);
        $cover = $this->mediaUrl($draft['image_path'] ?? null);
        $product->image_path = $cover && ! MediaStorage::isVideoUrl($cover) ? $cover : null;
        $product->gallery = collect(Arr::wrap($draft['gallery'] ?? null))
            ->map(fn ($item) => $this->mediaUrl(is_array($item) ? ($item['url'] ?? null) : $item))
            ->filter()->values()->all();

        $product->specifications = collect($draft['specifications'] ?? [])
            ->map(fn ($value) => $this->text($value) ?? '')
            ->all();

        $categoryId = $this->number($draft['category_id'] ?? null);
        $brandId = $this->number($draft['brand_id'] ?? null);
        $modelIds = collect(Arr::wrap($draft['forkliftModels'] ?? null))->map($this->number(...))->filter()->all();
        $product->setRelation('category', $categoryId === null ? null : Category::find($categoryId));
        $product->setRelation('brand', $brandId === null ? null : Brand::find($brandId));
        $product->setRelation('forkliftModels', ForkliftModel::with('brand')->findMany($modelIds));

        $variants = collect();
        if ($product->variants_enabled) {
            foreach (Arr::wrap($draft['variants'] ?? null) as $row) {
                if (! is_array($row) || ($name = $this->text($row['name'] ?? null)) === null) {
                    continue;
                }

                $variant = new ProductVariant([
                    'name' => $name,
                    'sku' => $this->text($row['sku'] ?? null),
                    'price_vnd' => $this->number($row['price_vnd'] ?? null),
                    'stock_quantity' => $this->number($row['stock_quantity'] ?? null),
                ]);
                $variant->id = $variants->count() + 1;
                $variants->push($variant);
            }
        }

        return $this->page->view($product, $variants)->render();
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) && filled(trim((string) $value)) ? trim((string) $value) : null;
    }

    private function number(mixed $value): ?int
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 0
            ? (int) $value
            : null;
    }

    private function mediaUrl(mixed $value): ?string
    {
        return is_string($value) && preg_match('~^(?:https://[^\s]+|/catalog/[a-zA-Z0-9._-]+)$~iD', $value)
            ? $value
            : null;
    }
}
