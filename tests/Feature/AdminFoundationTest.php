<?php

namespace Tests\Feature;

use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\AdminTheme;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\MediaFile;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Policies\UserPolicy;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\EditProfile;
use Filament\Auth\Pages\Login;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AdminTestCase;

class AdminFoundationTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_admin_defaults_to_light_and_keeps_the_theme_switcher(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertSame(ThemeMode::Light, $panel->getDefaultThemeMode());
        $this->assertTrue($panel->hasDarkMode());
        $this->assertTrue($panel->hasThemeSwitcher());
    }

    public static function proxyRequests(): array
    {
        return [
            'trusted proxy' => ['172.19.0.1', 'https'],
            'untrusted peer' => ['192.0.2.5', 'http'],
        ];
    }

    #[DataProvider('proxyRequests')]
    public function test_livewire_uses_https_only_for_the_configured_proxy(string $ip, string $scheme): void
    {
        config(['trustedproxy.proxies' => ['172.19.0.1']]);
        $host = 'admin.example.test';

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->get("http://{$host}/login", ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertSee('data-update-uri="'.$scheme.'://'.$host.'/livewire-', escape: false);
    }

    public static function adminDeepLinks(): array
    {
        return [
            'orders with table parameters' => ['/orders?perPage=25&search=DH-TEST'],
            'storefront editor' => ['/live-edit-storefront?theme=classic'],
            'storefront theme preview' => ['/storefront-theme-preview/classic?theme=classic'],
        ];
    }

    #[DataProvider('adminDeepLinks')]
    public function test_admin_login_resumes_the_requested_page(string $path): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $intended = url($path);

        $this->get($intended)
            ->assertRedirect(route('filament.admin.auth.login'))
            ->assertSessionHas('url.intended', $intended);
        $this->get(route('filament.admin.auth.login'))->assertOk();

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertSame($intended, session('url.intended'));

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect($intended);
        $this->assertNull(session('url.intended'));
        $this->get($intended)->assertOk();
    }

    public function test_login_does_not_grant_access_to_the_requested_admin_page(): void
    {
        $sales = User::factory()->create(['staff_role' => 'sales']);
        $intended = route('filament.admin.pages.account-activities');

        $this->get($intended)->assertRedirect(route('filament.admin.auth.login'));

        Livewire::test(Login::class)
            ->fillForm(['email' => $sales->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect($intended);

        $this->get($intended)->assertForbidden();
    }

    public function test_admin_can_access_and_update_profile_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Quản trị cũ']);
        $this->actingAs($admin);

        $this->get('/profile')
            ->assertOk();

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => 'Quản trị mới',
                'email' => $admin->email,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Quản trị mới', $admin->fresh()->name);
    }

    public function test_non_admin_cannot_access_profile_or_user_management(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        $this->get('/profile')->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();

        $this->assertFalse(Gate::forUser($member)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($member)->allows('create', User::class));
    }

    public function test_admin_can_list_search_filter_create_edit_and_delete_users(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Admin Chính', 'email' => 'primary-admin@example.com']);
        $staff = User::factory()->create(['is_admin' => false, 'name' => 'Nhân viên Kho', 'email' => 'warehouse@example.com']);
        $this->actingAs($admin);

        $this->get(UserResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Admin Chính')
            ->assertSee('Nhân viên Kho');

        Livewire::test(ManageUsers::class)
            ->searchTable('warehouse@example.com')
            ->assertCanSeeTableRecords([$staff])
            ->assertCanNotSeeTableRecords([$admin])
            ->searchTable('')
            ->filterTable('is_admin', true)
            ->assertCanSeeTableRecords([$admin])
            ->assertCanNotSeeTableRecords([$staff]);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Admin Thứ Hai',
                'email' => 'Second-Admin@Example.com',
                'is_admin' => true,
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::where('email', 'second-admin@example.com')->first();
        $this->assertNotNull($created);
        $this->assertTrue($created->is_admin);
        $this->assertTrue(Hash::check('StrongPassword123!', $created->password));

        $originalHash = $created->password;

        Livewire::test(EditUser::class, ['record' => $created->getRouteKey()])
            ->fillForm([
                'name' => 'Admin Thứ Hai Đã Sửa',
                'email' => $created->email,
                'is_admin' => true,
                'password' => '',
                'password_confirmation' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $created->refresh();
        $this->assertSame('Admin Thứ Hai Đã Sửa', $created->name);
        $this->assertSame($originalHash, $created->password);

        Livewire::test(EditUser::class, ['record' => $created->getRouteKey()])
            ->fillForm([
                'name' => $created->name,
                'email' => $created->email,
                'is_admin' => false,
                'password' => 'UpdatedPassword456!',
                'password_confirmation' => 'UpdatedPassword456!',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $created->refresh();
        $this->assertFalse($created->is_admin);
        $this->assertTrue(Hash::check('UpdatedPassword456!', $created->password));

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($created))
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    public function test_admin_cannot_delete_or_demote_self_or_last_remaining_admin(): void
    {
        User::query()->where('is_admin', true)->update(['is_admin' => false]);

        $soleAdmin = User::factory()->create(['is_admin' => true, 'name' => 'Quản trị duy nhất']);
        $this->actingAs($soleAdmin);

        // Self-delete blocked in policy & UI
        $this->assertFalse(Gate::forUser($soleAdmin)->allows('delete', $soleAdmin));

        Livewire::test(ManageUsers::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($soleAdmin));

        Livewire::test(EditUser::class, ['record' => $soleAdmin->getRouteKey()])
            ->assertActionHidden(DeleteAction::class)
            ->set('data.is_admin', false)
            ->call('save');

        $this->assertTrue($soleAdmin->fresh()->is_admin);

        // Last-admin delete blocked in policy even if evaluated with another actor
        $policy = new UserPolicy;
        $otherActor = new User(['name' => 'Actor', 'email' => 'actor@example.com']);
        $otherActor->id = $soleAdmin->id + 999;
        $otherActor->is_admin = true;
        $this->assertFalse($policy->delete($otherActor, $soleAdmin));
        $this->assertTrue(UserResource::isProtectedAdmin($soleAdmin, $otherActor));

        // When a second admin exists, deleting the second admin IS allowed, but self-delete/self-demote remains blocked
        $secondAdmin = User::factory()->create(['is_admin' => true, 'name' => 'Quản trị phụ']);
        $this->assertTrue(Gate::forUser($soleAdmin)->allows('delete', $secondAdmin));
        $this->assertFalse(Gate::forUser($soleAdmin)->allows('delete', $soleAdmin));
        $this->assertTrue(UserResource::isProtectedAdmin($soleAdmin, $soleAdmin));
        $this->assertFalse(UserResource::isProtectedAdmin($secondAdmin, $soleAdmin));

        Livewire::test(EditUser::class, ['record' => $soleAdmin->getRouteKey()])
            ->set('data.is_admin', false)
            ->call('save');

        $this->assertTrue($soleAdmin->fresh()->is_admin);

        // Atomic delete guard also blocks self-delete and last-admin delete directly (TOCTOU race protection)
        $this->assertFalse(UserResource::deleteRecordWithGuard($soleAdmin));
        $this->assertDatabaseHas('users', ['id' => $soleAdmin->id]);

        $this->assertTrue(UserResource::deleteRecordWithGuard($secondAdmin));
        $this->assertDatabaseMissing('users', ['id' => $secondAdmin->id]);

        // Now $soleAdmin is again the last admin; even if called by another actor, atomic guard blocks deletion
        $this->actingAs($otherActor);
        $this->assertFalse(UserResource::deleteRecordWithGuard($soleAdmin));
        $this->assertDatabaseHas('users', ['id' => $soleAdmin->id]);
    }

    public function test_user_resource_rejects_case_insensitive_duplicate_emails_on_create_and_edit(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'name' => 'Admin Chính',
            'email' => 'admin-case@example.com',
        ]);
        $otherUser = User::factory()->create([
            'is_admin' => false,
            'name' => 'Nhân viên Khác',
            'email' => 'other-user@example.com',
        ]);
        $this->actingAs($admin);

        // CreateUser with uppercase duplicate email must fail validation cleanly (no SQLSTATE[23505])
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Trùng Email Hoa',
                'email' => 'ADMIN-CASE@EXAMPLE.COM',
                'is_admin' => false,
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
            ])
            ->call('create')
            ->assertHasFormErrors(['email']);

        // CreateUser with mixed-case + surrounding whitespace duplicate email must also fail validation cleanly
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Trùng Email Khoảng Trắng',
                'email' => '  Admin-Case@Example.com  ',
                'is_admin' => false,
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
            ])
            ->call('create')
            ->assertHasFormErrors(['email']);

        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['admin-case@example.com'])->count());

        // EditUser changing another user's email to uppercase duplicate must fail validation cleanly
        Livewire::test(EditUser::class, ['record' => $otherUser->getRouteKey()])
            ->fillForm([
                'name' => $otherUser->name,
                'email' => 'ADMIN-CASE@EXAMPLE.COM',
                'is_admin' => false,
                'password' => '',
                'password_confirmation' => '',
            ])
            ->call('save')
            ->assertHasFormErrors(['email']);

        // EditUser with mixed-case + whitespace duplicate email must also fail validation cleanly
        Livewire::test(EditUser::class, ['record' => $otherUser->getRouteKey()])
            ->fillForm([
                'name' => $otherUser->name,
                'email' => '  Admin-Case@Example.com  ',
                'is_admin' => false,
                'password' => '',
                'password_confirmation' => '',
            ])
            ->call('save')
            ->assertHasFormErrors(['email']);

        $this->assertSame('other-user@example.com', $otherUser->fresh()->email);

        // EditUser keeping its own email in uppercase should succeed and normalize to lowercase
        Livewire::test(EditUser::class, ['record' => $otherUser->getRouteKey()])
            ->fillForm([
                'name' => 'Nhân viên Đã Đổi Tên',
                'email' => 'OTHER-USER@EXAMPLE.COM',
                'is_admin' => false,
                'password' => '',
                'password_confirmation' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('other-user@example.com', $otherUser->fresh()->email);
        $this->assertSame('Nhân viên Đã Đổi Tên', $otherUser->fresh()->name);
    }

    public function test_admin_theme_builder_deletes_unused_theme_blocks_active_theme_and_guards_unsaved_changes(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        AdminTheme::where('is_active', true)->update(['is_active' => false]);

        $activeTheme = AdminTheme::create([
            'name' => 'Giao diện đang dùng',
            'settings' => [
                'brand' => 'Comora Active',
                'logo' => null,
                'accent' => '#d95b16',
                'sidebar' => '#141d2e',
                'canvas' => '#f5f6f8',
                'radius' => 'soft',
            ],
            'is_active' => true,
        ]);

        $unusedTheme = AdminTheme::create([
            'name' => 'Giao diện nháp',
            'settings' => [
                'brand' => 'Comora Draft',
                'logo' => null,
                'accent' => '#2563eb',
                'sidebar' => '#0f172a',
                'canvas' => '#f8fafc',
                'radius' => 'round',
            ],
            'is_active' => false,
        ]);

        // 1. Active theme cannot be deleted
        Livewire::withQueryParams(['theme' => $activeTheme->id])
            ->test(AdminThemeBuilder::class)
            ->assertActionVisible('deleteTheme')
            ->callAction('deleteTheme')
            ->assertNotified('Không thể xóa giao diện đang được áp dụng');

        $this->assertDatabaseHas('admin_themes', ['id' => $activeTheme->id]);

        // 2. Unsaved changes guard when switching themes
        Livewire::withQueryParams(['theme' => $activeTheme->id])
            ->test(AdminThemeBuilder::class)
            ->assertSet('hasChanges', false)
            ->set('data.brand', 'Comora Unsaved Edit')
            ->assertSet('hasChanges', true)
            ->call('switchTheme', $unusedTheme->id)
            ->assertActionMounted('confirmSwitchTheme')
            ->assertSet('themeId', $activeTheme->id)
            ->callMountedAction()
            ->assertSet('themeId', $unusedTheme->id)
            ->assertSet('hasChanges', false);

        // 3. Clean switch does not mount confirmation modal, and saving draft clears hasChanges
        Livewire::withQueryParams(['theme' => $unusedTheme->id])
            ->test(AdminThemeBuilder::class)
            ->call('switchTheme', $activeTheme->id)
            ->assertSet('themeId', $activeTheme->id)
            ->set('data.brand', 'Comora Draft Saved')
            ->assertSet('hasChanges', true)
            ->call('save')
            ->assertSet('hasChanges', false);

        // 4. Deleting unused theme succeeds and falls back to active theme
        Livewire::withQueryParams(['theme' => $unusedTheme->id])
            ->test(AdminThemeBuilder::class)
            ->assertActionVisible('deleteTheme')
            ->callAction('deleteTheme')
            ->assertNotified('Đã xóa giao diện "Giao diện nháp"')
            ->assertSet('themeId', $activeTheme->id)
            ->assertSet('hasChanges', false);

        $this->assertDatabaseMissing('admin_themes', ['id' => $unusedTheme->id]);

        // 5. New theme mode hides deleteTheme action
        Livewire::withQueryParams(['theme' => ''])
            ->test(AdminThemeBuilder::class)
            ->assertSet('themeId', null)
            ->assertActionHidden('deleteTheme');
    }

    public function test_vietnamese_validation_translations_are_used_under_vi_locale(): void
    {
        $previousLocale = app()->getLocale();
        app()->setLocale('vi');

        try {
            $existing = User::factory()->create(['email' => 'taken-vi@example.com']);

            $validator = Validator::make([
                'name' => '',
                'email' => $existing->email,
                'password' => 'short',
                'password_confirmation' => 'mismatch',
            ], [
                'name' => ['required', 'string'],
                'email' => ['required', 'email', 'unique:users,email'],
                'password' => ['required', 'min:12', 'confirmed'],
            ]);

            $this->assertTrue($validator->fails());

            $errors = $validator->errors();
            $this->assertStringContainsString('họ và tên', $errors->first('name'));
            $this->assertStringContainsString('không được để trống', $errors->first('name'));
            $this->assertStringContainsString('đã tồn tại', $errors->first('email'));
            $this->assertStringContainsString('mật khẩu', $errors->first('password'));

            foreach ($errors->all() as $message) {
                $this->assertStringNotContainsString('field is required', $message);
                $this->assertStringNotContainsString('has already been taken', $message);
                $this->assertStringNotContainsString('must be at least', $message);
            }
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    public function test_eloquent_inverse_relationships_resolve_persisted_records(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Phụ tùng động cơ', 'slug' => 'phu-tung-dong-co-m1']);
        $brand = Brand::create(['name' => 'Toyota M1', 'is_partner' => true]);
        $forkliftModel = ForkliftModel::create(['brand_id' => $brand->id, 'code' => '8FD25-M1']);

        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Lọc dầu động cơ M1',
            'slug' => 'loc-dau-dong-co-m1',
            'sku' => 'SKU-M1-001',
            'price_vnd' => 450000,
            'is_published' => true,
        ]);
        $product->forkliftModels()->attach($forkliftModel->id);

        $variant = $product->variants()->create([
            'name' => 'Loại tiêu chuẩn',
            'sku' => 'SKU-M1-001-STD',
            'price_vnd' => 450000,
            'stock_quantity' => 10,
            'sort_order' => 1,
            'combination_key' => 'loai:tieu-chuan',
        ]);

        $quote = QuoteRequest::create([
            'reference' => 'BG-M1-001',
            'customer_name' => 'Công ty Kiểm thử',
            'phone' => '0909123456',
            'topic' => 'Báo giá phụ tùng',
            'status' => 'new',
        ]);

        $quoteItem = $quote->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'quantity' => 2,
            'price_vnd' => 450000,
        ]);

        $quoteItemWithoutLinks = $quote->items()->create([
            'product_id' => null,
            'product_variant_id' => null,
            'product_name' => 'Sản phẩm tự do',
            'quantity' => 1,
        ]);

        $order = Order::create([
            'number' => 'DH-M1-001',
            'customer_name' => 'Công ty Kiểm thử',
            'phone' => '0909123456',
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal_vnd' => 900000,
            'total_vnd' => 900000,
            'ordered_at' => now(),
        ]);

        $orderItem = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 2,
            'unit_price_vnd' => 450000,
            'total_vnd' => 900000,
        ]);

        $mediaFile = new MediaFile([
            'object_key' => 'uploads/m1-test.jpg',
            'original_name' => 'm1-test.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
            'is_public' => true,
        ]);
        $mediaFile->user_id = $user->id;
        $mediaFile->save();

        // Assert all 10 inverse relationships
        $this->assertTrue($brand->products->contains($product));
        $this->assertTrue($brand->forkliftModels->contains($forkliftModel));
        $this->assertTrue($forkliftModel->products->contains($product));
        $this->assertTrue($variant->product->is($product));
        $this->assertTrue($quoteItem->quoteRequest->is($quote));
        $this->assertTrue($quoteItem->product->is($product));
        $this->assertTrue($quoteItem->variant->is($variant));
        $this->assertNull($quoteItemWithoutLinks->product);
        $this->assertNull($quoteItemWithoutLinks->variant);
        $this->assertTrue($orderItem->order->is($order));
        $this->assertTrue($orderItem->product->is($product));
        $this->assertTrue($mediaFile->user->is($user));
    }

    public function test_admin_assets_include_cache_busting_query_strings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        $html = $this->get(AdminThemeBuilder::getUrl())
            ->assertOk()
            ->getContent();

        foreach ([
            'themes/admin/tokens.css?v=',
            'themes/admin/panel.css?v=',
            'themes/admin/media-preview.css?v=',
            'themes/admin/media-preview.js?v=',
            'themes/admin/upload-image-crop.js?v=',
            'catalog/menu-icons.css?v=',
        ] as $asset) {
            $this->assertStringContainsString($asset, $html);
        }
    }
}
