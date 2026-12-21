<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\RoleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ManageRoles extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm vai trò')];
    }
}
