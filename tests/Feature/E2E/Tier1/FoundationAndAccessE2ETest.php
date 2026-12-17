<?php

namespace Tests\Feature\E2E\Tier1;

use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\BrandResource;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\UserResource;
use App\Models\AdminTheme;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Policies\UserPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class FoundationAndAccessE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    public function test_vietnamese_validation_translations_return_vietnamese_messages_for_required_email_and_unique(): void
    {
        app()->setLocale('vi');
        $existing = $this->createAdminUser(['email' => 'existing-vi@example.test']);

        $validator = Validator::make(
            ['name' => '', 'email' => 'not-an-email', 'password' => '123'],
            ['name' => ['required'], 'email' => ['required', 'email'], 'password' => ['min:8']],
        );

        $this->assertTrue($validator->fails());

        foreach ($validator->errors()->all() as $message) {
            $this->assertStringNotContainsString('validation.', $message);
            $this->assertDoesNotMatchRegularExpression('/\b(The .* field is required|must be a valid email|must be at least)\b/i', $message);
        }

        $uniqueValidator = Validator::make(
            ['email' => $existing->email],
            ['email' => ['unique:users,email']],
        );

        $this->assertTrue($uniqueValidator->fails());
        $uniqueMessage = $uniqueValidator->errors()->first('email');
        $this->assertStringNotContainsString('validation.unique', $uniqueMessage);
        $this->assertStringNotContainsString('has already been taken', $uniqueMessage);
    }

    public function test_vietnamese_validation_messages_surface_on_product_form_submission(): void
    {
        app()->setLocale('vi');
        $this->actingAsAdmin();

        $component = Livewire::test(CreateProduct::class)
            ->fillForm(['name' => '', 'slug' => '', 'category_id' => null])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'category_id' => 'required']);

        $errors = $component->errors()->all();
        $this->assertNotEmpty($errors);

        foreach ($errors as $error) {
            $this->assertStringNotContainsString('validation.', $error);
            $this->assertStringNotContainsString('field is required', $error);
        }
    }

    public function test_admin_profile_page_is_enabled_and_accessible_for_authenticated_admin(): void
    {
        $admin = $this->actingAsAdmin(['name' => 'Quản trị viên Hồ sơ']);

        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->hasProfile(), 'AdminPanelProvider must enable ->profile() (Feature #3)');

        $profileUrl = $panel->getProfileUrl();
        $this->assertNotNull($profileUrl);

        $this->get($profileUrl)
            ->assertOk()
            ->assertSee($admin->name);
    }

    public function test_admin_can_update_own_profile_name_and_email(): void
    {
        $admin = $this->actingAsAdmin(['name' => 'Tên Cũ', 'email' => 'old-profile@example.test']);

        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->hasProfile(), 'AdminPanelProvider must enable ->profile() (Feature #3)');

        $profilePage = $panel->getProfilePage();
        $this->assertNotNull($profilePage);

        Livewire::test($profilePage)
            ->fillForm([
                'name' => 'Tên Quản Trị Mới',
                'email' => 'new-profile@example.test',
                'currentPassword' => 'password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $admin->refresh();
        $this->assertSame('Tên Quản Trị Mới', $admin->name);
        $this->assertSame('new-profile@example.test', $admin->email);
    }

    public function test_admin_can_update_own_profile_password_with_valid_current_password(): void
    {
        $admin = $this->actingAsAdmin(['name' => 'Quản trị Đổi Mật Khẩu']);

        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->hasProfile(), 'AdminPanelProvider must enable ->profile() (Feature #3)');

        $profilePage = $panel->getProfilePage();
        $this->assertNotNull($profilePage);

        Livewire::test($profilePage)
            ->fillForm([
                'name' => $admin->name,
                'email' => $admin->email,
                'currentPassword' => 'password',
                'password' => 'NewAdminPass123!',
                'passwordConfirmation' => 'NewAdminPass123!',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('NewAdminPass123!', $admin->fresh()->password));
    }

    public function test_user_resource_index_loads_and_lists_admin_and_staff_accounts(): void
    {
        $admin = $this->actingAsAdmin(['name' => 'Admin Chính']);
        $staff = $this->createNonAdminUser(['name' => 'Nhân viên Kho']);

        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $resourceClass = UserResource::class;
        $this->get($resourceClass::getUrl('index'))
            ->assertOk()
            ->assertSee($admin->name)
            ->assertSee($staff->name);
    }

    public function test_admin_can_create_new_admin_and_non_admin_user_via_user_resource(): void
    {
        $this->actingAsAdmin();

        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $resourceClass = UserResource::class;
        $pages = $resourceClass::getPages();
        $createPageClass = isset($pages['create']) ? $pages['create']->getPage() : $pages['index']->getPage();

        if (isset($pages['create'])) {
            Livewire::test($createPageClass)
                ->fillForm([
                    'name' => 'Quản trị Mới E2E',
                    'email' => 'new-admin-e2e@example.test',
                    'password' => 'SecretPass123!',
                    'password_confirmation' => 'SecretPass123!',
                    'is_admin' => true,
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        } else {
            Livewire::test($createPageClass)
                ->callAction('create', [
                    'name' => 'Quản trị Mới E2E',
                    'email' => 'new-admin-e2e@example.test',
                    'password' => 'SecretPass123!',
                    'password_confirmation' => 'SecretPass123!',
                    'is_admin' => true,
                ])
                ->assertHasNoActionErrors();
        }

        $created = User::where('email', 'new-admin-e2e@example.test')->sole();
        $this->assertSame('Quản trị Mới E2E', $created->name);
        $this->assertTrue($created->is_admin);
    }

    public function test_admin_can_edit_other_user_and_toggle_admin_flag(): void
    {
        $this->actingAsAdmin();
        $target = $this->createNonAdminUser(['name' => 'Nhân viên Ban Đầu']);

        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $resourceClass = UserResource::class;
        $pages = $resourceClass::getPages();

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $target->getRouteKey()])
                ->fillForm([
                    'name' => 'Nhân viên Đã Thăng Cấp',
                    'email' => $target->email,
                    'is_admin' => true,
                ])
                ->call('save')
                ->assertHasNoFormErrors();
        } else {
            Livewire::test($pages['index']->getPage())
                ->callTableAction('edit', $target, [
                    'name' => 'Nhân viên Đã Thăng Cấp',
                    'email' => $target->email,
                    'is_admin' => true,
                ])
                ->assertHasNoTableActionErrors();
        }

        $target->refresh();
        $this->assertSame('Nhân viên Đã Thăng Cấp', $target->name);
        $this->assertTrue($target->is_admin);
    }

    public function test_admin_can_delete_non_admin_and_other_admin_when_multiple_admins_exist(): void
    {
        $this->actingAsAdmin();
        $otherAdmin = $this->createAdminUser(['name' => 'Admin Phụ']);
        $staff = $this->createNonAdminUser(['name' => 'Nhân viên Xóa']);

        $this->assertTrue(class_exists(UserResource::class), 'UserResource must exist (Feature #4)');

        $resourceClass = UserResource::class;
        $indexPage = $resourceClass::getPages()['index']->getPage();

        Livewire::test($indexPage)
            ->callTableAction('delete', $staff)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('users', ['id' => $staff->id]);

        Livewire::test($indexPage)
            ->callTableAction('delete', $otherAdmin)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('users', ['id' => $otherAdmin->id]);
    }

    public function test_user_policy_authorizes_valid_admin_operations(): void
    {
        $this->assertTrue(class_exists(UserPolicy::class), 'UserPolicy must exist (Feature #4)');

        $admin = $this->createAdminUser();
        $otherAdmin = $this->createAdminUser();
        $staff = $this->createNonAdminUser();

        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($admin)->allows('create', User::class));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $staff));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $staff));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $otherAdmin));
    }

    public function test_admin_theme_builder_can_save_draft_and_apply_custom_theme(): void
    {
        $this->actingAsAdmin();

        $themeName = 'Giao diện Xanh E2E '.uniqid();

        $component = Livewire::test(AdminThemeBuilder::class)
            ->fillForm([
                'name' => $themeName,
                'brand' => 'Comora Ops',
                'logo' => null,
                'accent' => '#0f766e',
                'sidebar' => '#0f172a',
                'canvas' => '#f8fafc',
                'radius' => 'soft',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $theme = AdminTheme::where('name', $themeName)->sole();
        $this->assertFalse($theme->is_active);

        $component->call('applyTheme')->assertHasNoFormErrors();

        $theme->refresh();
        $this->assertTrue($theme->is_active);
        $this->assertSame('#0f766e', $theme->settings['accent'] ?? null);
    }

    public function test_admin_theme_builder_can_switch_back_to_follow_storefront(): void
    {
        $this->actingAsAdmin();
        $activeTheme = $this->createAdminTheme(['is_active' => true]);

        Livewire::withQueryParams(['theme' => $activeTheme->id])
            ->test(AdminThemeBuilder::class)
            ->call('followStorefront')
            ->assertHasNoErrors();

        $this->assertFalse($activeTheme->fresh()->is_active);
        $this->assertSame('storefront', StorefrontSetting::query()->value('options')['admin_theme'] ?? null);
    }

    public function test_admin_theme_builder_can_delete_unused_custom_theme(): void
    {
        $this->actingAsAdmin();
        $unusedTheme = $this->createAdminTheme(['is_active' => false]);

        Livewire::withQueryParams(['theme' => $unusedTheme->id])
            ->test(AdminThemeBuilder::class)
            ->callAction('deleteTheme')
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('admin_themes', ['id' => $unusedTheme->id]);
    }

    public function test_admin_theme_builder_guards_unsaved_changes_when_switching_themes(): void
    {
        $this->actingAsAdmin();
        $themeA = $this->createAdminTheme(['name' => 'Theme A Unsaved E2E']);
        $themeB = $this->createAdminTheme(['name' => 'Theme B Target E2E']);

        Livewire::withQueryParams(['theme' => $themeA->id])
            ->test(AdminThemeBuilder::class)
            ->set('data.name', 'Bản chỉnh sửa chưa lưu E2E')
            ->assertSet('hasChanges', true)
            ->call('switchTheme', $themeB->id)
            ->assertActionMounted('confirmSwitchTheme')
            ->assertSet('themeId', $themeA->id)
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSet('themeId', $themeB->id)
            ->assertSet('hasChanges', false);
    }

    public function test_admin_pages_render_cache_busted_theme_assets_and_noindex_header(): void
    {
        $this->actingAsAdmin();

        $response = $this->get(OperationsDashboard::getUrl());

        $response->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/tokens\.css\?v=[a-f0-9]+/', $html);
        $this->assertMatchesRegularExpression('/panel\.css\?v=[a-f0-9]+/', $html);
    }

    public function test_brand_and_article_edit_pages_do_not_leak_product_editor_form_class(): void
    {
        $this->actingAsAdmin();
        $brand = $this->createBrand();
        $article = $this->createArticle();

        $brandHtml = $this->get(BrandResource::getUrl('edit', ['record' => $brand]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('product-editor-form', $brandHtml);

        $articleHtml = $this->get(ArticleResource::getUrl('edit', ['record' => $article]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('product-editor-form', $articleHtml);
    }

    public function test_eloquent_inverse_relationships_resolve_for_catalog_models(): void
    {
        $category = $this->createCategory();
        $brand = $this->createBrand();
        $model = $this->createForkliftModel($brand, '8FD25-E2E');
        $product = $this->createProduct($category, ['brand_id' => $brand->id]);
        $product->forkliftModels()->attach($model->id);
        $variant = $this->createProductVariant($product, ['name' => 'Chuẩn 2.5 tấn']);

        $this->assertTrue($brand->products()->whereKey($product->id)->exists());
        $this->assertTrue($brand->forkliftModels()->whereKey($model->id)->exists());
        $this->assertTrue($model->products()->whereKey($product->id)->exists());
        $this->assertSame($product->id, $variant->product?->id);
    }

    public function test_eloquent_inverse_relationships_resolve_for_operations_and_media_models(): void
    {
        $owner = $this->createAdminUser();
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $variant = $this->createProductVariant($product);

        $quote = $this->createQuoteRequest([], [[
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'quantity' => 3,
            'price_vnd' => 300000,
        ]]);
        $quoteItem = $quote->items->firstOrFail();

        $order = $this->createOrder([], [[
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 2,
            'unit_price_vnd' => 450000,
            'total_vnd' => 900000,
        ]]);
        $orderItem = $order->items->firstOrFail();

        $media = $this->createMediaFile($owner);

        $this->assertSame($quote->id, $quoteItem->quoteRequest?->id);
        $this->assertSame($product->id, $quoteItem->product?->id);
        $this->assertSame($variant->id, $quoteItem->variant?->id);
        $this->assertSame($order->id, $orderItem->order?->id);
        $this->assertSame($product->id, $orderItem->product?->id);
        $this->assertSame($owner->id, $media->user?->id);
    }
}
