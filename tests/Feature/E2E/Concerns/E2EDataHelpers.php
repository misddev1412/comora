<?php

namespace Tests\Feature\E2E\Concerns;

use App\Filament\Resources\OrderResource;
use App\Models\AdminTheme;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\MediaFile;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

trait E2EDataHelpers
{
    private static int $e2eSequence = 0;

    protected function nextE2ESequence(): int
    {
        return ++self::$e2eSequence;
    }

    protected function uniqueSlug(string $prefix = 'e2e'): string
    {
        return Str::slug($prefix).'-'.$this->nextE2ESequence().'-'.strtolower(Str::random(6));
    }

    protected function uniqueSku(string $prefix = 'SKU'): string
    {
        return strtoupper($prefix).'-'.$this->nextE2ESequence().'-'.strtoupper(Str::random(5));
    }

    protected function uniqueOrderNumber(string $prefix = 'DH'): string
    {
        return strtoupper($prefix).'-'.now()->format('Ymd').'-'.str_pad((string) $this->nextE2ESequence(), 4, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(3));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createAdminUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'is_admin' => true,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createNonAdminUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'is_admin' => false,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function actingAsAdmin(array $attributes = []): User
    {
        $admin = $this->createAdminUser($attributes);
        $this->actingAs($admin);

        return $admin;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createCategory(array $attributes = []): Category
    {
        $seq = $this->nextE2ESequence();

        return Category::create(array_merge([
            'name' => "Danh mục E2E {$seq}",
            'slug' => $this->uniqueSlug('danh-muc'),
            'show_on_home' => false,
            'show_in_sidebar' => true,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createBrand(array $attributes = []): Brand
    {
        $seq = $this->nextE2ESequence();

        return Brand::create(array_merge([
            'name' => "Thương hiệu E2E {$seq} ".Str::random(4),
            'is_partner' => false,
        ], $attributes));
    }

    protected function createForkliftModel(Brand $brand, ?string $code = null): ForkliftModel
    {
        $seq = $this->nextE2ESequence();

        return ForkliftModel::create([
            'brand_id' => $brand->id,
            'code' => $code ?? "MODEL-{$seq}-".strtoupper(Str::random(4)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createProduct(Category $category, array $attributes = []): Product
    {
        $seq = $this->nextE2ESequence();

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => "Phụ tùng xe nâng E2E {$seq}",
            'slug' => $this->uniqueSlug('phu-tung'),
            'sku' => $this->uniqueSku('PT'),
            'price_vnd' => 450000,
            'stock_quantity' => 10,
            'is_published' => true,
            'is_featured' => false,
            'variants_enabled' => false,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createProductVariant(Product $product, array $attributes = []): ProductVariant
    {
        $seq = $this->nextE2ESequence();

        return $product->variants()->create(array_merge([
            'name' => "Biến thể {$seq}",
            'sku' => $this->uniqueSku('VAR'),
            'price_vnd' => 300000,
            'stock_quantity' => 5,
            'sort_order' => $seq,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    protected function createQuoteRequest(array $attributes = [], array $items = []): QuoteRequest
    {
        $seq = $this->nextE2ESequence();

        $quote = QuoteRequest::create(array_merge([
            'reference' => (string) Str::ulid(),
            'customer_name' => "Công ty Vận tải E2E {$seq}",
            'phone' => '090'.str_pad((string) ($seq % 10000000), 7, '0', STR_PAD_LEFT),
            'email' => "khach{$seq}@example.test",
            'address' => "KCN Tân Bình, TP.HCM #{$seq}",
            'topic' => 'parts',
            'subject' => "Yêu cầu báo giá phụ tùng #{$seq}",
            'message' => 'Cần báo giá gấp giao trong tuần.',
            'status' => 'new',
        ], $attributes));

        foreach ($items as $item) {
            $quote->items()->create(array_merge([
                'product_name' => "Lọc dầu thủy lực #{$seq}",
                'sku' => $this->uniqueSku('QIT'),
                'quantity' => 2,
                'price_vnd' => 250000,
            ], $item));
        }

        return $quote->fresh('items');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    protected function createOrder(array $attributes = [], array $items = []): Order
    {
        $seq = $this->nextE2ESequence();

        $order = Order::create(array_merge([
            'number' => $this->uniqueOrderNumber('DH'),
            'customer_name' => "Khách hàng B2B {$seq}",
            'email' => "order{$seq}@example.test",
            'phone' => '091'.str_pad((string) ($seq % 10000000), 7, '0', STR_PAD_LEFT),
            'shipping_address' => "Kho số {$seq}, Bình Dương",
            'notes' => 'Giao giờ hành chính',
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal_vnd' => 1000000,
            'discount_vnd' => 0,
            'shipping_vnd' => 50000,
            'tax_vnd' => 0,
            'total_vnd' => 1050000,
            'paid_vnd' => 0,
            'ordered_at' => now(),
        ], $attributes));

        foreach ($items as $item) {
            $qty = (int) ($item['quantity'] ?? 1);
            $unitPrice = (float) ($item['unit_price_vnd'] ?? 500000);

            $order->items()->create(array_merge([
                'product_name' => "Bơm thủy lực #{$seq}",
                'sku' => $this->uniqueSku('OIT'),
                'quantity' => $qty,
                'unit_price_vnd' => $unitPrice,
                'total_vnd' => $item['total_vnd'] ?? ($qty * $unitPrice),
            ], $item));
        }

        return $order->fresh('items');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createArticle(array $attributes = []): Article
    {
        $seq = $this->nextE2ESequence();

        return Article::create(array_merge([
            'title' => "Hướng dẫn bảo trì xe nâng E2E {$seq}",
            'slug' => $this->uniqueSlug('bai-viet'),
            'summary' => 'Tóm tắt kỹ thuật bảo trì định kỳ.',
            'body' => '<p>Nội dung chi tiết hướng dẫn bảo trì hệ thống thủy lực xe nâng.</p>',
            'published_at' => now()->subHour(),
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createMediaFile(User $owner, array $attributes = []): MediaFile
    {
        $seq = $this->nextE2ESequence();

        return $owner->mediaFiles()->create(array_merge([
            'object_key' => "uploads/e2e-{$seq}-".Str::random(8).'.png',
            'original_name' => "anh-san-pham-{$seq}.png",
            'mime_type' => 'image/png',
            'size' => 128000,
            'is_public' => true,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createAdminTheme(array $attributes = []): AdminTheme
    {
        $seq = $this->nextE2ESequence();

        if (($attributes['is_active'] ?? false) === true) {
            AdminTheme::query()->where('is_active', true)->update(['is_active' => false]);
        }

        return AdminTheme::create(array_merge([
            'name' => "Giao diện E2E {$seq} ".Str::random(4),
            'settings' => [
                'brand' => 'Comora E2E Admin',
                'logo' => null,
                'accent' => '#0f766e',
                'sidebar' => '#0f172a',
                'canvas' => '#f8fafc',
                'radius' => 'soft',
            ],
            'is_active' => false,
        ], $attributes));
    }

    /**
     * Create an order via OrderResource, supporting either a dedicated CreateOrder page or a modal CreateAction on ListOrders.
     *
     * @param  array<string, mixed>  $data
     */
    protected function createOrderViaResource(array $data): void
    {
        $pages = OrderResource::getPages();

        if (isset($pages['create'])) {
            Livewire::test($pages['create']->getPage())
                ->fillForm($data)
                ->call('create')
                ->assertHasNoFormErrors();
        } else {
            Livewire::test($pages['index']->getPage())
                ->callAction('create', $data)
                ->assertHasNoActionErrors();
        }
    }

    /**
     * Update an order via OrderResource, supporting either a dedicated EditOrder page or a modal EditAction on ListOrders.
     *
     * @param  array<string, mixed>  $data
     */
    protected function editOrderViaResource(Order $order, array $data): void
    {
        $pages = OrderResource::getPages();

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $order->getRouteKey()])
                ->fillForm($data)
                ->call('save')
                ->assertHasNoFormErrors();
        } else {
            Livewire::test($pages['index']->getPage())
                ->callTableAction('edit', $order, $data)
                ->assertHasNoTableActionErrors();
        }
    }

    /**
     * Submit invalid order edit data via OrderResource and assert form/table-action errors cleanly.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int|string, mixed>  $expectedErrors
     */
    protected function assertOrderEditHasErrors(Order $order, array $data, array $expectedErrors): void
    {
        $pages = OrderResource::getPages();

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $order->getRouteKey()])
                ->fillForm($data)
                ->call('save')
                ->assertHasFormErrors($expectedErrors);
        } else {
            Livewire::test($pages['index']->getPage())
                ->callTableAction('edit', $order, $data)
                ->assertHasTableActionErrors($expectedErrors);
        }
    }

    protected function enableFakeS3Storage(): void
    {
        config([
            'filesystems.disks.s3.key' => 'e2e-test-key',
            'filesystems.disks.s3.secret' => 'e2e-test-secret',
            'filesystems.disks.s3.bucket' => 'e2e-test-bucket',
            'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
            'filesystems.disks.s3.url' => 'https://media.example.test',
        ]);

        Storage::fake('s3');
    }

    protected function disableS3Storage(): void
    {
        config([
            'filesystems.disks.s3.key' => null,
            'filesystems.disks.s3.secret' => null,
            'filesystems.disks.s3.bucket' => null,
            'filesystems.disks.s3.endpoint' => null,
            'filesystems.disks.s3.url' => null,
        ]);
    }
}
