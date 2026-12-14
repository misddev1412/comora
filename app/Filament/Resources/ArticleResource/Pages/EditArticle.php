<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\Resources\ArticleResource;
use Filament\Resources\Pages\EditRecord;

class EditArticle extends EditRecord
{
    use PreviewsArticle;

    protected static string $resource = ArticleResource::class;

    protected static ?string $title = 'Chỉnh sửa bài viết';

    public function getHeading(): string
    {
        return $this->getRecord()->title;
    }
}
