<?php

namespace Tests\Feature;

use App\Admin\Permissions;
use App\Admin\Security\UserSessions;
use App\Filament\Pages\AccountActivities;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\RoleResource\Pages\ManageRoles;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\AccountActivity;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\Login;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\AdminTestCase;

class SecurityTest extends AdminTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1'));
        RateLimiter::clear('livewire-rate-limiter:'.sha1(RequestPasswordReset::class.'|request|127.0.0.1'));
    }

    private function enableMfa(User $user): string
    {
        $provider = AppAuthentication::make();
        $secret = $provider->generateSecret();
        $user->forceFill([
            'app_authentication_secret' => $secret,
            'app_authentication_recovery_codes' => array_map(Hash::make(...), ['recovery-code-1']),
        ])->save();

        return $secret;
    }

    public function test_sign_ins_are_audited_and_rate_limited(): void
    {
        $user = User::factory()->create(['staff_role' => 'sales', 'email' => 'login-audit@example.test']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        Livewire::test(Login::class)
            ->fillForm(['email' => 'nobody-here@example.test', 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);

        $rows = AccountActivity::query()->latest('id')->limit(3)->get()->reverse()->values();
        $this->assertSame(['login_failed', 'login_failed', 'login'], $rows->pluck('event')->all());
        $this->assertSame($user->id, $rows[0]->subject_id);
        $this->assertNull($rows[1]->subject_id);
        $this->assertSame('nobody-here@example.test', $rows[1]->subject_email);
        $this->assertSame($user->id, $rows[2]->actor_id);
        $this->assertSame('127.0.0.1', $rows[2]->ip_address);

        // Filament's login throttle: five attempts per minute and IP.
        auth()->logout();
        foreach (range(1, 3) as $attempt) {
            Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'wrong'])->call('authenticate');
        }
        $failures = AccountActivity::query()->where('event', 'login_failed')->where('subject_id', $user->id)->count();
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertNotified();
        $this->assertGuest();
        $this->assertSame($failures, AccountActivity::query()->where('event', 'login_failed')->where('subject_id', $user->id)->count());

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Livewire::test(AccountActivities::class)
            ->filterTable('category', 'sign_in')
            ->assertCanSeeTableRecords($rows)
            ->filterTable('category', 'changes')
            ->assertCanNotSeeTableRecords($rows)
            ->resetTableFilters()
            ->filterTable('event', ['login_failed'])
            ->assertCanSeeTableRecords($rows->take(2))
            ->assertCanNotSeeTableRecords($rows->slice(2));
        $this->get(AccountActivities::getUrl())->assertOk()
            ->assertSee('Đăng nhập thất bại')->assertSee('nobody-here@example.test')->assertSee('Không khớp tài khoản nào');
    }

    public function test_multi_factor_challenge_and_admin_reset(): void
    {
        $staff = User::factory()->create(['staff_role' => 'sales']);
        $secret = $this->enableMfa($staff);
        $this->assertTrue($staff->fresh()->hasMultiFactorAuthentication());
        $this->assertNotSame($secret, $staff->fresh()->getAttributes()['app_authentication_secret']);

        $login = Livewire::test(Login::class)
            ->fillForm(['email' => $staff->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertGuest();
        $login->set('data.multiFactor.app.code', '000000')->call('authenticate');
        $this->assertGuest();
        $login->set('data.multiFactor.app.code', AppAuthentication::make()->getCurrentCode($staff, $secret))
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($staff);
        auth()->logout();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)
            ->assertActionVisible(TestAction::make('resetMultiFactor')->table($staff))
            ->assertActionHidden(TestAction::make('resetMultiFactor')->table($admin))
            ->callAction(TestAction::make('resetMultiFactor')->table($staff))
            ->assertHasNoActionErrors();

        $staff->refresh();
        $this->assertFalse($staff->hasMultiFactorAuthentication());
        $this->assertNull($staff->getAppAuthenticationRecoveryCodes());
        $this->assertDatabaseHas('account_activities', ['subject_id' => $staff->id, 'event' => 'mfa_reset', 'actor_id' => $admin->id]);

        // Account managers who are not administrators cannot reset an administrator's MFA.
        $this->enableMfa($admin);
        $manager = User::factory()->create(['staff_role' => Role::create(['key' => 'mfa-managers', 'name' => 'Quản lý TK', 'permissions' => ['users.manage']])->key]);
        $this->actingAs($manager);
        Livewire::test(ManageUsers::class)->assertActionHidden(TestAction::make('resetMultiFactor')->table($admin));
    }

    public function test_enabling_mfa_from_the_profile_is_audited(): void
    {
        $staff = User::factory()->create(['staff_role' => 'sales']);
        $this->actingAs($staff);

        $this->get(EditProfile::getUrl())->assertOk()->assertSee('Đăng xuất khỏi các thiết bị khác');

        $staff->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret());
        $staff->saveAppAuthenticationSecret(null);

        $this->assertSame(['mfa_enabled', 'mfa_disabled'], AccountActivity::where('subject_id', $staff->id)->orderBy('id')->pluck('event')->all());
    }

    public function test_administrators_can_be_required_to_set_up_mfa(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $staff = User::factory()->create(['staff_role' => 'sales']);
        $setUpUrl = Filament::getSetUpRequiredMultiFactorAuthenticationUrl();

        $this->actingAs($admin)->get(OperationsDashboard::getUrl())->assertOk();

        config(['admin-security.require_mfa_for_admins' => true]);
        $this->actingAs($admin)->get(OperationsDashboard::getUrl())->assertRedirect($setUpUrl);
        $this->actingAs($admin)->get($setUpUrl)->assertOk();
        $this->actingAs($staff)->get(OperationsDashboard::getUrl())->assertOk();

        $this->enableMfa($admin);
        $this->actingAs($admin->fresh())->get(OperationsDashboard::getUrl())->assertOk();
    }

    public function test_password_reset_from_login_page_skips_inactive_accounts(): void
    {
        Notification::fake();
        $this->get(Filament::getLoginUrl())->assertOk()->assertSee(Filament::getRequestPasswordResetUrl(), false);

        $active = User::factory()->create(['staff_role' => 'sales']);
        $inactive = User::factory()->create(['staff_role' => 'sales']);
        $inactive->forceFill(['is_active' => false])->save();

        foreach ([$active, $inactive] as $user) {
            Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])->call('request')->assertNotified();
        }
        Notification::assertSentTo($active, ResetPasswordNotification::class);
        Notification::assertNotSentTo($inactive, ResetPasswordNotification::class);

        // A token issued before deactivation cannot be used either.
        $token = Password::broker()->createToken($inactive);
        Livewire::test(ResetPassword::class, ['email' => $inactive->email, 'token' => $token])
            ->fillForm(['password' => 'New-Secure-Pass-2026', 'passwordConfirmation' => 'New-Secure-Pass-2026'])
            ->call('resetPassword');
        $this->assertTrue(Hash::check('password', $inactive->fresh()->password));

        $token = Password::broker()->createToken($active);
        Livewire::test(ResetPassword::class, ['email' => $active->email, 'token' => $token])
            ->fillForm(['password' => 'weakpassword12', 'passwordConfirmation' => 'weakpassword12'])
            ->call('resetPassword')
            ->assertHasFormErrors(['password']);
        RateLimiter::clear('livewire-rate-limiter:'.sha1(ResetPassword::class.'|resetPassword|127.0.0.1'));
        Livewire::test(ResetPassword::class, ['email' => $active->email, 'token' => $token])
            ->fillForm(['password' => 'New-Secure-Pass-2026', 'passwordConfirmation' => 'New-Secure-Pass-2026'])
            ->call('resetPassword')
            ->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('New-Secure-Pass-2026', $active->fresh()->password));
        $this->assertDatabaseHas('account_activities', ['subject_id' => $active->id, 'event' => 'password_reset']);
    }

    public function test_password_policy_requires_mixed_case_and_numbers(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        foreach (['alllowercase-letters', 'NoDigitsInThisOne', 'Short1a'] as $weak) {
            Livewire::test(CreateUser::class)
                ->fillForm(['name' => 'Yếu', 'email' => 'weak-pass@example.test', 'staff_role' => 'sales', 'password' => $weak, 'password_confirmation' => $weak])
                ->call('create')
                ->assertHasFormErrors(['password']);
        }

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Mạnh', 'email' => 'strong-pass@example.test', 'staff_role' => 'sales', 'password' => 'Strong-Pass-2026', 'password_confirmation' => 'Strong-Pass-2026'])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'alllowercase-letters', 'passwordConfirmation' => 'alllowercase-letters', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasFormErrors(['password']);
    }

    public function test_administrator_forces_a_user_to_sign_out(): void
    {
        $staff = User::factory()->create(['staff_role' => 'sales']);
        Livewire::test(Login::class)->fillForm(['email' => $staff->email, 'password' => 'password', 'remember' => true])->call('authenticate');
        $this->assertAuthenticatedAs($staff);
        $authenticatedAt = session(UserSessions::AUTHENTICATED_AT);
        $this->assertIsInt($authenticatedAt);
        $rememberToken = $staff->fresh()->remember_token;

        $admin = User::factory()->create(['is_admin' => true]);
        $this->travel(5)->seconds();
        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)
            ->assertActionHidden(TestAction::make('forceLogout')->table($admin))
            ->callAction(TestAction::make('forceLogout')->table($staff))
            ->assertHasNoActionErrors();
        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])->assertActionVisible('forceLogout');

        $staff->refresh();
        $this->assertNotSame($rememberToken, $staff->remember_token);
        $this->assertNotNull($staff->sessions_invalidated_at);
        $this->assertDatabaseHas('account_activities', ['subject_id' => $staff->id, 'event' => 'sessions_revoked', 'actor_id' => $admin->id]);

        // The old session (signed in before the reset) is ended on its next request.
        auth()->guard()->forgetUser();
        $this->withSession([UserSessions::AUTHENTICATED_AT => $authenticatedAt, 'login_web_'.sha1('Illuminate\Auth\SessionGuard') => $staff->id]);
        $this->get(OperationsDashboard::getUrl())->assertRedirect(Filament::getLoginUrl());
        $this->assertGuest();

        // Signing in again works.
        $this->travel(5)->seconds();
        Livewire::test(Login::class)->fillForm(['email' => $staff->email, 'password' => 'password'])->call('authenticate');
        $this->get(OperationsDashboard::getUrl())->assertOk();
    }

    public function test_user_signs_out_other_devices_from_the_profile(): void
    {
        $staff = User::factory()->create(['staff_role' => 'sales']);
        $this->actingAs($staff);
        $hash = $staff->password;

        Livewire::test(EditProfile::class)
            ->callAction('logoutOtherDevices', ['password' => 'wrong-password'])
            ->assertHasActionErrors(['password']);
        $this->assertSame($hash, $staff->fresh()->password);

        Livewire::test(EditProfile::class)
            ->callAction('logoutOtherDevices', ['password' => 'password'])
            ->assertHasNoActionErrors()
            ->assertNotified('Đã đăng xuất khỏi các thiết bị khác.');

        $this->assertNotSame($hash, $staff->fresh()->password);
        $this->assertTrue(Hash::check('password', $staff->fresh()->password));
        $this->assertDatabaseHas('account_activities', ['subject_id' => $staff->id, 'event' => 'logout_others']);
        // The current session survives.
        $this->get(OperationsDashboard::getUrl())->assertOk();
    }

    public function test_role_changes_are_audited_with_name_snapshots(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $field = fn (string $permission): string => RoleResource::groupField(array_search(
            true,
            array_map(fn (array $group): bool => array_key_exists($permission, $group), array_values(Permissions::GROUPS)),
            true,
        ));

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Kiểm toán tạm', 'key' => 'kiem-toan', $field('dashboard.view') => ['dashboard.view']])
            ->call('create')
            ->assertHasNoFormErrors();
        $role = Role::where('key', 'kiem-toan')->sole();

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['name' => 'Kiểm toán', $field('dashboard.view') => [], $field('content.manage') => ['content.manage']])
            ->call('save')
            ->assertHasNoFormErrors();
        // Saving without changes is not recorded.
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])->call('save')->assertHasNoFormErrors();

        $staff = User::factory()->create(['staff_role' => 'sales']);
        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['staff_role' => 'kiem-toan'])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['staff_role' => 'sales'])->call('save')->assertHasNoFormErrors();

        Livewire::test(ManageRoles::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($role->fresh()))
            ->assertHasNoActionErrors();
        $this->assertModelMissing($role);

        $roleEvents = AccountActivity::where('subject_type', 'role')->where('subject_id', $role->id)->orderBy('id')->get();
        $this->assertSame(['role_created', 'role_updated', 'role_deleted'], $roleEvents->pluck('event')->all());
        $this->assertSame(['key' => 'kiem-toan', 'permissions' => ['dashboard.view']], $roleEvents[0]->details);
        $this->assertSame(['key' => 'kiem-toan', 'name' => ['Kiểm toán tạm', 'Kiểm toán'], 'added' => ['content.manage'], 'removed' => ['dashboard.view']], $roleEvents[1]->details);
        $this->assertSame('Kiểm toán', $roleEvents[2]->subject_name);
        $this->assertSame($admin->id, $roleEvents[2]->actor_id);

        $change = AccountActivity::where('subject_id', $staff->id)->where('event', 'role_changed')->orderBy('id')->first();
        $this->assertSame('Kiểm toán', $change->roleLabel('after'));

        Livewire::test(AccountActivities::class)
            ->filterTable('subject_type', 'role')
            ->assertCanSeeTableRecords($roleEvents)
            ->assertCanNotSeeTableRecords([$change]);
        $this->get(AccountActivities::getUrl())->assertOk()
            ->assertSee('Xóa vai trò')->assertSee('Vai trò · kiem-toan')
            ->assertSee(Permissions::label('content.manage'));
        $this->get(AccountActivities::getUrl().'?'.http_build_query(['tableFilters' => ['subject_type' => ['value' => 'user']], 'tableSearch' => $staff->email]))
            ->assertOk()->assertSee('Kiểm toán')->assertDontSee('>kiem-toan<', false);
    }
}
