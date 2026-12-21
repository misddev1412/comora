<?php

namespace Tests\Feature;

use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\PaymentReconciliation;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\BrandResource;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\ForkliftModelResource;
use App\Filament\Resources\MediaFileResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\MediaFile;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AdminTestCase;

class AdminPerformanceTest extends AdminTestCase
{
    use DatabaseTransactions;

    private const ROWS = 30;

    /**
     * Query budgets for a full page render with ~30 rows and their relations,
     * navigation badges computed (cache miss). Lists are paginated, so a
     * per-row query would exceed these budgets.
     *
     * @return array<string, array{string, array<string, int>}>
     */
    public static function roles(): array
    {
        $lists = ['categories' => 11, 'brands' => 10, 'forklift-models' => 11, 'media' => 10];

        return [
            'administrator' => ['admin', ['dashboard' => 16, 'orders' => 10, 'quotes' => 11, 'products' => 15, 'articles' => 10, 'reconciliation' => 11, ...$lists]],
            'sales' => ['sales', ['dashboard' => 8, 'orders' => 11, 'quotes' => 12]],
            'warehouse' => ['warehouse', ['dashboard' => 8, 'orders' => 11, 'products' => 15, ...$lists]],
            'accounting' => ['accounting', ['dashboard' => 8, 'orders' => 11, 'reconciliation' => 12]],
        ];
    }

    #[DataProvider('roles')]
    public function test_list_pages_and_dashboard_stay_within_their_query_budget(string $role, array $budgets): void
    {
        $user = $this->actor($role);
        $this->seedCatalogAndOperations($user);

        $urls = [
            'dashboard' => OperationsDashboard::getUrl(),
            'orders' => OrderResource::getUrl(),
            'quotes' => QuoteRequestResource::getUrl(),
            'products' => ProductResource::getUrl(),
            'articles' => ArticleResource::getUrl(),
            'reconciliation' => PaymentReconciliation::getUrl(),
            'categories' => CategoryResource::getUrl(),
            'brands' => BrandResource::getUrl(),
            'forklift-models' => ForkliftModelResource::getUrl(),
            'media' => MediaFileResource::getUrl(),
        ];

        foreach ($budgets as $page => $budget) {
            $queries = $this->queriesDuring(fn () => $this->get($urls[$page])->assertOk());

            $this->assertLessThanOrEqual($budget, count($queries), "{$role} {$page}: ".count($queries)." queries\n".implode("\n", $queries));
        }
    }

    public function test_dashboard_aggregates_its_metrics_in_few_queries_and_keeps_the_figures(): void
    {
        $this->actor('admin');
        $this->seedCatalogAndOperations();
        Order::query()->first()->update(['payment_status' => 'paid', 'paid_vnd' => 1_234_000]);

        $page = new OperationsDashboard;
        $data = (fn (): array => $this->getViewData())->call($page);

        $this->assertSame(QuoteRequest::where('status', 'new')->count(), $data['newQuotes']);
        $this->assertSame(QuoteRequest::count(), $data['quoteCount']);
        $this->assertSame(Order::where('status', 'pending')->count(), $data['pendingOrders']);
        $this->assertSame(Order::count(), $data['orderCount']);
        $this->assertSame((float) Order::whereIn('payment_status', ['paid', 'partially_paid'])->whereNotIn('status', ['cancelled', 'refunded'])->sum('paid_vnd'), $data['paidRevenue']);
        $this->assertSame(Product::published()->count(), $data['publishedParts']);
        $this->assertSame(Product::where('is_published', false)->count(), $data['draftParts']);
        $this->assertSame(Product::outOfStock()->count(), $data['outOfStockCount']);
        $this->assertSame(Article::published()->count(), $data['publishedArticles']);
        $this->assertCount(30, $data['trendDays']);
        $this->assertSame(Order::where('ordered_at', '>=', now()->startOfDay()->subDay())->count() > 0, array_sum(array_column($data['trendDays'], 'orders')) > 0);
        $this->assertTrue($data['recentProducts']->every->relationLoaded('category'));
        $this->assertTrue($data['outOfStockProducts']->every->relationLoaded('category'));
    }

