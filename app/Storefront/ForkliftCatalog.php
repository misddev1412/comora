<?php

namespace App\Storefront;

use App\Models\Product;
use Illuminate\Support\Collection;

class ForkliftCatalog
{
    public function homeRows(): array
    {
        $products = Product::published()->withVariantAvailability()->with('category.parent');

        return [
            'latest' => (clone $products)->orderByDesc('id')->limit(4)->get()->map($this->card(...)),
            'featured' => $products->where('is_featured', true)->orderBy('id')->limit(4)->get()->map($this->card(...)),
        ];
    }

    public function products(): Collection
    {
        $priority = array_flip(config('forklift.first'));

        return Product::published()
            ->withVariantAvailability()
            ->with(['category.parent', 'brand', 'forkliftModels.brand'])
            ->orderByDesc('is_featured')->orderBy('id')->limit(72)->get()
            ->map(fn (Product $product) => $this->card($product) + [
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
            'recordId' => $product->getKey(),
            'id' => (string) $id,
            'name' => $product->name,
            'sku' => $product->sku,
            'url' => route('products.show', $product->slug),
            'image' => $product->imageUrl(),
            'group' => $group,
            'category' => $category->name,
            'price' => $product->variants_enabled ? null : $product->price_vnd,
            'priceLabel' => $product->priceLabel(),
            'availabilityLabel' => $product->variantAvailabilityLabel(),
        ];
    }
}
