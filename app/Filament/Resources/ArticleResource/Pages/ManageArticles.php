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
        $counts = Article::query()->toBase()->selectRaw(
            'COUNT(*) AS total,
            COUNT(*) FILTER (WHERE published_at <= ?) AS published,
            COUNT(*) FILTER (WHERE published_at > ?) AS scheduled,
            COUNT(*) FILTER (WHERE published_at IS NULL) AS draft',
            [$now = now(), $now],
        )->first();

        return [
            'all' => Tab::make('Tất cả')
                ->badge($counts->total),
            'published' => Tab::make('Đã xuất bản')
                ->badge($counts->published)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('published_at')->where('published_at', '<=', now())),
            'scheduled' => Tab::make('Đã lên lịch')
                ->badge($counts->scheduled)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('published_at')->where('published_at', '>', now())),
            'draft' => Tab::make('Bản nháp')
                ->badge($counts->draft)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('published_at')),
        ];
    }
}
