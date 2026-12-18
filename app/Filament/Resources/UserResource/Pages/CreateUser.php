<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Thêm tài khoản';

    protected function handleRecordCreation(array $data): Model
    {
        $isAdmin = (bool) ($data['is_admin'] ?? false);
        $staffRole = $data['staff_role'] ?? null;
        unset($data['is_admin'], $data['staff_role']);

        $user = new User($data);
        $user->is_admin = $isAdmin;
        $user->staff_role = $isAdmin ? null : $staffRole;
        $user->save();

        return $user;
    }
}
