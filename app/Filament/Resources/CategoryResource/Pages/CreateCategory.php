<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Concerns\GeneratesSlug;
use App\Filament\Resources\CategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use GeneratesSlug;

    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Thêm danh mục';

    protected function slugSource(): string
    {
        return 'name';
    }

    protected function slugFallback(): string
    {
        return 'danh-muc';
    }
}