    public function test_navigation_badges_follow_permissions(): void
    {
        config(['admin-notifications.low_stock_threshold' => 5]);
        $this->seedCatalogAndOperations();
        $pending = (string) Order::where('status', 'pending')->count();
        $toFulfill = (string) Order::whereIn('status', ['confirmed', 'processing'])->count();
        $newQuotes = (string) QuoteRequest::where('status', 'new')->count();
        $lowStock = Product::query()->where(fn ($query) => $query
            ->where(fn ($simple) => $simple->where('variants_enabled', false)->whereNotNull('stock_quantity')->where('stock_quantity', '<=', 5))
            ->orWhere(fn ($configurable) => $configurable->where('variants_enabled', true)
                ->whereHas('variants', fn ($variants) => $variants->whereNotNull('stock_quantity')->where('stock_quantity', '<=', 5))))
            ->count();
        $this->assertGreaterThan(0, $lowStock);

        $this->actor('admin');
        $this->assertSame($pending, OrderResource::getNavigationBadge());
        $this->assertSame('warning', OrderResource::getNavigationBadgeColor());
        $this->assertSame('Đơn hàng chờ xác nhận', OrderResource::getNavigationBadgeTooltip());
        $this->assertSame($newQuotes, QuoteRequestResource::getNavigationBadge());
        $this->assertSame((string) $lowStock, ProductResource::getNavigationBadge());
        $this->assertSame('danger', ProductResource::getNavigationBadgeColor());
        $this->assertStringContainsString('≤ 5', ProductResource::getNavigationBadgeTooltip());

        $this->actor('warehouse');
        $this->assertSame($toFulfill, OrderResource::getNavigationBadge());
        $this->assertSame('info', OrderResource::getNavigationBadgeColor());
        $this->assertSame((string) $lowStock, ProductResource::getNavigationBadge());
        $this->assertNull(QuoteRequestResource::getNavigationBadge());
        $this->assertNull(QuoteRequestResource::getNavigationBadgeTooltip());

        $this->actor('sales');
        $this->assertSame($pending, OrderResource::getNavigationBadge());
        $this->assertSame($newQuotes, QuoteRequestResource::getNavigationBadge());
        $this->assertNull(ProductResource::getNavigationBadge());
        $this->assertNull(ProductResource::getNavigationBadgeTooltip());

        $this->actor('accounting');
        $this->assertSame($pending, OrderResource::getNavigationBadge());
        $this->assertNull(QuoteRequestResource::getNavigationBadge());
        $this->assertNull(ProductResource::getNavigationBadge());

        $this->actingAs(User::factory()->create());
        $this->assertNull(OrderResource::getNavigationBadge());
    }

    public function test_navigation_badges_are_cached_and_refreshed_when_records_change(): void
    {
        $this->actor('admin');
        $this->seedCatalogAndOperations();
        $newQuotes = QuoteRequest::where('status', 'new')->count();
        $pending = Order::where('status', 'pending')->count();

        $this->assertSame((string) $newQuotes, QuoteRequestResource::getNavigationBadge());
        $this->assertCount(0, $this->queriesDuring(function (): void {
            QuoteRequestResource::getNavigationBadge();
            OrderResource::getNavigationBadge();
            ProductResource::getNavigationBadge();
        }), 'Badge counts are read from the cache.');

        $quote = $this->quote('new');
        $this->assertSame((string) ($newQuotes + 1), QuoteRequestResource::getNavigationBadge());
        $quote->update(['status' => 'contacted']);
        $this->assertSame((string) $newQuotes, QuoteRequestResource::getNavigationBadge());

        $order = $this->order('pending');
        $this->assertSame((string) ($pending + 1), OrderResource::getNavigationBadge());
        $order->update(['status' => 'confirmed']);
        $this->assertSame($pending === 0 ? null : (string) $pending, OrderResource::getNavigationBadge());

        $product = Product::create($this->productAttributes(Category::query()->first(), null, ['stock_quantity' => 100]));
        $lowStock = (int) ProductResource::getNavigationBadge();
        $product->decrement('stock_quantity', 99);
        $this->assertSame((string) ($lowStock + 1), ProductResource::getNavigationBadge());
    }

