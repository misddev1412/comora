<?php

namespace Tests\Feature;

use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Models\Article;
use App\Models\User;
use App\Support\EditorialHtml;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\AdminTestCase;

class AdminEditorialTextStyleTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_text_colour_and_size_survive_saving_an_article(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $article = Article::create([
            'title' => 'Bài có màu', 'slug' => 'regression-text-style', 'published_at' => now()->subDay(),
            'body' => '<p><span class="color" data-color="#0167c1">Xanh</span> <span data-font-size="20">To</span></p>',
        ]);

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->assertSee('Cỡ chữ')
            ->fillForm(['title' => 'Bài có màu mới'])
            ->call('save')
            ->assertHasNoFormErrors();

        $body = app(EditorialHtml::class)->clean($article->refresh()->body);
        $this->assertStringContainsString('style="color: #0167c1">Xanh</span>', $body);
        $this->assertStringContainsString('style="font-size: 1.25rem">To</span>', $body);
    }
}
