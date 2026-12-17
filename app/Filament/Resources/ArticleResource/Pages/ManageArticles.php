<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\ArticleResource;
use App\Models\Article;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageArticles extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = ArticleResource::class;

    protected static ?string $title = 'Bài viết';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm bài viết')];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tất cả')
                ->badge(Article::count()),
            'published' => Tab::make('Đã xuất bản')
                ->badge(Article::whereNotNull('published_at')->where('published_at', '<=', now())->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('published_at')->where('published_at', '<=', now())),
            'scheduled' => Tab::make('Đã lên lịch')
                ->badge(Article::whereNotNull('published_at')->where('published_at', '>', now())->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('published_at')->where('published_at', '>', now())),
            'draft' => Tab::make('Bản nháp')
                ->badge(Article::whereNull('published_at')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('published_at')),
        ];
    }
}
