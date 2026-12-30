<?php

namespace App\Filament\Resources\ArticleResource\Pages;

use App\Filament\ActionIcons;
use App\Models\Article;
use App\Storefront\Storefront;
use App\Support\EditorialHtml;
use Filament\Actions\Action;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\View\View;

trait PreviewsArticle
{
    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(['novalidate' => true]);
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('previewArticle')
                ->label('Xem trước')->icon(ActionIcons::VIEW)->color('gray')
                ->modalHeading('Xem trước bài viết')->modalWidth('7xl')
                ->modalSubmitAction(false)->modalCancelActionLabel('Quay lại chỉnh sửa')
                ->modalContent(fn (): View => view('filament.forms.article-preview', ['preview' => $this->renderArticlePreview()])),
            ...parent::getFormActions(),
        ];
    }

    private function renderArticlePreview(): string
    {
        $article = new Article;
        $article->title = is_string($this->data['title'] ?? null) && filled($this->data['title'])
            ? $this->data['title'] : 'Bài viết chưa có tiêu đề';
        $color = $this->data['title_color'] ?? null;
        $article->title_color = is_string($color) && preg_match('/^#[0-9a-f]{6}$/iD', $color) ? $color : null;
        $article->summary = is_string($this->data['summary'] ?? null) ? $this->data['summary'] : null;
        $body = $this->form->getComponentByStatePath('data.body', withAbsoluteStatePath: true)?->getState();
        $image = $this->data['image_path'] ?? null;
        $image = is_string($image) && preg_match('~^(?:https://[^\s]+|/themes/forklift/[a-zA-Z0-9._-]+\.(?:jpg|jpeg|png|webp|avif))$~iD', $image)
            ? asset($image) : null;

        return app(Storefront::class)->view('article-preview', [
            'title' => $article->title,
            'article' => $article,
            'image' => $image,
            'body' => app(EditorialHtml::class)->clean(is_string($body) ? $body : ''),
        ])->render();
    }
}
