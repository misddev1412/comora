<?php

namespace App\Filament\Resources\MediaFileResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Forms\UploadFileAction;
use App\Filament\Resources\MediaFileResource;
use App\Media\MediaStorage;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListMediaFiles extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = MediaFileResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        if (! MediaStorage::enabled()) {
            return 'Lưu trữ S3 chưa được cấu hình. Vui lòng thiết lập biến môi trường lưu trữ S3 để tải tệp lên.';
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            UploadFileAction::make()->visible(fn (): bool => MediaStorage::enabled()),
            UploadFileAction::make('storefront')->visible(fn (): bool => MediaStorage::enabled()),
        ];
    }
}
