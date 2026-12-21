<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Models\AccountActivity;
use App\Models\Role;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected static ?string $title = 'Thêm vai trò';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return RoleResource::mergePermissions($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Role {
            $role = new Role($data);
            $role->is_system = false;
            $role->save();

            AccountActivity::recordRole($role, 'role_created', RoleResource::actor(), ['permissions' => $role->permissions ?? []]);

            return $role;
        });
    }
}