    public function test_global_search_is_scoped_to_permissions_and_returns_details(): void
    {
        $marker = 'Tìmkiếm'.Str::random(6);
        $category = Category::create(['name' => 'Danh mục '.$marker, 'slug' => Str::slug($marker).'-'.Str::random(5)]);
        $product = Product::create($this->productAttributes($category, null, ['name' => 'Bánh xe '.$marker, 'sku' => 'SKU-'.$marker, 'stock_quantity' => 3]));
        $order = Order::create([
            'number' => 'DH-'.$marker, 'customer_name' => 'Khách '.$marker, 'phone' => '0977'.random_int(100000, 999999), 'status' => 'pending',
            'subtotal_vnd' => 2_500_000, 'total_vnd' => 2_500_000, 'ordered_at' => now(),
        ]);
        $quote = QuoteRequest::create([
            'reference' => Str::ulid(), 'customer_name' => 'Khách '.$marker, 'phone' => '0966'.random_int(100000, 999999),
            'email' => strtolower($marker).'@example.test', 'topic' => 'parts', 'status' => 'new',
        ]);

        $this->actor('admin');
        $results = $this->globalSearch($marker);
        $this->assertSame(['Yêu cầu báo giá', 'Đơn hàng', 'Sản phẩm', 'Danh mục'], array_values(array_intersect(
            ['Yêu cầu báo giá', 'Đơn hàng', 'Sản phẩm', 'Danh mục'],
            array_keys($results),
        )));

        $orderResult = $results['Đơn hàng'][0];
        $this->assertSame($order->number, $orderResult->title);
        $this->assertSame('2.500.000 ₫', $orderResult->details['Tổng tiền']);
        $this->assertSame($order->phone, $orderResult->details['Điện thoại']);
        $this->assertStringContainsString('tableAction=edit', $orderResult->url);
        $this->assertCount(1, OrderResource::getGlobalSearchResults($order->phone));

        $quoteResult = $results['Yêu cầu báo giá'][0];
        $this->assertSame($quote->customer_name, $quoteResult->title);
        $this->assertSame('Mới', $quoteResult->details['Trạng thái']);
        $this->assertStringContainsString('tableActionRecord='.$quote->id, $quoteResult->url);
        $this->assertCount(1, QuoteRequestResource::getGlobalSearchResults($quote->email));

        $productResult = $results['Sản phẩm'][0];
        $this->assertSame($product->name, $productResult->title);
        $this->assertSame($product->sku, $productResult->details['SKU']);
        $this->assertSame($category->name, $productResult->details['Danh mục']);
        $this->assertSame(ProductResource::getUrl('edit', ['record' => $product]), $productResult->url);

        // Category and product details come from a bounded number of queries.
        $this->assertLessThanOrEqual(3, count($this->queriesDuring(fn () => ProductResource::getGlobalSearchResults($marker))));

        // Warehouse: orders without amounts, products, no quotes.
        $this->actor('warehouse');
        $results = $this->globalSearch($marker);
        $this->assertArrayNotHasKey('Yêu cầu báo giá', $results);
        $this->assertArrayHasKey('Sản phẩm', $results);
        $this->assertArrayNotHasKey('Tổng tiền', $results['Đơn hàng'][0]->details);
        $this->assertArrayHasKey('Điện thoại', $results['Đơn hàng'][0]->details);
        $this->assertStringNotContainsString('tableAction=', $results['Đơn hàng'][0]->url);

        // Accounting: orders without contact details and not searchable by phone.
        $this->actor('accounting');
        $results = $this->globalSearch($marker);
        $this->assertSame(['Đơn hàng'], array_values(array_intersect(['Yêu cầu báo giá', 'Đơn hàng', 'Sản phẩm', 'Danh mục'], array_keys($results))));
        $this->assertArrayNotHasKey('Điện thoại', $results['Đơn hàng'][0]->details);
        $this->assertSame('2.500.000 ₫', $results['Đơn hàng'][0]->details['Tổng tiền']);
        $this->assertCount(0, OrderResource::getGlobalSearchResults($order->phone));

        // Sales: quotes and orders, no catalog.
        $this->actor('sales');
        $results = $this->globalSearch($marker);
        $this->assertArrayHasKey('Yêu cầu báo giá', $results);
        $this->assertArrayNotHasKey('Sản phẩm', $results);
    }

