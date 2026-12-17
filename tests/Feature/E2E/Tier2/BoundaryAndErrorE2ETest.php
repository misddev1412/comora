<?php

namespace Tests\Feature\E2E\Tier2;

use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\BrandResource\Pages\CreateBrand;
use App\Filament\Resources\BrandResource\Pages\ManageBrands;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Filament\Resources\ForkliftModelResource\Pages\ManageForkliftModels;
use App\Filament\Resources\MediaFileResource\Pages\ListMediaFiles;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Filament\Resources\UserResource;
use App\Models\Article;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Policies\UserPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class BoundaryAndErrorE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    public function test_non_admin_user_receives_403_on_dashboard_resources_and_profile(): void
    {
        $nonAdmin = $this->createNonAdminUser();
        $this->actingAs($nonAdmin);

        $this->get(OperationsDashboard::getUrl())->assertForbidden();
        $this->get(ProductResource::getUrl('index'))->assertForbidden();
        $this->get(OrderResource::getUrl('index'))->assertForbidden();
        $this->get(QuoteRequestResource::getUrl('index'))->assertForbidden();
        $this->get(ArticleResource::getUrl('index'))->assertForbidden();

        $panel = Filament::getPanel('admin');
        if ($panel->hasProfile() && $panel->getProfileUrl() !== null) {
            $this->get($panel->getProfileUrl())->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login_from_admin_dashboard(): void
    {
        $this->get(OperationsDashboard::getUrl())
            ->assertRedirect(Filament::getPanel('admin')->getLoginUrl());
    }

    public function test_edit_profile_rejects_invalid_current_password(): void
    {
        $admin = $this->actingAsAdmin(['email' => 'valid-admin@example.test']);

        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->hasProfile(), 'AdminPanelProvider must enable ->profile() (Feature #3)');

        $profilePage = $panel->getProfilePage();
        $this->assertNotNull($profilePage);

        Livewire::test($profilePage)
            ->fillForm([
                'name' => $admin->name,
                'email' => 'hijack-attempt@example.test',
                'currentPassword' => 'wrong-current-password',
            ])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSame('valid-admin@example.test', $admin->fresh()->email);
    }

    public function test_admin_cannot_delete_self_via_user_policy_or_resource(): void
    {
        $this->assertTrue(class_exists(UserPolicy::class), 'UserPolicy must exist (Feature #4)');
        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $admin = $this->actingAsAdmin();
        $this->createAdminUser();

        $this->assertFalse(Gate::forUser($admin)->allows('delete', $admin));
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_cannot_demote_self_from_admin_role(): void
    {
        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $admin = $this->actingAsAdmin();
        $this->createAdminUser();

        $resourceClass = UserResource::class;
        $pages = $resourceClass::getPages();

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $admin->getRouteKey()])
                ->fillForm([
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'is_admin' => false,
                ])
                ->call('save');
        } else {
            Livewire::test($pages['index']->getPage())
                ->callTableAction('edit', $admin, [
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'is_admin' => false,
                ]);
        }

        $this->assertTrue($admin->fresh()->is_admin, 'An admin must never be able to demote themselves');
    }

    public function test_last_remaining_admin_cannot_be_deleted_or_demoted(): void
    {
        $this->assertTrue(class_exists(UserPolicy::class), 'UserPolicy must exist (Feature #4)');
        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        User::query()->where('is_admin', true)->update(['is_admin' => false]);
        $soleAdmin = $this->actingAsAdmin();

        $this->assertSame(1, User::where('is_admin', true)->count());
        $this->assertTrue(Gate::forUser($soleAdmin)->denies('delete', $soleAdmin));

        $pages = UserResource::getPages();

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $soleAdmin->getRouteKey()])
                ->assertFormFieldIsDisabled('is_admin')
                ->fillForm([
                    'name' => $soleAdmin->name,
                    'email' => $soleAdmin->email,
                    'is_admin' => false,
                ])
                ->call('save');
        } else {
            Livewire::test($pages['index']->getPage())
                ->callTableAction('edit', $soleAdmin, [
                    'name' => $soleAdmin->name,
                    'email' => $soleAdmin->email,
                    'is_admin' => false,
                ]);
        }

        $this->assertTrue($soleAdmin->fresh()->is_admin, 'The last remaining admin must never be demoted');
    }

    public function test_active_admin_theme_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $activeTheme = $this->createAdminTheme(['is_active' => true]);

        Livewire::withQueryParams(['theme' => $activeTheme->id])
            ->test(AdminThemeBuilder::class)
            ->callAction('deleteTheme')
            ->assertNotified('Không thể xóa giao diện đang được áp dụng');

        $this->assertDatabaseHas('admin_themes', ['id' => $activeTheme->id, 'is_active' => true]);
    }

    public function test_admin_theme_rejects_invalid_hex_color_and_duplicate_name(): void
    {
        $this->actingAsAdmin();
        $existing = $this->createAdminTheme(['name' => 'Theme Trùng Tên E2E']);

        Livewire::test(AdminThemeBuilder::class)
            ->fillForm([
                'name' => $existing->name,
                'brand' => 'Comora',
                'accent' => 'not-a-hex',
                'sidebar' => '#0f172a',
                'canvas' => '#f8fafc',
                'radius' => 'soft',
            ])
            ->call('save')
            ->assertHasFormErrors(['name' => 'unique', 'accent']);
    }

    public function test_deleting_category_with_children_is_blocked_without_deleting_row(): void
    {
        $this->actingAsAdmin();
        $parent = $this->createCategory(['name' => 'Danh mục Cha Có Con']);
        $child = $this->createCategory(['name' => 'Danh mục Con Bảo Vệ', 'parent_id' => $parent->id]);

        Livewire::test(EditCategory::class, ['record' => $parent->id])
            ->callAction('delete');

        $this->assertDatabaseHas('categories', ['id' => $parent->id]);
        $this->assertDatabaseHas('categories', ['id' => $child->id]);
    }

    public function test_deleting_category_with_assigned_products_is_blocked_without_deleting_row(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory(['name' => 'Danh mục Có Sản Phẩm']);
        $product = $this->createProduct($category);

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->callAction('delete');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'category_id' => $category->id]);
    }

    public function test_moving_category_beyond_depth_two_is_blocked(): void
    {
        $this->actingAsAdmin();
        $rootA = $this->createCategory(['name' => 'Gốc A']);
        $childA = $this->createCategory(['name' => 'Con A', 'parent_id' => $rootA->id]);
        $rootB = $this->createCategory(['name' => 'Gốc B']);

        Livewire::test(ManageCategories::class)
            ->call('moveCategory', $rootB->id, $childA->id, 'inside');

        $this->assertNull($rootB->fresh()->parent_id, 'Category tree depth must never exceed 2 levels');
    }

    public function test_deleting_brand_with_linked_forklift_models_is_blocked_without_deleting_row(): void
    {
        $this->actingAsAdmin();
        $brand = $this->createBrand(['is_partner' => false]);
        $model = $this->createForkliftModel($brand, '8FD25-LOCKED');

        Livewire::test(ManageBrands::class)
            ->callTableAction('delete', $brand);

        $this->assertDatabaseHas('brands', ['id' => $brand->id]);
        $this->assertDatabaseHas('forklift_models', ['id' => $model->id]);
    }

    public function test_creating_brand_with_duplicate_name_is_rejected(): void
    {
        $this->actingAsAdmin();
        $existing = $this->createBrand(['name' => 'Thương hiệu Trùng E2E']);

        Livewire::test(CreateBrand::class)
            ->fillForm([
                'name' => $existing->name,
                'is_partner' => false,
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);
    }

    public function test_order_rejects_invalid_status_and_payment_status(): void
    {
        $this->actingAsAdmin();
        $order = $this->createOrder(['status' => 'pending', 'payment_status' => 'pending']);

        $this->assertOrderEditHasErrors($order, [
            'status' => 'invalid_status_xyz',
            'payment_status' => 'invalid_payment_xyz',
        ], ['status', 'payment_status']);

        $order->refresh();
        $this->assertSame('pending', $order->status);
        $this->assertSame('pending', $order->payment_status);
    }

    public function test_order_rejects_negative_paid_vnd_and_monetary_amounts(): void
    {
        $this->actingAsAdmin();
        $order = $this->createOrder(['paid_vnd' => 0, 'subtotal_vnd' => 500000, 'total_vnd' => 500000]);

        $this->assertOrderEditHasErrors($order, [
            'paid_vnd' => -50000,
            'discount_vnd' => -1000,
            'shipping_vnd' => -500,
        ], ['paid_vnd']);

        $this->assertEquals(0, (float) $order->fresh()->paid_vnd);
    }

    public function test_product_rejects_duplicate_slug_and_duplicate_sku(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $existing = $this->createProduct($category);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Sản phẩm trùng slug và sku',
                'slug' => $existing->slug,
                'sku' => $existing->sku,
                'category_id' => $category->id,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique', 'sku' => 'unique']);
    }

    public function test_product_rejects_invalid_slug_format_and_negative_price_or_stock(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Sản phẩm dữ liệu sai',
                'slug' => 'INVALID SLUG!!',
                'category_id' => $category->id,
                'price_vnd' => -100,
                'stock_quantity' => -5,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug', 'price_vnd', 'stock_quantity']);
    }

    public function test_forklift_model_rejects_duplicate_brand_and_code_combination(): void
    {
        $this->actingAsAdmin();
        $brand = $this->createBrand(['is_partner' => false]);
        $existing = $this->createForkliftModel($brand, 'DUPLICATE-CODE-E2E');

        Livewire::test(ManageForkliftModels::class)
            ->callAction('create', [
                'brand_id' => $brand->id,
                'code' => $existing->code,
            ])
            ->assertHasActionErrors(['code']);
    }

    public function test_article_rejects_duplicate_slug_and_empty_required_fields(): void
    {
        $this->actingAsAdmin();
        $existing = $this->createArticle();

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'title' => '',
                'slug' => $existing->slug,
                'body' => '',
            ])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required', 'slug' => 'unique', 'body']);
    }

    public function test_future_scheduled_article_is_excluded_from_published_scope(): void
    {
        $future = $this->createArticle(['published_at' => now()->addDays(3)]);
        $draft = $this->createArticle(['published_at' => null]);

        $this->assertSame('Đã lên lịch', $future->publicationStatus());
        $this->assertSame('Bản nháp', $draft->publicationStatus());
        $this->assertFalse(Article::published()->whereKey($future->id)->exists());
        $this->assertFalse(Article::published()->whereKey($draft->id)->exists());
    }

    public function test_cross_user_media_file_view_and_delete_are_forbidden(): void
    {
        $owner = $this->createAdminUser();
        $otherAdmin = $this->createAdminUser();
        $nonAdmin = $this->createNonAdminUser();
        $media = $this->createMediaFile($owner);

        $this->assertFalse(Gate::forUser($otherAdmin)->allows('view', $media));
        $this->assertFalse(Gate::forUser($otherAdmin)->allows('delete', $media));
        $this->assertFalse(Gate::forUser($nonAdmin)->allows('view', $media));
        $this->assertFalse(Gate::forUser($nonAdmin)->allows('delete', $media));

        $this->actingAs($otherAdmin)
            ->get(route('admin.media.preview', $media))
            ->assertForbidden();
    }

    public function test_s3_disabled_hides_upload_actions_and_displays_vietnamese_unconfigured_banner(): void
    {
        $this->disableS3Storage();
        $this->actingAsAdmin();

        Livewire::test(ListMediaFiles::class)
            ->assertActionHidden('uploadPrivateFile')
            ->assertActionHidden('uploadImage')
            ->assertSee('S3');
    }

    public function test_unknown_theme_query_parameter_on_storefront_appearance_returns_404(): void
    {
        $this->actingAsAdmin();

        $this->get(StorefrontAppearance::getUrl(['theme' => 'non-existent-theme-xyz']))
            ->assertNotFound();
    }

    public function test_vietnamese_validation_messages_never_leak_raw_translation_keys_on_user_and_article_forms(): void
    {
        app()->setLocale('vi');
        $this->actingAsAdmin();

        $userPages = UserResource::getPages();
        $userComponent = isset($userPages['create'])
            ? Livewire::test($userPages['create']->getPage())
                ->fillForm([
                    'name' => '',
                    'email' => 'not-an-email',
                    'password' => 'short',
                    'password_confirmation' => 'mismatch',
                ])
                ->call('create')
                ->assertHasFormErrors(['name', 'email', 'password'])
            : Livewire::test($userPages['index']->getPage())
                ->callAction('create', [
                    'name' => '',
                    'email' => 'not-an-email',
                    'password' => 'short',
                    'password_confirmation' => 'mismatch',
                ])
                ->assertHasActionErrors(['name', 'email', 'password']);

        $this->assertNotEmpty($userComponent->errors()->all());

        foreach ($userComponent->errors()->all() as $error) {
            $this->assertStringNotContainsString('validation.', $error);
            $this->assertStringNotContainsString('field is required', $error);
        }

        $articleComponent = Livewire::test(CreateArticle::class)
            ->fillForm(['title' => '', 'slug' => 'BAD SLUG', 'body' => ''])
            ->call('create')
            ->assertHasFormErrors(['title', 'slug', 'body']);

        $this->assertNotEmpty($articleComponent->errors()->all());

        foreach ($articleComponent->errors()->all() as $error) {
            $this->assertStringNotContainsString('validation.', $error);
            $this->assertStringNotContainsString('field is required', $error);
        }
    }

    public function test_converting_quote_with_null_price_items_safely_defaults_unit_price_to_zero(): void
    {
        $this->actingAsAdmin();
        $quote = $this->createQuoteRequest([
            'status' => 'new',
            'customer_name' => 'Khách Hỏi Giá Liên Hệ',
        ], [
            ['product_name' => 'Động cơ xe nâng nhập khẩu', 'quantity' => 1, 'price_vnd' => null],
        ]);

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('convertToOrder', $quote)
            ->assertHasNoTableActionErrors();

        $order = Order::where('customer_name', 'Khách Hỏi Giá Liên Hệ')->latest('id')->firstOrFail();
        $item = $order->items()->sole();
        $this->assertEquals(0, (float) $item->unit_price_vnd);
        $this->assertEquals(0, (float) $item->total_vnd);
        $this->assertEquals(0, (float) $order->total_vnd);
    }

    public function test_operations_dashboard_renders_zero_counts_cleanly_in_empty_state(): void
    {
        $this->actingAsAdmin();

        QuoteRequest::query()->delete();
        Order::query()->delete();
        Product::query()->delete();
        Article::query()->delete();

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee('0')
            ->assertSee('Chưa có yêu cầu báo giá');
    }

    public function test_null_on_delete_inverse_relationships_return_null_cleanly_after_parent_deletion(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        $quote = $this->createQuoteRequest([], [[
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'price_vnd' => 500000,
        ]]);
        $quoteItem = $quote->items()->sole();

        $order = $this->createOrder([], [[
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'unit_price_vnd' => 500000,
            'total_vnd' => 500000,
        ]]);
        $orderItem = $order->items()->sole();

        $product->delete();

        $quoteItem->refresh();
        $orderItem->refresh();

        $this->assertNull($quoteItem->product_id);
        $this->assertNull($quoteItem->product);
        $this->assertNull($orderItem->product_id);
        $this->assertNull($orderItem->product);

        $owner = $this->createNonAdminUser();
        $media = $this->createMediaFile($owner);

        $owner->delete();
        $media->refresh();

        $this->assertNull($media->user_id);
        $this->assertNull($media->user);
    }
}
