<?php

namespace App\Filament\Resources\UserResource\Pages;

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
        unset($data['is_admin'], $data['staff_role']);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $actor = Filament::auth()->user();

        return DB::transaction(function () use ($record, $data, $hasIsAdmin, $nextIsAdmin, $hasStaffRole, $staffRole, $actor): User {
            DB::select('SELECT pg_advisory_xact_lock(?)', [UserResource::ADMIN_GUARD_LOCK_KEY]);

            $record->refresh();
            $before = $record->adminRole();

            if ($hasIsAdmin) {
                if ($record->is_admin && ! $nextIsAdmin) {
                    if ($actor instanceof User && $actor->is($record)) {
                        throw ValidationException::withMessages([
                            'data.is_admin' => 'Bạn không thể tự gỡ quyền quản trị của chính mình.',
                        ]);
                    }

                    if (User::where('is_admin', true)->whereKeyNot($record->getKey())->doesntExist()) {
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

            $record->fill($data);
            $record->save();

            $after = $record->adminRole();
            if ($before !== $after) {
                AccountActivity::record($record, 'role_changed', $actor, $before, $after);
            }

            return $record;
        });
    }
}
