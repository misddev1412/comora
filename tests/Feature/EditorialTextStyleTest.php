<?php

use App\Models\Article;
use App\Models\Category;
use App\Storefront\StorefrontMenus;
use App\Support\EditorialHtml;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;

uses(DatabaseTransactions::class);

it('keeps the editor text colour and size but no other style', function () {
    $html = app(EditorialHtml::class)->clean(
        '<p><span class="color x" data-color="#d92d20" style="--color: red; position: fixed">Đỏ</span>'
        .'<span data-font-size="24" style="font-size: 900px">Lớn</span>'
        .'<span data-color="#fff;position:fixed">A</span><span data-font-size="99" class="fk-header">B</span></p>'
    );

    expect($html)->toBe('<p><span class="color" data-color="#d92d20" style="color: #d92d20">Đỏ</span>'
        .'<span data-font-size="24" style="font-size: 1.5rem">Lớn</span><span>A</span><span>B</span></p>');
});

it('shows the chosen title colour on the article page only when one is set', function () {
    $article = Article::create([
        'title' => 'Tiêu đề màu', 'slug' => 'tieu-de-mau', 'title_color' => '#0167c1', 'published_at' => now()->subDay(), 'body' => '<p>A</p>',
    ]);
    $this->get('/tin-tuc/tieu-de-mau')->assertOk()->assertSee('<h1 id="article-title"  style="color: #0167c1" >', false);

    $article->update(['title_color' => null]);
    $this->get('/tin-tuc/tieu-de-mau')->assertOk()->assertDontSee('style="color: #0167c1"', false);
});

it('links a child category back to its parent and a top category back to the parts list', function () {
    $parent = Category::create(['name' => 'Phụ tùng gốc', 'slug' => 'phu-tung-goc']);
    Category::create(['name' => 'Hộp điện con', 'slug' => 'hop-dien-con', 'parent_id' => $parent->id]);

    $this->get('/danh-muc/hop-dien-con')->assertOk()
        ->assertSee('class="category-back" href="'.route('categories.show', 'phu-tung-goc').'"', false)
        ->assertSee('Quay lại Phụ tùng gốc');
    $this->get('/danh-muc/phu-tung-goc')->assertOk()
        ->assertSee('class="category-back" href="'.route('products.index').'"', false);
});

it('recognises the menu link of the current page', function () {
    app()->instance('request', Request::create('http://shop.test/danh-muc/phu-tung'));

    expect(StorefrontMenus::isCurrentUrl('/danh-muc/phu-tung'))->toBeTrue()
        ->and(StorefrontMenus::isCurrentUrl('http://shop.test/danh-muc/phu-tung/'))->toBeTrue()
        ->and(StorefrontMenus::isCurrentUrl('https://other.test/danh-muc/phu-tung'))->toBeFalse()
        ->and(StorefrontMenus::isCurrentUrl('/danh-muc/phu-tung#lien-he'))->toBeFalse()
        ->and(StorefrontMenus::isCurrentUrl('#'))->toBeFalse()
        ->and(StorefrontMenus::isCurrentUrl(null))->toBeFalse();
});