    public function test_global_search_links_open_the_record(): void
    {
        $this->actor('admin');
        $quote = $this->quote('new');
        $order = $this->order('pending');

        Livewire::withQueryParams(['search' => $quote->reference, 'tableAction' => 'edit', 'tableActionRecord' => $quote->id])
            ->test(ManageQuoteRequests::class)
            ->call('loadTable')
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'edit')
            ->assertSet('mountedActions.0.context.recordKey', (string) $quote->id);

        Livewire::withQueryParams(['search' => $order->number, 'tableAction' => 'edit', 'tableActionRecord' => $order->id])
            ->test(ListOrders::class)
            ->call('loadTable')
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'edit')
            ->assertSet('mountedActions.0.context.recordKey', (string) $order->id);
    }

    public function test_list_tabs_count_records_per_status(): void
    {
        $this->actor('admin');
        $this->seedCatalogAndOperations();

        $tabs = Livewire::test(ListOrders::class)->instance()->getTabs();
        $this->assertEquals(Order::count(), $tabs['all']->getBadge());
        foreach (['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'] as $status) {
            $this->assertEquals(Order::where('status', $status)->count(), $tabs[$status]->getBadge(), $status);
        }

        $tabs = Livewire::test(ManageQuoteRequests::class)->instance()->getTabs();
        $this->assertEquals(QuoteRequest::count(), $tabs['all']->getBadge());
        foreach (['new', 'contacted', 'closed'] as $status) {
            $this->assertEquals(QuoteRequest::where('status', $status)->count(), $tabs[$status]->getBadge(), $status);
        }

        $tabs = Livewire::test(ProductResource\Pages\ManageProducts::class)->instance()->getTabs();
        $this->assertEquals(Product::count(), $tabs['all']->getBadge());
        $this->assertEquals(Product::where('is_published', true)->count(), $tabs['published']->getBadge());
        $this->assertEquals(Product::where('is_published', false)->count(), $tabs['draft']->getBadge());
        $this->assertEquals(Product::where('is_featured', true)->count(), $tabs['featured']->getBadge());
        $this->assertEquals(Product::outOfStock()->count(), $tabs['out_of_stock']->getBadge());

        $tabs = Livewire::test(ArticleResource\Pages\ManageArticles::class)->instance()->getTabs();
        $this->assertEquals(Article::count(), $tabs['all']->getBadge());
        $this->assertEquals(Article::whereNotNull('published_at')->where('published_at', '<=', now())->count(), $tabs['published']->getBadge());
        $this->assertEquals(Article::where('published_at', '>', now())->count(), $tabs['scheduled']->getBadge());
        $this->assertEquals(Article::whereNull('published_at')->count(), $tabs['draft']->getBadge());
    }

    /** @return array<string, list<GlobalSearchResult>> */
    private function globalSearch(string $search): array
    {
        return Filament::getGlobalSearchProvider()->getResults($search)->getCategories()
            ->map(fn ($results): array => collect($results)->values()->all())
            ->all();
    }

    /** @return list<string> SQL run during the callback, on a freshly built page (navigation badges included). */
    private function queriesDuring(callable $callback): array
    {
        // Navigation is memoized per request; tests share one container, so rebuild it like a new request would.
        $this->app->forgetScopedInstances();

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        try {
            $callback();
        } finally {
            DB::getEventDispatcher()->forget('Illuminate\Database\Events\QueryExecuted');
        }

        return $queries;
    }

    private function actor(string $role): User
    {
        $user = User::factory()->create($role === 'admin' ? ['is_admin' => true] : ['staff_role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function seedCatalogAndOperations(?User $owner = null): void
    {
        $brands = collect(range(1, 5))->map(fn (int $i): Brand => Brand::create(['name' => 'Hiệu năng '.$i.' '.Str::random(6)]));
        $categories = collect(range(1, 5))->map(fn (int $i): Category => Category::create(['name' => 'Hiệu năng '.$i, 'slug' => 'hieu-nang-'.Str::random(10)]));
        $statuses = array_keys(Order::STATUSES);

        for ($i = 0; $i < self::ROWS; $i++) {
            $product = Product::create($this->productAttributes($categories[$i % 5], $brands[$i % 5], [
                'stock_quantity' => $i % 7,
                'is_published' => $i % 4 !== 0,
                'is_featured' => $i % 5 === 0,
                'variants_enabled' => $i % 3 === 0,
            ]));
            if ($product->variants_enabled) {
                $product->variants()->create(['name' => 'Loại A', 'stock_quantity' => $i % 2]);
                $product->variants()->create(['name' => 'Loại B', 'stock_quantity' => null]);
            }

            ForkliftModel::create(['brand_id' => $brands[$i % 5]->id, 'code' => 'HN-'.Str::random(8)])->products()->attach($product);

            $quote = $this->quote(['new', 'contacted', 'closed'][$i % 3], now()->subDays($i));
            $quote->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2, 'price_vnd' => 150_000]);

            $order = $this->order($statuses[$i % 6], now()->subDays($i));
            $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 1, 'unit_price_vnd' => 150_000, 'total_vnd' => 150_000]);
            $order->paymentEntries()->create(['type' => 'receipt', 'amount_vnd' => 10_000 + $i, 'method' => 'cash', 'reference' => 'HN-'.$i, 'actor_name' => 'Kế toán']);

            Article::create(['title' => 'Bài hiệu năng '.$i, 'slug' => 'bai-hieu-nang-'.Str::random(10), 'body' => '<p>Nội dung</p>', 'published_at' => $i % 3 === 0 ? null : now()->addDays($i % 2 ? -1 : 1)]);

            if ($owner !== null) {
                $media = new MediaFile(['object_key' => 'hieu-nang/'.Str::random(16), 'original_name' => 'anh-'.$i.'.jpg', 'mime_type' => 'image/jpeg', 'size' => 2048, 'is_public' => true]);
                $media->user_id = $owner->id;
                $media->save();
            }
        }
    }

    private function productAttributes(Category $category, ?Brand $brand, array $overrides = []): array
    {
        return [
            'category_id' => $category->id, 'brand_id' => $brand?->id, 'name' => 'Phụ tùng '.Str::random(8),
            'slug' => 'phu-tung-'.Str::random(12), 'sku' => 'PT-'.Str::random(10), 'price_vnd' => 150_000,
            'is_published' => true, ...$overrides,
        ];
    }

    private function quote(string $status, $createdAt = null): QuoteRequest
    {
        return QuoteRequest::create([
            'reference' => Str::ulid(), 'customer_name' => 'Khách báo giá '.Str::random(5), 'phone' => '09'.random_int(10000000, 99999999),
            'topic' => 'parts', 'status' => $status, 'created_at' => $createdAt ?? now(),
        ]);
    }

    private function order(string $status, $orderedAt = null): Order
    {
        return Order::create([
            'number' => 'HN-'.Str::upper(Str::random(10)), 'customer_name' => 'Khách đặt hàng '.Str::random(5), 'phone' => '09'.random_int(10000000, 99999999),
            'status' => $status, 'subtotal_vnd' => 150_000, 'total_vnd' => 150_000, 'ordered_at' => $orderedAt ?? now(),
        ]);
    }
}
