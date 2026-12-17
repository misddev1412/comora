<?php

namespace App\Filament\Resources\ForkliftModelResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\ForkliftModelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageForkliftModels extends ManageRecords
{
    use LinksTablePageSize;

    protected static string $resource = ForkliftModelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm dòng xe nâng')];
    }
}
