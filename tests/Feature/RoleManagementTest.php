<?php

namespace Tests\Feature;

use App\Admin\Permissions;
use App\Filament\Pages\AccountActivities;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\StorefrontContacts;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\RoleResource\Pages\ManageRoles;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\AccountActivity;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\AdminTestCase;

class RoleManagementTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_administrator_creates_edits_and_deletes_a_custom_role(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(RoleResource::getUrl())->assertOk()->assertSee('Bán hàng');

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Biên tập viên', 'key' => 'admin',
                RoleResource::groupField($this->groupIndex('content.manage')) => ['content.manage'],
            ])
            ->call('create')
            ->assertHasFormErrors(['key']);

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Biên tập viên', 'key' => 'bien-tap', 'description' => 'Viết bài',
                RoleResource::groupField($this->groupIndex('content.manage')) => ['content.manage', 'storefront.manage'],
                RoleResource::groupField($this->groupIndex('dashboard.view')) => ['dashboard.view'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::where('key', 'bien-tap')->sole();
        $this->assertFalse($role->is_system);
        $this->assertEqualsCanonicalizing(['dashboard.view', 'content.manage', 'storefront.manage'], $role->permissions);

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormFieldDisabled('key')
            ->assertFormSet([RoleResource::groupField($this->groupIndex('content.manage')) => ['content.manage', 'storefront.manage']])
            ->fillForm([
                'name' => 'Biên tập nội dung', 'key' => 'doi-ma',
                RoleResource::groupField($this->groupIndex('content.manage')) => ['content.manage'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $role->refresh();
        $this->assertSame('bien-tap', $role->key);
        $this->assertSame('Biên tập nội dung', $role->name);
        $this->assertEqualsCanonicalizing(['dashboard.view', 'content.manage'], $role->permissions);

        Livewire::test(ManageRoles::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($role))
            ->assertHasNoActionErrors();
        $this->assertModelMissing($role);
    }

    public function test_a_custom_role_grants_exactly_its_permissions(): void
    {
        $role = $this->role('noi-dung', ['content.manage', 'storefront.manage']);
        $user = User::factory()->create(['staff_role' => $role->key]);
        $this->actingAs($user);

        $this->get(ArticleResource::getUrl())->assertOk();
        $this->get(StorefrontContacts::getUrl())->assertOk();
        $this->get(route('admin.storefront-live.show'))->assertSuccessful();
        $this->get(ProductResource::getUrl())->assertForbidden();
        $this->get(OrderResource::getUrl())->assertForbidden();
        $this->get(UserResource::getUrl())->assertForbidden();
        $this->get(RoleResource::getUrl())->assertForbidden();
        $this->get(AccountActivities::getUrl())->assertForbidden();
        $this->get(OperationsDashboard::getUrl())->assertOk()->assertDontSee('Số liệu vận hành');

        $role->update(['permissions' => ['content.manage', 'dashboard.view', 'activity.view']]);
        $this->actingAs($user->fresh());

        $this->get(StorefrontContacts::getUrl())->assertForbidden();
        $this->get(AccountActivities::getUrl())->assertOk();
        $this->get(OperationsDashboard::getUrl())->assertOk()->assertSee('Số liệu vận hành');
    }

    public function test_role_managers_cannot_grant_permissions_they_do_not_hold(): void
    {
        $manager = $this->role('quan-ly-quyen', ['roles.manage', 'catalog.manage', 'media.manage']);
        $this->actingAs(User::factory()->create(['staff_role' => $manager->key]));
        $catalogGroup = RoleResource::groupField($this->groupIndex('catalog.manage'));
        $ordersGroup = RoleResource::groupField($this->groupIndex('orders.refund'));
        $systemGroup = RoleResource::groupField($this->groupIndex('roles.manage'));

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Leo quyền', 'key' => 'leo-quyen', $ordersGroup => ['orders.refund']])
            ->call('create')
            ->assertHasFormErrors([$ordersGroup.'.0']);
        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Leo quyền', 'key' => 'leo-quyen', $systemGroup => ['roles.manage']])
            ->call('create')
            ->assertHasFormErrors([$systemGroup.'.0']);
        $this->assertDatabaseMissing('roles', ['key' => 'leo-quyen']);

        // The server-side merge refuses the same grants even if the option checks are bypassed.
        foreach ([[$ordersGroup, 'orders.refund'], [$systemGroup, 'roles.manage']] as [$field, $permission]) {
            try {
                RoleResource::mergePermissions([$field => [$permission]]);
                $this->fail("{$permission} should not be grantable");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('data.'.$field, $exception->errors());
            }
        }

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Kho ảnh', 'key' => 'kho-anh', $catalogGroup => ['media.manage']])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(['media.manage'], Role::where('key', 'kho-anh')->sole()->permissions);

        // Roles holding more than the manager may grant (including the manager's own) are read-only to them.
        $this->get(RoleResource::getUrl('edit', ['record' => Role::where('key', 'sales')->sole()]))->assertForbidden();
        $this->get(RoleResource::getUrl('edit', ['record' => $manager]))->assertForbidden();
        $this->get(RoleResource::getUrl('edit', ['record' => Role::where('key', 'kho-anh')->sole()]))->assertOk();
    }

    public function test_account_managers_cannot_escalate_through_user_accounts(): void
    {
        $manager = $this->role('nhan-su', ['users.manage', 'catalog.manage', 'media.manage']);
        $actor = User::factory()->create(['staff_role' => $manager->key]);
        $this->actingAs($actor);
        $admin = User::factory()->create(['is_admin' => true]);
        $sales = User::factory()->create(['staff_role' => 'sales']);
        $catalog = $this->role('danh-muc', ['catalog.manage']);
        $staff = User::factory()->create(['staff_role' => $catalog->key]);

        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $sales]))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $actor]))->assertForbidden();

        Livewire::test(CreateUser::class)
            ->assertFormFieldHidden('is_admin')
            ->fillForm([
                'name' => 'Nhân viên mới', 'email' => 'escalate@example.test', 'staff_role' => 'warehouse',
                'password' => 'Test-Staff-Roles-2026!', 'password_confirmation' => 'Test-Staff-Roles-2026!',
            ])
            ->call('create')
            ->assertHasFormErrors(['staff_role']);

        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['staff_role' => $manager->key])
            ->call('save')
            ->assertHasFormErrors(['staff_role']);
        $this->assertSame($catalog->key, $staff->fresh()->staff_role);

        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->set('data.is_admin', true)
            ->call('save');
        $this->assertFalse($staff->fresh()->is_admin);

        Livewire::test(ManageUsers::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($admin))
            ->callAction(TestAction::make(DeleteAction::class)->table($staff))
            ->assertHasNoActionErrors();
        $this->assertModelMissing($staff);
    }

    public function test_system_roles_and_roles_in_use_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $sales = Role::where('key', 'sales')->sole();
        $used = $this->role('dang-dung', ['catalog.manage']);
        User::factory()->create(['staff_role' => $used->key]);

        Livewire::test(ManageRoles::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($sales))
            ->callAction(TestAction::make(DeleteAction::class)->table($used))
            ->assertNotified('Không thể xóa vai trò đang được gán cho tài khoản. Hãy chuyển các tài khoản sang vai trò khác trước.');
        $this->assertModelExists($used);
        $this->assertFalse(RoleResource::deleteRecordWithGuard($sales));
        $this->assertModelExists($sales);

        // System role permissions stay editable; the key does not.
        $group = RoleResource::groupField($this->groupIndex('quotes.manage'));
        Livewire::test(EditRole::class, ['record' => $sales->getRouteKey()])
            ->assertActionHidden(DeleteAction::class)
            ->fillForm([$group => ['quotes.manage', 'quotes.export']])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertContains('quotes.export', $sales->fresh()->permissions);
        $this->assertSame('sales', $sales->fresh()->key);
    }

    public function test_inactive_accounts_cannot_sign_in_and_lose_their_session(): void
    {
        $user = User::factory()->create(['staff_role' => 'sales']);
        $user->forceFill(['is_active' => false])->save();

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);

        $user->forceFill(['is_active' => true])->save();
        $this->freezeSecond();
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertEquals(now(), $user->fresh()->last_login_at);

        // An existing session ends on the next request after deactivation.
        $user->forceFill(['is_active' => false])->save();
        $this->actingAs($user->fresh());
        $this->get(OperationsDashboard::getUrl())->assertRedirect(route('filament.admin.auth.login'));
        $this->assertGuest();
    }

    public function test_administrator_deactivates_and_reactivates_accounts_with_guards(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        User::query()->where('is_admin', true)->whereKeyNot($admin->getKey())->update(['is_active' => false]);
        $this->actingAs($admin);
        $staff = User::factory()->create(['staff_role' => 'warehouse']);

        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertFalse($staff->fresh()->is_active);
        Livewire::test(ManageUsers::class)
            ->filterTable('is_active', false)
            ->assertCanSeeTableRecords([$staff])
            ->assertCanNotSeeTableRecords([$admin]);

        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['is_active' => true])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($staff->fresh()->is_active);
        $this->assertSame(['deactivated', 'activated'], AccountActivity::where('subject_id', $staff->id)->orderBy('id')->pluck('event')->all());

        // Self-deactivation is refused even when another active administrator exists.
        $other = User::factory()->create(['is_admin' => true]);
        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->assertFormFieldDisabled('is_active')
            ->set('data.is_active', false)
            ->call('save');
        $this->assertTrue($admin->fresh()->isActive());

        $this->assertFalse(User::isLastActiveAdmin($admin->fresh()));
        $other->forceFill(['is_active' => false])->save();
        $this->assertTrue(User::isLastActiveAdmin($admin->fresh()));
        $this->assertFalse(User::isLastActiveAdmin($other->fresh()));
        $this->assertSame('Không thể vô hiệu hóa quản trị viên cuối cùng đang hoạt động.', UserResource::deactivationError($admin->fresh(), null));
    }

    public function test_seeder_restores_missing_system_roles_without_overwriting_edits(): void
    {
        $sales = Role::where('key', 'sales')->sole();
        $sales->update(['name' => 'Kinh doanh', 'permissions' => ['quotes.manage']]);
        User::query()->where('staff_role', 'accounting')->update(['staff_role' => null]);
        Role::where('key', 'accounting')->delete();

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(['Kinh doanh', ['quotes.manage']], [$sales->fresh()->name, $sales->fresh()->permissions]);
        $accounting = Role::where('key', 'accounting')->sole();
        $this->assertTrue($accounting->is_system);
        $this->assertSame(Permissions::SYSTEM_ROLES['accounting']['permissions'], $accounting->permissions);
        $this->assertSame(1, Role::where('key', 'warehouse')->count());
    }

    private function role(string $key, array $permissions): Role
    {
        return Role::create(['key' => $key, 'name' => 'Vai trò '.$key, 'permissions' => $permissions]);
    }

    private function groupIndex(string $permission): int
    {
        foreach (array_values(Permissions::GROUPS) as $index => $group) {
            if (array_key_exists($permission, $group)) {
                return $index;
            }
        }

        $this->fail("Unknown permission {$permission}");
    }
}
