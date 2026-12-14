<?php

namespace App\Filament\Resources\ForkliftModelResource\Pages;

use App\Filament\Resources\ForkliftModelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageForkliftModels extends ManageRecords
{
    protected static string $resource = ForkliftModelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
