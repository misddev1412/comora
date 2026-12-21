<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Admin\CreateAccount;
use App\Admin\PermissionGrants;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Thêm tài khoản';

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        $actor = $actor instanceof User ? $actor : null;
        $isAdmin = (bool) ($data['is_admin'] ?? false);
        $staffRole = $data['staff_role'] ?? null;
        $isActive = (bool) ($data['is_active'] ?? true);
        unset($data['is_admin'], $data['staff_role'], $data['is_active']);

        if ($isAdmin && $actor?->is_admin !== true) {
            throw ValidationException::withMessages([
                'data.is_admin' => 'Chỉ quản trị viên mới có thể cấp quyền quản trị.',
            ]);
        }

        if (! $isAdmin && ! PermissionGrants::canAssignRole($actor, $staffRole)) {
            throw ValidationException::withMessages([
                'data.staff_role' => 'Bạn không thể gán vai trò có quyền vượt quá quyền của bạn.',
            ]);
        }

        return app(CreateAccount::class)->create($data, $isAdmin, $staffRole, $actor, $isActive);
    }
}
