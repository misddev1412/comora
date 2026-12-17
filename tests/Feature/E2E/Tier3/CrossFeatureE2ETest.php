<?php

namespace Tests\Feature\E2E\Tier3;

use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Resources\ArticleResource\Pages\ManageArticles;
use App\Filament\Resources\BrandResource\Pages\ManageBrands;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\ForkliftModelResource\Pages\ManageForkliftModels;
use App\Filament\Resources\MediaFileResource\Pages\ListMediaFiles;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Filament\Resources\UserResource;
use App\Models\AdminTheme;
use App\Models\Article;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\StorefrontMenu;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Storefront\StorefrontMenus;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class CrossFeatureE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    public function test_quote_conversion_and_order_fulfillment_update_navigation_badges_and_dashboard(): void
    {
        $this->actingAsAdmin();
        $baselineNewQuotes = QuoteRequest::where('status', 'new')->count();
        $baselinePendingOrders = Order::where('status', 'pending')->count();

        $quote = $this->createQuoteRequest([
            'customer_name' => 'Công ty Giao Nhận Cát Lái',
            'status' => 'new',
        ], [
            ['product_name' => 'Bánh lái PU 230x75', 'quantity' => 4, 'price_vnd' => 400000],
        ]);

        $this->assertSame((string) ($baselineNewQuotes + 1), (string) QuoteRequestResource::getNavigationBadge());

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('convertToOrder', $quote)
            ->assertHasNoTableActionErrors();

        $order = Order::where('customer_name', 'Công ty Giao Nhận Cát Lái')->latest('id')->firstOrFail();

        $this->assertSame('contacted', $quote->fresh()->status);
        $this->assertSame($baselineNewQuotes === 0 ? null : (string) $baselineNewQuotes, QuoteRequestResource::getNavigationBadge());
        $this->assertSame((string) ($baselinePendingOrders + 1), (string) OrderResource::getNavigationBadge());

        $this->editOrderViaResource($order, [
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'paid_vnd' => 1600000,
        ]);

        $this->assertSame($baselinePendingOrders === 0 ? null : (string) $baselinePendingOrders, OrderResource::getNavigationBadge());

        $expectedTotalQuotes = number_format(QuoteRequest::count(), 0, ',', '.');

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee($expectedTotalQuotes)
            ->assertSee($quote->customer_name);
    }

    public function test_product_duplicate_edit_bulk_unpublish_hides_from_published_scope_and_remains_in_global_search(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $original = $this->createProduct($category, [
            'name' => 'Củ đề xe nâng Nissan Gốc',
            'is_published' => true,
        ]);

        Livewire::test(ManageProducts::class)
            ->callTableAction('replicate', $original)
            ->assertHasNoTableActionErrors();

        $replica = Product::where('id', '!=', $original->id)->latest('id')->firstOrFail();
        $editedName = 'Củ đề xe nâng Nissan Phiên Bản 2';

        Livewire::test(EditProduct::class, ['record' => $replica->id])
            ->fillForm([
                'name' => $editedName,
                'is_published' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Product::published()->whereKey($replica->id)->exists());

        Livewire::test(ManageProducts::class)
            ->callTableBulkAction('unpublish', [$replica])
            ->assertHasNoTableBulkActionErrors();

        $this->assertFalse($replica->fresh()->is_published);
        $this->assertFalse(Product::published()->whereKey($replica->id)->exists());
        $this->assertGreaterThanOrEqual(1, ProductResource::getGlobalSearchResults($editedName)->count());
    }

    public function test_category_child_product_assignment_guarded_delete_then_reassign_and_delete(): void
    {
        $this->actingAsAdmin();
        $root = $this->createCategory(['name' => 'Hệ thống lái E2E']);
        $fallbackCategory = $this->createCategory(['name' => 'Danh mục Dự Phòng E2E']);
        $childSlug = $this->uniqueSlug('ty-lai');

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Ty lái trợ lực E2E',
                'slug' => $childSlug,
                'parent_id' => $root->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $child = Category::where('slug', $childSlug)->sole();
        $product = $this->createProduct($child);

        Livewire::test(EditCategory::class, ['record' => $child->id])
            ->callAction('delete');

        $this->assertDatabaseHas('categories', ['id' => $child->id]);

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm(['category_id' => $fallbackCategory->id])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditCategory::class, ['record' => $child->id])
            ->callAction('delete')
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('categories', ['id' => $child->id]);
        $this->assertSame($fallbackCategory->id, $product->fresh()->category_id);
    }

    public function test_brand_forklift_model_product_compatibility_guarded_delete_then_cleanup(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $brand = $this->createBrand(['name' => 'Hyster Industrial CrossE2E', 'is_partner' => false]);
        $model = $this->createForkliftModel($brand, 'H2.5FT-E2E');
        $product = $this->createProduct($category, ['brand_id' => $brand->id]);
        $product->forkliftModels()->attach($model->id);

        Livewire::test(ManageBrands::class)
            ->callTableAction('delete', $brand);

        $this->assertDatabaseHas('brands', ['id' => $brand->id]);

        Livewire::test(ManageForkliftModels::class)
            ->callTableAction('delete', $model)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('forklift_models', ['id' => $model->id]);
        $this->assertDatabaseMissing('forklift_model_product', ['forklift_model_id' => $model->id, 'product_id' => $product->id]);

        Livewire::test(ManageBrands::class)
            ->callTableAction('delete', $brand)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);
        $this->assertNull($product->fresh()->brand_id);
    }

    public function test_article_draft_quick_publish_and_revert_synchronizes_published_scope(): void
    {
        $this->actingAsAdmin();
        $article = $this->createArticle([
            'title' => 'Bài viết kiểm thử đồng bộ xuất bản',
            'published_at' => null,
        ]);

        $this->assertFalse(Article::published()->whereKey($article->id)->exists());

        Livewire::test(ManageArticles::class)
            ->callTableAction('publish', $article)
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Article::published()->whereKey($article->id)->exists());

        Livewire::test(ManageArticles::class)
            ->callTableAction('unpublish', $article)
            ->assertHasNoTableActionErrors();

        $this->assertFalse(Article::published()->whereKey($article->id)->exists());
    }

    public function test_media_file_owner_vs_other_admin_policy_and_safe_delete_cleans_s3_and_db(): void
    {
        $this->enableFakeS3Storage();
        $owner = $this->createAdminUser();
        $otherAdmin = $this->createAdminUser();

        $media = $this->createMediaFile($owner, ['object_key' => 'uploads/cross-policy-e2e.png']);
        Storage::disk('s3')->put($media->object_key, 'binary-image-data');

        $this->assertTrue(Gate::forUser($owner)->allows('delete', $media));
        $this->assertFalse(Gate::forUser($otherAdmin)->allows('delete', $media));

        $this->actingAs($otherAdmin);
        Livewire::test(ListMediaFiles::class)
            ->assertCanNotSeeTableRecords([$media]);

        $this->actingAs($owner);
        Livewire::test(ListMediaFiles::class)
            ->assertCanSeeTableRecords([$media])
            ->callTableAction('delete', $media)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('media_files', ['id' => $media->id]);
        Storage::disk('s3')->assertMissing($media->object_key);
    }

    public function test_admin_user_provisioning_grants_panel_access_and_demotion_revokes_it(): void
    {
        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $superAdmin = $this->actingAsAdmin();
        $resourceClass = UserResource::class;
        $pages = $resourceClass::getPages();

        if (isset($pages['create'])) {
            Livewire::test($pages['create']->getPage())
                ->fillForm([
                    'name' => 'Quản trị Vận hành Mới',
                    'email' => 'ops-provisioned@example.test',
                    'password' => 'StrongPass123!',
                    'password_confirmation' => 'StrongPass123!',
                    'is_admin' => true,
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        } else {
            Livewire::test($pages['index']->getPage())
                ->callAction('create', [
                    'name' => 'Quản trị Vận hành Mới',
                    'email' => 'ops-provisioned@example.test',
                    'password' => 'StrongPass123!',
                    'password_confirmation' => 'StrongPass123!',
                    'is_admin' => true,
                ])
                ->assertHasNoActionErrors();
        }

        $provisioned = User::where('email', 'ops-provisioned@example.test')->sole();

        $this->actingAs($provisioned)
            ->get(OperationsDashboard::getUrl())
            ->assertOk();

        $this->actingAs($superAdmin);

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $provisioned->getRouteKey()])
                ->fillForm([
                    'name' => $provisioned->name,
                    'email' => $provisioned->email,
                    'is_admin' => false,
                ])
                ->call('save')
                ->assertHasNoFormErrors();
        } else {
            Livewire::test($pages['index']->getPage())
                ->callTableAction('edit', $provisioned, [
                    'name' => $provisioned->name,
                    'email' => $provisioned->email,
                    'is_admin' => false,
                ])
                ->assertHasNoTableActionErrors();
        }

        $this->assertFalse($provisioned->fresh()->is_admin);

        $this->actingAs($provisioned->fresh())
            ->get(OperationsDashboard::getUrl())
            ->assertForbidden();
    }

    public function test_admin_theme_activation_reflects_in_panel_html_then_follow_storefront_allows_deletion(): void
    {
        $this->actingAsAdmin();
        $themeName = 'Theme Tích Hợp '.uniqid();

        $builder = Livewire::test(AdminThemeBuilder::class)
            ->fillForm([
                'name' => $themeName,
                'brand' => 'Comora Custom Brand E2E',
                'logo' => null,
                'accent' => '#b45309',
                'sidebar' => '#1e293b',
                'canvas' => '#f8fafc',
                'radius' => 'round',
            ])
            ->call('applyTheme')
            ->assertHasNoFormErrors();

        $theme = AdminTheme::where('name', $themeName)->sole();
        $this->assertTrue($theme->is_active);
        $this->app->forgetScopedInstances();

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee('#b45309', false);

        $builder->call('followStorefront')->assertHasNoErrors();
        $this->assertFalse($theme->fresh()->is_active);

        Livewire::withQueryParams(['theme' => $theme->id])
            ->test(AdminThemeBuilder::class)
            ->callAction('deleteTheme')
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('admin_themes', ['id' => $theme->id]);
    }

    public function test_category_placement_storefront_menus_and_appearance_synchronize_together(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory([
            'name' => 'Phụ tùng Động cơ Đồng Bộ',
            'slug' => $this->uniqueSlug('dong-co-sync'),
            'show_on_home' => true,
            'show_in_sidebar' => true,
        ]);

        StorefrontMenu::updateOrCreate(['theme' => 'classic'], ['items' => ['header' => []]]);

        Livewire::withQueryParams(['theme' => 'classic', 'location' => 'header'])
            ->test(ManageStorefrontMenus::class)
            ->mountAction(TestAction::make('menuItem')->arguments(['location' => 'header']))
            ->fillForm([
                'label' => $category->name,
                'link_type' => 'category',
                'target_id' => $category->id,
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoErrors();

        $appearance = Livewire::withQueryParams(['theme' => 'classic'])
            ->test(StorefrontAppearance::class);

        if (is_callable([$appearance->instance(), 'activate'])) {
            $appearance->call('activate')->assertHasNoErrors();
        } else {
            $appearance->callAction('activate')->assertHasNoActionErrors();
        }

        $this->app->forgetScopedInstances();
        $this->assertSame('classic', StorefrontSetting::query()->value('theme'));
        $headerUrls = array_column(StorefrontMenus::linksForTheme('classic')['header'], 'url');
        $this->assertContains('/danh-muc/'.$category->slug, $headerUrls);
    }

    public function test_out_of_stock_product_order_delivery_and_new_quote_reflect_simultaneously_on_dashboard(): void
    {
        $this->actingAsAdmin();
        $baselineNewQuotes = QuoteRequest::where('status', 'new')->count();
        $baselinePendingOrders = Order::where('status', 'pending')->count();
        $category = $this->createCategory();

        $outOfStockProduct = $this->createProduct($category, [
            'name' => 'Bạc đạn khung nâng Hết Hàng E2E',
            'stock_quantity' => 0,
            'is_published' => true,
        ]);
        $quote = $this->createQuoteRequest([
            'customer_name' => 'Khách Cần Hàng Gấp E2E',
            'status' => 'new',
        ]);
        $this->createOrder([
            'status' => 'delivered',
            'payment_status' => 'paid',
            'subtotal_vnd' => 4_200_000,
            'total_vnd' => 4_200_000,
            'paid_vnd' => 4_200_000,
        ]);

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee('4.200.000')
            ->assertDontSee('operations-theme-link')
            ->assertSee($quote->customer_name)
            ->assertSee($quote->reference)
            ->assertSee($outOfStockProduct->name)
            ->assertSee(ProductResource::getUrl('edit', ['record' => $outOfStockProduct]), false);

        $this->assertSame((string) ($baselineNewQuotes + 1), (string) QuoteRequestResource::getNavigationBadge());
        $this->assertSame($baselinePendingOrders === 0 ? null : (string) $baselinePendingOrders, OrderResource::getNavigationBadge());
    }
}
