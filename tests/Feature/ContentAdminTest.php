<?php

namespace Tests\Feature;

use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\AdminTestCase;

class ContentAdminTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_article_can_be_previewed_before_saving_and_keeps_its_url_when_renamed(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(ArticleResource::getUrl('create'))->assertOk();

        $create = Livewire::test(CreateArticle::class)
            ->set('data.title', 'Hướng dẫn thay lọc')
            ->assertSet('data.slug', 'huong-dan-thay-loc')
            ->fillForm(['body' => '<p>Nội dung chưa lưu</p>'])
            ->mountAction(TestAction::make('previewArticle')->schemaComponent('form-actions', 'content'));

        $this->assertStringContainsString('Nội dung chưa lưu', $create->effects['partials']['action-modals']);
        $this->assertDatabaseMissing('articles', ['slug' => 'huong-dan-thay-loc']);

        $create->unmountAction()->call('create')->assertHasNoFormErrors();
        $article = Article::where('slug', 'huong-dan-thay-loc')->sole();
        $this->assertSame('Bản nháp', $article->publicationStatus());

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->set('data.title', 'Đổi tiêu đề')
            ->assertSet('data.slug', 'huong-dan-thay-loc')
            ->call('save')->assertHasNoFormErrors();

        $article->update(['published_at' => now()->addDay()]);
        $this->assertSame('Đã lên lịch', $article->publicationStatus());
        $this->assertFalse(Article::published()->whereKey($article)->exists());
        $this->travel(2)->days();
        $this->assertTrue(Article::published()->whereKey($article)->exists());
    }

    public function test_category_slug_is_generated_on_create_and_preserved_on_rename(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $existing = Category::create(['name' => 'Lọc dầu', 'slug' => 'loc-dau']);

        Livewire::test(CreateCategory::class)
            ->set('data.name', 'Lọc dầu')
            ->assertSet('data.slug', 'loc-dau-2')
            ->set('data.name', 'Lọc dầu thủy lực')
            ->assertSet('data.slug', 'loc-dau-thuy-luc')
            ->set('data.slug', 'loc-dau-tuy-chinh')
            ->set('data.name', 'Lọc dầu xe nâng')
            ->assertSet('data.slug', 'loc-dau-tuy-chinh')
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('categories', ['name' => 'Lọc dầu xe nâng', 'slug' => 'loc-dau-tuy-chinh']);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Lọc dầu'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('categories', ['name' => 'Lọc dầu', 'slug' => 'loc-dau-2']);

        Livewire::test(EditCategory::class, ['record' => $existing->id])
            ->set('data.name', 'Lọc dầu mới')
            ->assertSet('data.slug', 'loc-dau')
            ->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('categories', ['id' => $existing->id, 'name' => 'Lọc dầu mới', 'slug' => 'loc-dau']);
    }

    public function test_category_pages_count_only_roots_and_moves_work_across_pages(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $roots = collect(range(1, 12))->map(fn (int $i) => Category::create([
            'name' => "Gốc kiểm thử {$i}", 'slug' => "cat-root-{$i}",
        ]));
        $child = Category::create(['name' => 'Danh mục con kiểm thử', 'slug' => 'cat-child', 'parent_id' => $roots[0]->id]);
        $this->get(CategoryResource::getUrl())->assertOk()->assertSee('Danh mục con kiểm thử');

        $tree = Livewire::test(ManageCategories::class)
            ->set('perPage', 10)
            ->assertSee('12 danh mục gốc')
            ->assertSee('Danh mục con kiểm thử')
            ->assertDontSee('Gốc kiểm thử 11')
            ->call('gotoPage', 2)
            ->assertSee('Gốc kiểm thử 11')
            ->assertDontSee('Danh mục con kiểm thử');

        $tree->callAction(TestAction::make('moveCategoryTo')->arguments(['id' => $roots[11]->id]), [
            'position' => 'before', 'target' => $roots[0]->id,
        ])->assertHasNoFormErrors();
        $this->assertSame($roots[11]->id, Category::whereNull('parent_id')->inTreeOrder()->first()->id);

        $tree->call('moveCategory', $child->id, $roots[10]->id, 'inside');
        $this->assertSame($roots[10]->id, $child->fresh()->parent_id);
        $tree->call('moveCategory', $roots[10]->id, $roots[0]->id, 'inside')->assertHasErrors('tree');
        $this->assertNull($roots[10]->fresh()->parent_id);

        $tree->call('moveCategory', $child->id, null, 'root');
        $this->assertNull($child->fresh()->parent_id);
        $this->assertSame($child->id, Category::whereNull('parent_id')->inTreeOrder()->get()->last()->id);
    }
}
