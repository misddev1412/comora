<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ManageUsers extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Thêm tài khoản'),
        ];
    }
}
