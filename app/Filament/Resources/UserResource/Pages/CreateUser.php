<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Admin\CreateAccount;
use App\Filament\Resources\UserResource;
use Filament\Facades\Filament;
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

        return app(CreateAccount::class)->create($data, $isAdmin, $staffRole, Filament::auth()->user());
    }
}
