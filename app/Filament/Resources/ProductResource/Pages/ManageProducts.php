<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ManageProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Sản phẩm';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm sản phẩm')];
    }
}
