<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Admin\PermissionGrants;
use App\Filament\Resources\UserResource;
use App\Models\AccountActivity;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Chỉnh sửa tài khoản';

    public function getHeading(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            UserResource::forceLogoutAction()->outlined(),
            UserResource::resetMultiFactorAction()->outlined(),
            DeleteAction::make()
                ->label('Xóa tài khoản')
                ->modalHeading('Xóa tài khoản?')
                ->modalDescription('Tài khoản này sẽ bị xóa vĩnh viễn.')
                ->modalSubmitActionLabel('Xóa tài khoản')
                ->using(fn (User $record): bool => UserResource::deleteRecordWithGuard($record)),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $hasIsAdmin = array_key_exists('is_admin', $data);
        $nextIsAdmin = $hasIsAdmin ? (bool) $data['is_admin'] : null;
        $hasStaffRole = array_key_exists('staff_role', $data);
        $staffRole = $data['staff_role'] ?? null;
        $hasIsActive = array_key_exists('is_active', $data);
        $nextIsActive = (bool) ($data['is_active'] ?? true);
        unset($data['is_admin'], $data['staff_role'], $data['is_active']);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $actor = Filament::auth()->user();

        $actor = $actor instanceof User ? $actor : null;

        return DB::transaction(function () use ($record, $data, $hasIsAdmin, $nextIsAdmin, $hasStaffRole, $staffRole, $hasIsActive, $nextIsActive, $actor): User {
            DB::select('SELECT pg_advisory_xact_lock(?)', [UserResource::ADMIN_GUARD_LOCK_KEY]);

            $record->refresh();
            $before = $record->adminRole();
            $wasActive = $record->isActive();

            abort_unless(PermissionGrants::canManageUser($actor, $record), 403);

            // Only administrators may grant or revoke administrator rights.
            if ($hasIsAdmin && $nextIsAdmin !== $record->is_admin && $actor?->is_admin !== true) {
                throw ValidationException::withMessages([
                    'data.is_admin' => 'Chỉ quản trị viên mới có thể thay đổi quyền quản trị.',
                ]);
            }

            if ($hasStaffRole && $staffRole !== $record->staff_role && ! PermissionGrants::canAssignRole($actor, $staffRole)) {
                throw ValidationException::withMessages([
                    'data.staff_role' => 'Bạn không thể gán vai trò có quyền vượt quá quyền của bạn.',
                ]);
            }

            if ($hasIsActive && $wasActive && ! $nextIsActive && ($error = UserResource::deactivationError($record, $actor)) !== null) {
                throw ValidationException::withMessages(['data.is_active' => $error]);
            }

            if ($hasIsAdmin) {
                if ($record->is_admin && ! $nextIsAdmin) {
                    if ($actor instanceof User && $actor->is($record)) {
                        throw ValidationException::withMessages([
                            'data.is_admin' => 'Bạn không thể tự gỡ quyền quản trị của chính mình.',
                        ]);
                    }

                    if (User::isLastActiveAdmin($record)) {
                        throw ValidationException::withMessages([
                            'data.is_admin' => 'Không thể gỡ quyền quản trị của quản trị viên cuối cùng.',
                        ]);
                    }
                }

                $record->is_admin = (bool) $nextIsAdmin;
            }

            if ($record->is_admin) {
                $record->staff_role = null;
            } elseif ($hasStaffRole) {
                $record->staff_role = $staffRole;
            }

            if ($hasIsActive) {
                $record->is_active = $nextIsActive;
            }

            $record->fill($data);
            $record->save();

            $after = $record->adminRole();
            if ($before !== $after) {
                AccountActivity::record($record, 'role_changed', $actor, $before, $after);
            }

            if ($wasActive !== $record->isActive()) {
                AccountActivity::record($record, $record->isActive() ? 'activated' : 'deactivated', $actor, $after, $after);
            }

            return $record;
        });
    }
}
