<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\ArticleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ManageArticles extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = ArticleResource::class;

    protected static ?string $title = 'Bài viết';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm bài viết')];
    }
}
