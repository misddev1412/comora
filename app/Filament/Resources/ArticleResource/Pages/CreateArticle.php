<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\Concerns\GeneratesSlug;
use App\Filament\Resources\ArticleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateArticle extends CreateRecord
{
    use GeneratesSlug, PreviewsArticle;

    protected static string $resource = ArticleResource::class;

    protected static ?string $title = 'Thêm bài viết';

    protected function slugSource(): string
    {
        return 'title';
    }

    protected function slugFallback(): string
    {
        return 'bai-viet';
    }
}
