<?php

namespace App\Models;

use App\Media\MediaStorage;
use App\Models\Concerns\DescribesStock;
use App\Models\Concerns\RefreshesNavigationBadges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use DescribesStock, RefreshesNavigationBadges;

    protected $fillable = [
        'category_id', 'brand_id', 'name', 'slug', 'sku', 'description', 'specifications',
        'image_path', 'price_vnd', 'is_published', 'is_featured', 'show_stock', 'legacy_id', 'description_html',
        'summary', 'gallery', 'stock_quantity', 'compare_at_price_vnd', 'seo_title', 'seo_description',
        'variants_enabled', 'variant_axes', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'gallery' => 'array',
            'stock_quantity' => 'integer',
            'compare_at_price_vnd' => 'integer',
            'price_vnd' => 'integer',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'show_stock' => 'boolean',
            'variants_enabled' => 'boolean',
            'variant_axes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Products with variants have always shown availability; other products opt in.
        static::creating(function (self $product): void {
            $product->show_stock ??= (bool) $product->variants_enabled;
        });
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where(fn (Builder $products): Builder => $products
            ->where(fn (Builder $simple): Builder => $simple->where('variants_enabled', false)->where('stock_quantity', '>', 0))
            ->orWhere(fn (Builder $configurable): Builder => $configurable->where('variants_enabled', true)
                ->whereHas('variants', fn (Builder $variants): Builder => $variants->where('stock_quantity', '>', 0))));
    }

    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->where(fn (Builder $products): Builder => $products
            ->where(fn (Builder $simple): Builder => $simple->where('variants_enabled', false)->where('stock_quantity', 0))
            ->orWhere(fn (Builder $configurable): Builder => $configurable->where('variants_enabled', true)
                ->has('variants')
                ->whereDoesntHave('variants', fn (Builder $variants): Builder => $variants
                    ->where(fn (Builder $stock): Builder => $stock->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0)))));
    }

    public function scopeStockNeedsConfirmation(Builder $query): Builder
    {
        return $query->where(fn (Builder $products): Builder => $products
            ->where(fn (Builder $simple): Builder => $simple->where('variants_enabled', false)->whereNull('stock_quantity'))
            ->orWhere(fn (Builder $configurable): Builder => $configurable->where('variants_enabled', true)
                ->whereDoesntHave('variants', fn (Builder $variants): Builder => $variants->where('stock_quantity', '>', 0))
                ->where(fn (Builder $unknown): Builder => $unknown->doesntHave('variants')
                    ->orWhereHas('variants', fn (Builder $variants): Builder => $variants->whereNull('stock_quantity')))));
    }

    public function scopeWithVariantAvailability(Builder $query): Builder
    {
        return $query->withCount([
            'variants',
            'variants as available_variants_count' => fn (Builder $variants) => $variants->where('stock_quantity', '>', 0),
            'variants as unconfirmed_variants_count' => fn (Builder $variants) => $variants->whereNull('stock_quantity'),
        ]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function syncAdditionalCategories(array $selected): void
    {
        $this->additionalCategories()->sync(array_diff($selected, [$this->category_id]));
    }

    public function additionalCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function forkliftModels(): BelongsToMany
    {
        return $this->belongsToMany(ForkliftModel::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function imageUrl(): ?string
    {
        if (blank($this->image_path)) {
            return null;
        }

        return str_starts_with($this->image_path, 'https://')
            ? $this->image_path
            : asset(ltrim($this->image_path, '/'));
    }

    public function galleryUrls(): array
    {
        return collect($this->gallery ?? [])->filter(fn (string $path) => parse_url($path, PHP_URL_HOST) !== 'cdn.captreonuisam.com')
            ->map(fn (string $path) => asset($path))
            ->reject(fn (string $url) => $url === $this->imageUrl())
            ->values()->all();
    }

    public function galleryMedia(): array
    {
        return array_map(fn (string $url): array => [
            'url' => $url,
            'is_video' => MediaStorage::isVideoUrl($url),
        ], $this->galleryUrls());
    }

    public function priceLabel(): string
    {
        return $this->variants_enabled ? 'Xem giá theo biến thể' : static::formatPrice($this->price_vnd);
    }

    /** Stock text for customers, or null when this product keeps its stock private. */
    public function storefrontStockLabel(): ?string
    {
        if (! $this->show_stock) {
            return null;
        }

        return $this->variants_enabled ? $this->variantAvailabilityLabel() : $this->stockLabel();
    }

    public function variantAvailabilityLabel(): ?string
    {
        if (! $this->variants_enabled) {
            return null;
        }

        return match (true) {
            $this->variants_count === 0 => 'Chưa có biến thể',
            $this->available_variants_count > 0 => 'Có biến thể còn hàng',
            $this->unconfirmed_variants_count > 0 => 'Tồn kho cần xác nhận',
            default => 'Hết hàng',
        };
    }

    public static function formatPrice(?int $price): string
    {
        return $price === null ? 'Liên hệ báo giá' : number_format($price, 0, ',', '.').' ₫';
    }

    protected static function navigationBadgeColumns(): array
    {
        return ['stock_quantity', 'variants_enabled'];
    }
}
