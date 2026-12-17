<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\Resources\ArticleResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditArticle extends EditRecord
{
    use PreviewsArticle;

    protected static string $resource = ArticleResource::class;

    protected static ?string $title = 'Chỉnh sửa bài viết';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('storefront')
                ->label('Xem trên cửa hàng')
                ->icon(Heroicon::OutlinedArrowUpRight)
                ->color('gray')
                ->outlined()
                ->url(fn (): string => rtrim((string) config('app.storefront_url'), '/').'/tin-tuc/'.$this->getRecord()->slug, shouldOpenInNewTab: true),
            DeleteAction::make()->label('Xóa bài viết'),
        ];
    }

    public function getHeading(): string
    {
        return $this->getRecord()->title;
    }
}
