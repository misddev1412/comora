<?php

namespace App\Filament\Resources\BrandResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\BrandResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ManageBrands extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = BrandResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm thương hiệu')];
    }
}
