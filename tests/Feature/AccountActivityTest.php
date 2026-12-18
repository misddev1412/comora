<?php

namespace Tests\Feature;

use App\Admin\CreateAccount;
use App\Filament\Pages\AccountActivities;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\AccountActivity;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use RuntimeException;
use Tests\AdminTestCase;

class AccountActivityTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_account_lifecycle_preserves_roles_and_actor_after_deletions(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['is_admin' => true, 'email' => 'audit-actor@example.test']);
        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)->assertActionVisible('accountActivities');
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Nhân viên thử nhật ký',
                'email' => 'audit-subject@example.test',
                'staff_role' => 'sales',
                'password' => 'Audit-Staff-Password-2026!',
                'password_confirmation' => 'Audit-Staff-Password-2026!',
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $staff = User::where('email', 'audit-subject@example.test')->sole();
        $edit = Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()]);
        $edit->fillForm(['staff_role' => 'accounting'])->call('save')->assertHasNoFormErrors();
        $edit->fillForm(['is_admin' => true])->call('save')->assertHasNoFormErrors();
        $edit->fillForm(['is_admin' => false, 'staff_role' => null])->call('save')->assertHasNoFormErrors();
        $edit->fillForm(['name' => 'Tên nhân viên sau khi đổi'])->call('save')->assertHasNoFormErrors();

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($staff))
            ->assertHasNoActionErrors();

        $otherAdmin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($otherAdmin);
        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->callAction(DeleteAction::class)
            ->assertHasNoActionErrors();
        $this->assertModelMissing($staff);
        $this->assertModelMissing($admin);

        $events = AccountActivity::where('subject_id', $staff->id)->orderBy('id')->get();
        $this->assertSame([
            ['created', null, 'sales'],
            ['role_changed', 'sales', 'accounting'],
            ['role_changed', 'accounting', 'admin'],
            ['role_changed', 'admin', 'none'],
            ['deleted', 'none', null],
        ], $events->map(fn (AccountActivity $event): array => [$event->event, $event->role_before, $event->role_after])->all());
        foreach ($events as $event) {
            $this->assertSame($admin->id, $event->actor_id);
            $this->assertSame($admin->name, $event->actor_name);
            $this->assertSame($admin->email, $event->actor_email);
            $this->assertSame($staff->email, $event->subject_email);
            $this->assertSame(now()->format('Y-m-d H:i:s'), $event->created_at->format('Y-m-d H:i:s'));
        }

        $this->get(AccountActivities::getUrl())->assertOk()->assertSee($staff->email)
            ->assertSee('Không có quyền vào admin')->assertSee('Kế toán')
            ->assertDontSee('Audit-Staff-Password-2026!');
        Livewire::test(AccountActivities::class)
            ->searchTable($staff->email)
            ->assertCanSeeTableRecords($events)
            ->filterTable('event', 'role_changed')
            ->assertCanSeeTableRecords([$events[1], $events[2], $events[3]])
            ->assertCanNotSeeTableRecords([$events[0], $events[4]]);
        Livewire::test(AccountActivities::class)
            ->searchTable($admin->email)
            ->assertCanSeeTableRecords($events);
    }

    public function test_rejected_account_actions_do_not_create_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->set('data.is_admin', false)
            ->call('save');
        $this->assertTrue($admin->fresh()->is_admin);
        $this->assertDatabaseMissing('account_activities', ['subject_id' => $admin->id]);

        $page = Livewire::test(AccountActivities::class)->assertOk();
        $this->actingAs(User::factory()->create(['staff_role' => 'sales']));
        $page->call('$refresh')->assertForbidden();
    }

    public function test_artisan_account_creation_records_its_source_without_credentials(): void
    {
        $email = 'audit-cli@example.test';
        $this->artisan('comora:make-admin', ['email' => $email])
            ->expectsQuestion('Tên quản trị viên', 'Quản trị Artisan')
            ->expectsQuestion('Mật khẩu (tối thiểu 12 ký tự)', 'Artisan-Audit-Password-2026!')
            ->assertSuccessful();

        $user = User::where('email', $email)->sole();
        $event = AccountActivity::where('subject_id', $user->id)->sole();
        $this->assertNull($event->actor_id);
        $this->assertNull($event->actor_email);
        $this->assertSame('Artisan (comora:make-admin)', $event->actor_name);
        $this->assertNull($event->role_before);
        $this->assertSame('admin', $event->role_after);
        $this->assertStringNotContainsString('Artisan-Audit-Password-2026!', $event->toJson());
        $this->assertStringNotContainsString($user->password, $event->toJson());
    }

    public function test_account_creation_rolls_back_when_the_history_write_fails(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $email = 'audit-rollback@example.test';
        AccountActivity::creating(fn () => throw new RuntimeException('History write failed'));

        try {
            app(CreateAccount::class)->create([
                'name' => 'Tài khoản thử giao dịch',
                'email' => $email,
                'password' => 'Audit-Rollback-Password-2026!',
            ], isAdmin: false, staffRole: 'warehouse', actor: $admin);
            $this->fail('Expected the history write to fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('History write failed', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }
}
