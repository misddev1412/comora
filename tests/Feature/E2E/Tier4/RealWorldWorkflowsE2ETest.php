<?php

namespace Tests\Feature\E2E\Tier4;

use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\ManageArticles;
use App\Filament\Resources\BrandResource;
use App\Filament\Resources\BrandResource\Pages\CreateBrand;
use App\Filament\Resources\BrandResource\Pages\ManageBrands;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\ForkliftModelResource;
use App\Filament\Resources\ForkliftModelResource\Pages\ManageForkliftModels;
use App\Filament\Resources\MediaFileResource\Pages\ListMediaFiles;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Filament\Resources\UserResource;
use App\Models\AdminTheme;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\StorefrontMenu;
use App\Models\StorefrontSetting;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class RealWorldWorkflowsE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    /**
     * Workflow 1: Inbound B2B Quote Triage -> Internal Notes -> Convert to Order
     * -> Order Fulfillment & Payment -> Dashboard KPI & Badge Verification.
     * Covers Features #7, #8, #9, #10, #11.
     */
    public function test_workflow_1_inbound_b2b_quote_triage_to_order_fulfillment_and_dashboard_verification(): void
    {
        $this->actingAsAdmin();
        $this->assertTrue(Schema::hasColumn('quote_requests', 'internal_notes'), 'quote_requests.internal_notes column must exist (Feature #8)');

        $category = $this->createCategory(['name' => 'Hệ thống thắng WF1']);
        $product = $this->createProduct($category, [
            'name' => 'Xi lanh thắng chính Toyota WF1',
            'sku' => $this->uniqueSku('WF1'),
            'price_vnd' => 850000,
            'stock_quantity' => 12,
        ]);

        $baselineNewQuotes = QuoteRequest::where('status', 'new')->count();
        $baselinePendingOrders = Order::where('status', 'pending')->count();

        $quote = $this->createQuoteRequest([
            'customer_name' => 'Công ty Cảng Biển Tân Vũ WF1',
            'phone' => '0908111222',
            'email' => 'tanvu-wf1@example.test',
            'address' => 'KCN Đình Vũ, Hải Phòng',
            'status' => 'new',
        ], [
            [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => 3,
                'price_vnd' => 850000,
            ],
        ]);

        // Step 1: Verify inverse relationship and nav badge
        $this->assertSame($product->id, $quote->items()->sole()->product?->id);
        $this->assertSame((string) ($baselineNewQuotes + 1), (string) QuoteRequestResource::getNavigationBadge());

        // Step 2: Add internal triage notes
        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('edit', $quote, [
                'status' => 'new',
                'internal_notes' => 'Khách cần xuất hóa đơn VAT, giao chành xe ra Hải Phòng.',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Khách cần xuất hóa đơn VAT, giao chành xe ra Hải Phòng.', $quote->fresh()->internal_notes);

        // Step 3: Convert quote to order
        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('convertToOrder', $quote)
            ->assertHasNoTableActionErrors();

        $order = Order::where('customer_name', 'Công ty Cảng Biển Tân Vũ WF1')->latest('id')->firstOrFail();
        $this->assertSame('closed', $quote->fresh()->status);
        $this->assertSame((string) ($baselinePendingOrders + 1), (string) OrderResource::getNavigationBadge());
        $this->assertSame($order->id, $order->items()->sole()->order?->id);

        // Step 4: Fulfill order and mark paid
        $this->editOrderViaResource($order, ['status' => 'confirmed']);
        $this->editOrderViaResource($order, ['status' => 'shipped']);
        $this->editOrderViaResource($order, [
            'status' => 'delivered',
            'payment_status' => 'paid',
            'paid_vnd' => 2550000,
            'notes' => 'Đã giao đủ 3 bộ và nhận chuyển khoản.',
        ]);

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame($baselinePendingOrders === 0 ? null : (string) $baselinePendingOrders, OrderResource::getNavigationBadge());

        // Step 5: Verify dashboard reflects latest operations state and numeric KPIs
        $expectedTotalQuotes = number_format(QuoteRequest::count(), 0, ',', '.');
        $expectedPublishedParts = number_format(Product::published()->count(), 0, ',', '.');

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee($expectedTotalQuotes)
            ->assertSee($expectedPublishedParts)
            ->assertSee($quote->customer_name)
            ->assertSee($product->name);
    }

    /**
     * Workflow 2: New Forklift Brand & Model Onboarding -> Category Hierarchy
     * -> Compatible Spare Part Publishing -> Global Search.
     * Covers Features #7, #12, #13, #14, #15.
     */
    public function test_workflow_2_new_forklift_brand_and_model_onboarding_to_compatible_spare_part_publishing(): void
    {
        $this->actingAsAdmin();

        $brandName = 'Mitsubishi Forklift WF2 '.uniqid();
        $modelCode = 'FD30N-WF2-'.strtoupper(substr(uniqid(), -4));
        $rootSlug = $this->uniqueSlug('he-thong-lam-mat');
        $childSlug = $this->uniqueSlug('ket-nuoc');
        $productSlug = $this->uniqueSlug('ket-nuoc-fd30n');
        $productSku = $this->uniqueSku('KN30');

        // Step 1: Create manufacturer brand
        Livewire::test(CreateBrand::class)
            ->fillForm([
                'name' => $brandName,
                'is_partner' => false,
                'website' => 'https://mitsubishi-forklift.example.test',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $brand = Brand::where('name', $brandName)->sole();

        // Step 2: Create forklift model under brand
        Livewire::test(ManageForkliftModels::class)
            ->callAction('create', [
                'brand_id' => $brand->id,
                'code' => $modelCode,
            ])
            ->assertHasNoActionErrors();

        $model = ForkliftModel::where('brand_id', $brand->id)->where('code', $modelCode)->sole();

        // Step 3: Create root & child category
        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Hệ thống làm mát WF2',
                'slug' => $rootSlug,
                'show_on_home' => true,
                'show_in_sidebar' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $rootCategory = Category::where('slug', $rootSlug)->sole();

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Két nước xe nâng WF2',
                'slug' => $childSlug,
                'parent_id' => $rootCategory->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $childCategory = Category::where('slug', $childSlug)->sole();

        // Step 4: Create published spare part linked to brand, child category, and forklift model
        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Két nước nhôm Mitsubishi FD30N WF2',
                'slug' => $productSlug,
                'sku' => $productSku,
                'category_id' => $childCategory->id,
                'brand_id' => $brand->id,
                'price_vnd' => 3800000,
                'stock_quantity' => 6,
                'is_published' => true,
                'forkliftModels' => [$model->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('slug', $productSlug)->sole();

        // Step 5: Verify inverse relationships and global search across all 4 resources
        $this->assertTrue($brand->products()->whereKey($product->id)->exists());
        $this->assertTrue($brand->forkliftModels()->whereKey($model->id)->exists());
        $this->assertTrue($model->products()->whereKey($product->id)->exists());
        $this->assertGreaterThanOrEqual(1, BrandResource::getGlobalSearchResults($brandName)->count());
        $this->assertGreaterThanOrEqual(1, ForkliftModelResource::getGlobalSearchResults($modelCode)->count());
        $this->assertGreaterThanOrEqual(1, CategoryResource::getGlobalSearchResults($childSlug)->count());
        $this->assertGreaterThanOrEqual(1, ProductResource::getGlobalSearchResults($productSku)->count());
    }

    /**
     * Workflow 3: Catalog Reorganization & Safe Deletion Lifecycle
     * (Category/Brand restrictOnDelete guards, Product Reassignment, ForkliftModel Pivot Detach, Cleanup).
     * Covers Features #12, #13, #14, #15.
     */
    public function test_workflow_3_catalog_reorganization_and_safe_deletion_lifecycle(): void
    {
        $this->actingAsAdmin();

        $oldRoot = $this->createCategory(['name' => 'Danh mục Cũ WF3']);
        $oldChild = $this->createCategory(['name' => 'Danh mục Con Cũ WF3', 'parent_id' => $oldRoot->id]);
        $newCategory = $this->createCategory(['name' => 'Danh mục Chuẩn Mới WF3']);
        $brand = $this->createBrand(['name' => 'Thương hiệu Tạm WF3', 'is_partner' => false]);
        $model = $this->createForkliftModel($brand, 'WF3-MODEL-01');
        $product = $this->createProduct($oldChild, ['brand_id' => $brand->id]);
        $product->forkliftModels()->attach($model->id);

        // Step 1: Deleting parent category with child is blocked
        Livewire::test(EditCategory::class, ['record' => $oldRoot->id])
            ->callAction('delete');
        $this->assertDatabaseHas('categories', ['id' => $oldRoot->id]);

        // Step 2: Deleting child category with assigned product is blocked
        Livewire::test(EditCategory::class, ['record' => $oldChild->id])
            ->callAction('delete');
        $this->assertDatabaseHas('categories', ['id' => $oldChild->id]);

        // Step 3: Deleting brand with linked forklift model is blocked
        Livewire::test(ManageBrands::class)
            ->callTableAction('delete', $brand);
        $this->assertDatabaseHas('brands', ['id' => $brand->id]);

        // Step 4: Reassign product to new category, then delete old child & old root
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm(['category_id' => $newCategory->id])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditCategory::class, ['record' => $oldChild->id])
            ->callAction('delete')
            ->assertHasNoActionErrors();
        $this->assertDatabaseMissing('categories', ['id' => $oldChild->id]);

        Livewire::test(EditCategory::class, ['record' => $oldRoot->id])
            ->callAction('delete')
            ->assertHasNoActionErrors();
        $this->assertDatabaseMissing('categories', ['id' => $oldRoot->id]);

        // Step 5: Delete forklift model (detaches pivot), then delete brand cleanly
        Livewire::test(ManageForkliftModels::class)
            ->callTableAction('delete', $model)
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseMissing('forklift_models', ['id' => $model->id]);
        $this->assertDatabaseMissing('forklift_model_product', ['forklift_model_id' => $model->id]);

        Livewire::test(ManageBrands::class)
            ->callTableAction('delete', $brand)
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);
        $this->assertSame($newCategory->id, $product->fresh()->category_id);
        $this->assertNull($product->fresh()->brand_id);
    }

    /**
     * Workflow 4: Product Launch Campaign — Media Asset Preparation -> Product Duplication & Bulk Publish
     * -> Technical Article Quick Publish -> Dashboard Inventory/Content Metrics.
     * Covers Features #11, #12, #16, #17.
     */
    public function test_workflow_4_product_launch_campaign_media_product_duplicate_article_publish_and_dashboard(): void
    {
        $this->enableFakeS3Storage();
        $admin = $this->actingAsAdmin();
        $category = $this->createCategory(['name' => 'Lốp xe nâng WF4']);

        // Step 1: Prepare media assets and verify ownership in Media Library
        $bannerMedia = $this->createMediaFile($admin, [
            'object_key' => 'uploads/wf4-launch-banner.png',
            'original_name' => 'banner-ra-mat-wf4.png',
            'is_public' => true,
        ]);
        Storage::disk('s3')->put($bannerMedia->object_key, 'launch-banner-bytes');

        Livewire::test(ListMediaFiles::class)
            ->assertCanSeeTableRecords([$bannerMedia]);

        // Step 2: Create base product draft, replicate it, and bulk publish both
        $baseProduct = $this->createProduct($category, [
            'name' => 'Lốp đặc Bridgestone 6.00-9 WF4',
            'is_published' => false,
            'stock_quantity' => 20,
        ]);

        Livewire::test(ManageProducts::class)
            ->callTableAction('replicate', $baseProduct)
            ->assertHasNoTableActionErrors();

        $replica = Product::where('id', '!=', $baseProduct->id)->latest('id')->firstOrFail();

        Livewire::test(ManageProducts::class)
            ->callTableBulkAction('publish', [$baseProduct, $replica])
            ->assertHasNoTableBulkActionErrors();

        $this->assertTrue(Product::published()->whereKey($baseProduct->id)->exists());
        $this->assertTrue(Product::published()->whereKey($replica->id)->exists());

        // Step 3: Draft technical launch article and quick publish it
        $article = $this->createArticle([
            'title' => 'Ra mắt dòng lốp đặc Bridgestone siêu bền WF4',
            'published_at' => null,
        ]);

        Livewire::test(ManageArticles::class)
            ->callTableAction('publish', $article)
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Article::published()->whereKey($article->id)->exists());

        // Step 4: Verify dashboard renders cleanly with new products and content
        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee($baseProduct->name);
    }

    /**
     * Workflow 5: High-Volume Operations Triage — Multi-Quote Bulk Status Update, Selective Convert-to-Order,
     * Multi-Order Bulk Fulfillment, Out-of-Stock Detection on Dashboard.
     * Covers Features #8, #9, #10, #11, #12.
     */
    public function test_workflow_5_high_volume_operations_triage_bulk_quotes_selective_convert_bulk_orders_and_dashboard(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $outOfStockPart = $this->createProduct($category, [
            'name' => 'Cảm biến góc lái Hết Hàng WF5',
            'stock_quantity' => 2,
            'is_published' => true,
        ]);

        $quoteConvert = $this->createQuoteRequest([
            'customer_name' => 'Khách Chốt Đơn WF5',
            'status' => 'new',
        ], [
            ['product_id' => $outOfStockPart->id, 'product_name' => $outOfStockPart->name, 'quantity' => 2, 'price_vnd' => 950000],
        ]);
        $quoteBulk1 = $this->createQuoteRequest(['customer_name' => 'Khách Triage 1 WF5', 'status' => 'new']);
        $quoteBulk2 = $this->createQuoteRequest(['customer_name' => 'Khách Triage 2 WF5', 'status' => 'new']);

        // Step 1: Bulk mark two quotes as contacted
        Livewire::test(ManageQuoteRequests::class)
            ->callTableBulkAction('updateStatus', [$quoteBulk1, $quoteBulk2], ['status' => 'contacted'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('contacted', $quoteBulk1->fresh()->status);
        $this->assertSame('contacted', $quoteBulk2->fresh()->status);

        // Step 2: Selectively convert the hot quote to an order
        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('convertToOrder', $quoteConvert)
            ->assertHasNoTableActionErrors();

        $convertedOrder = Order::where('customer_name', 'Khách Chốt Đơn WF5')->latest('id')->firstOrFail();
        $existingPendingOrder = $this->createOrder(['status' => 'pending']);

        // Step 3: Bulk confirm both pending orders
        Livewire::test(ListOrders::class)
            ->callTableBulkAction('updateStatus', [$convertedOrder, $existingPendingOrder], ['status' => 'confirmed'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('confirmed', $convertedOrder->fresh()->status);
        $this->assertSame('confirmed', $existingPendingOrder->fresh()->status);
        $this->assertSame(0, $outOfStockPart->fresh()->stock_quantity);

        // Step 4: Verify out-of-stock tab in products and dashboard visibility
        Livewire::test(ManageProducts::class)
            ->set('activeTab', 'out_of_stock')
            ->assertCanSeeTableRecords([$outOfStockPart]);

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee($outOfStockPart->name);
    }

    /**
     * Workflow 6: Editorial & Storefront Merchandising — Vietnamese Validation Recovery,
     * Article Draft -> Quick Publish -> Duplicate, Storefront Menu & Appearance Sync, Media Cleanup.
     * Covers Features #2, #16, #17, #18.
     */
    public function test_workflow_6_editorial_and_storefront_merchandising_with_vietnamese_validation_recovery(): void
    {
        app()->setLocale('vi');
        $this->enableFakeS3Storage();
        $admin = $this->actingAsAdmin();

        $slug = $this->uniqueSlug('cam-nang-xe-nang-wf6');

        // Step 1: Trigger Vietnamese validation error on empty article submission, then recover
        $createArticle = Livewire::test(CreateArticle::class)
            ->fillForm(['title' => '', 'slug' => '', 'body' => ''])
            ->call('create')
            ->assertHasFormErrors(['title', 'body']);

        foreach ($createArticle->errors()->all() as $message) {
            $this->assertStringNotContainsString('validation.', $message);
        }

        $createArticle->fillForm([
            'title' => 'Cẩm nang chọn phụ tùng xe nâng WF6',
            'slug' => $slug,
            'body' => '<p>Hướng dẫn chọn phụ tùng chính hãng theo mã model.</p>',
            'published_at' => null,
        ])->call('create')->assertHasNoFormErrors();

        $article = Article::where('slug', $slug)->sole();

        // Step 2: Quick publish and duplicate the article
        Livewire::test(ManageArticles::class)
            ->callTableAction('publish', $article)
            ->assertHasNoTableActionErrors()
            ->callTableAction('replicate', $article)
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Article::published()->whereKey($article->id)->exists());

        // Step 3: Link published article in storefront menu & save appearance
        StorefrontMenu::updateOrCreate(['theme' => 'forklift'], ['items' => ['header' => []]]);

        Livewire::withQueryParams(['theme' => 'forklift', 'location' => 'header'])
            ->test(ManageStorefrontMenus::class)
            ->mountAction(TestAction::make('menuItem')->arguments(['location' => 'header']))
            ->fillForm([
                'label' => 'Cẩm nang WF6',
                'link_type' => 'article',
                'target_id' => $article->id,
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoErrors();

        Livewire::withQueryParams(['theme' => 'forklift'])
            ->test(StorefrontAppearance::class)
            ->fillForm(['name' => 'Comora Editorial WF6'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->app->forgetScopedInstances();
        $this->assertSame('Comora Editorial WF6', StorefrontSetting::query()->value('options')['themes']['forklift']['name'] ?? null);

        // Step 4: Clean up obsolete draft media asset from S3 & DB
        $oldMedia = $this->createMediaFile($admin, ['object_key' => 'uploads/wf6-old-draft.png']);
        Storage::disk('s3')->put($oldMedia->object_key, 'old-bytes');

        Livewire::test(ListMediaFiles::class)
            ->callTableAction('delete', $oldMedia)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('media_files', ['id' => $oldMedia->id]);
        Storage::disk('s3')->assertMissing($oldMedia->object_key);
    }

    /**
     * Workflow 7: Manual B2B Phone Order Creation -> OrderItem Inverse Relationships -> Partial Payment
     * -> Full Payment & Delivery -> Pending Badge Reconciliation with Out-of-Stock Product Tab & Dashboard.
     * Covers Features #7, #10, #11, #12.
     */
    public function test_workflow_7_manual_phone_order_lifecycle_partial_to_full_payment_and_out_of_stock_reconciliation(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $part = $this->createProduct($category, [
            'name' => 'Hộp số tự động xe nâng WF7',
            'stock_quantity' => 1,
            'is_published' => true,
        ]);

        $baselinePending = Order::where('status', 'pending')->count();
        $orderNumber = $this->uniqueOrderNumber('WF7');

        // Step 1: Create manual phone order and link ordered spare part item
        $this->createOrderViaResource([
            'number' => $orderNumber,
            'customer_name' => 'Công ty Kho Lạnh Sài Gòn WF7',
            'phone' => '0907333444',
            'email' => 'kholanh-wf7@example.test',
            'shipping_address' => 'KCN Hiệp Phước, Nhà Bè',
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal_vnd' => 5000000,
            'discount_vnd' => 0,
            'shipping_vnd' => 200000,
            'tax_vnd' => 0,
            'total_vnd' => 5200000,
            'paid_vnd' => 0,
            'ordered_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $order = Order::where('number', $orderNumber)->sole();
        $orderItem = $order->items()->create([
            'product_id' => $part->id,
            'product_name' => $part->name,
            'sku' => $part->sku,
            'quantity' => 1,
            'unit_price_vnd' => 5000000,
            'total_vnd' => 5000000,
        ]);

        $this->assertSame($order->id, $orderItem->order?->id);
        $this->assertSame($part->id, $orderItem->product?->id);
        $this->assertSame((string) ($baselinePending + 1), (string) OrderResource::getNavigationBadge());

        // Step 2: Record partial deposit payment
        $this->editOrderViaResource($order, ['status' => 'confirmed']);
        $this->editOrderViaResource($order, [
            'status' => 'processing',
            'payment_status' => 'partially_paid',
            'paid_vnd' => 2000000,
        ]);

        $this->assertSame('partially_paid', $order->fresh()->payment_status);

        // Step 3: Complete payment & mark delivered; inventory has already been deducted.
        $this->editOrderViaResource($order, ['status' => 'shipped']);
        $this->editOrderViaResource($order, [
            'status' => 'delivered',
            'payment_status' => 'paid',
            'paid_vnd' => 5200000,
        ]);

        $this->assertSame(0, $part->fresh()->stock_quantity);

        // Step 4: Verify pending badge decremented, out-of-stock tab shows part, and dashboard reflects KPIs
        $this->assertSame($baselinePending === 0 ? null : (string) $baselinePending, OrderResource::getNavigationBadge());
        Livewire::test(ManageProducts::class)
            ->set('activeTab', 'out_of_stock')
            ->assertCanSeeTableRecords([$part]);

        $expectedPublishedParts = number_format(Product::published()->count(), 0, ',', '.');

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee($expectedPublishedParts)
            ->assertSee($part->name);
    }

    /**
     * Workflow 8: Admin Team & Workspace Governance — Staff Provisioning, Non-Admin Lockout,
     * Admin Profile Self-Service, Cross-User Media Isolation, Custom Admin Theme Lifecycle & Storefront Appearance Link.
     * Covers Features #3, #4, #5, #6, #17, #18.
     */
    public function test_workflow_8_admin_team_and_workspace_governance_profile_media_isolation_and_theme_lifecycle(): void
    {
        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');
        $this->enableFakeS3Storage();

        $leadAdmin = $this->actingAsAdmin(['name' => 'Quản trị Trưởng WF8']);
        $staff = $this->createNonAdminUser(['name' => 'Nhân viên Bán hàng WF8']);

        // Step 1: Verify non-admin lockout
        $this->actingAs($staff)
            ->get(OperationsDashboard::getUrl())
            ->assertForbidden();

        // Step 2: Lead admin updates own profile via ->profile()
        $this->actingAs($leadAdmin);
        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->hasProfile(), 'AdminPanelProvider must enable ->profile() (Feature #3)');

        Livewire::test($panel->getProfilePage())
            ->fillForm([
                'name' => 'Quản trị Trưởng Đã Cập Nhật WF8',
                'email' => $leadAdmin->email,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Quản trị Trưởng Đã Cập Nhật WF8', $leadAdmin->fresh()->name);

        // Step 3: Cross-user media isolation
        $otherAdmin = $this->createAdminUser(['name' => 'Admin Phụ WF8']);
        $leadMedia = $this->createMediaFile($leadAdmin, ['object_key' => 'uploads/wf8-lead.png']);
        $this->assertTrue(Gate::forUser($leadAdmin)->allows('delete', $leadMedia));
        $this->assertFalse(Gate::forUser($otherAdmin)->allows('delete', $leadMedia));

        // Step 4: Create, activate, verify in HTML, deactivate, and delete custom admin theme
        $themeName = 'Theme Quản Trị WF8 '.uniqid();
        $builder = Livewire::test(AdminThemeBuilder::class)
            ->fillForm([
                'name' => $themeName,
                'brand' => 'Comora Governance WF8',
                'logo' => null,
                'accent' => '#1d4ed8',
                'sidebar' => '#0f172a',
                'canvas' => '#f8fafc',
                'radius' => 'soft',
            ])
            ->call('applyTheme')
            ->assertHasNoFormErrors();

        $theme = AdminTheme::where('name', $themeName)->sole();
        $this->assertTrue($theme->is_active);
        $this->app->forgetScopedInstances();

        $this->get(StorefrontAppearance::getUrl())
            ->assertOk()
            ->assertSee('#1d4ed8', false)
            ->assertSee(AdminThemeBuilder::getUrl(), false);

        $builder->call('followStorefront')->assertHasNoErrors();
        $this->assertFalse($theme->fresh()->is_active);

        Livewire::withQueryParams(['theme' => $theme->id])
            ->test(AdminThemeBuilder::class)
            ->callAction('deleteTheme')
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('admin_themes', ['id' => $theme->id]);
    }
}
