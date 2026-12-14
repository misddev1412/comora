<?php

namespace App\Storefront;

use App\Models\Product;
use Illuminate\Support\Collection;

class ForkliftCatalog
{
    public function products(): Collection
    {
        $priority = array_flip(config('forklift.first'));

        return Product::published()
            ->with(['category.parent', 'brand', 'forkliftModels.brand'])
            ->orderByDesc('is_featured')->orderBy('id')->limit(72)->get()
            ->map(fn (Product $product) => $this->card($product) + [
                'recordId' => $product->getKey(),
                'add' => $product->variants_enabled ? null : route('quote.add', $product->slug),
                'search' => collect([$product->sku, $product->brand?->name])
                    ->merge($product->forkliftModels->map(fn ($model) => $model->brand->name.' '.$model->code))->filter()->join(' '),
            ])
            ->sortBy(fn (array $product) => $priority[$product['id']] ?? 99)
            ->values();
    }

    public function card(Product $product): array
    {
        $category = $product->category;
        $slug = ($category->parent ?? $category)->slug;
        $categoryIndex = array_search($slug, config('forklift.category_slugs'), true);
        [$id, $group] = config('forklift.reference_products')[$product->slug] ?? [
            'product-'.$product->id,
            $categoryIndex === false ? 0 : $categoryIndex + 1,
        ];

        return [
            'id' => (string) $id,
            'name' => $product->name,
            'url' => route('products.show', $product->slug),
            'image' => $product->imageUrl(),
            'group' => $group,
            'category' => $category->name,
            'price' => $product->price_vnd,
            'priceLabel' => $product->priceLabel(),
        ];
    }
}
