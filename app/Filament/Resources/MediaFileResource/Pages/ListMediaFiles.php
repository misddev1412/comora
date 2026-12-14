<?php

namespace App\Filament\Resources\MediaFileResource\Pages;

use App\Filament\Forms\UploadFileAction;
use App\Filament\Resources\MediaFileResource;
use Filament\Resources\Pages\ListRecords;

class ListMediaFiles extends ListRecords
{
    protected static string $resource = MediaFileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UploadFileAction::make(),
            UploadFileAction::make('storefront'),
        ];
    }
}
