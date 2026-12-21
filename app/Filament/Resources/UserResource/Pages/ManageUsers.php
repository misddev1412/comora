<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Pages\AccountActivities;
use App\Filament\Resources\UserResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ManageUsers extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('accountActivities')->label('Nhật ký tài khoản')->icon(Heroicon::OutlinedClock)
                ->color('gray')->url(AccountActivities::getUrl())
                ->visible(fn (): bool => AccountActivities::canAccess()),
            CreateAction::make()->label('Thêm tài khoản'),
        ];
    }
}
