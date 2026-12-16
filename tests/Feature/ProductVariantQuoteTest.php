<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Storefront\Storefront;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $category = Category::create(['name' => 'Bánh xe', 'slug' => 'banh-xe-bao-gia']);
    $this->product = Product::create([
        'category_id' => $category->id,
        'name' => 'Bánh xe PU',
        'slug' => 'banh-xe-pu-bao-gia',
        'sku' => 'PU-BASE',
        'price_vnd' => 999000,
        'stock_quantity' => 99,
        'is_published' => true,
        'variants_enabled' => true,
    ]);
    $this->small = $this->product->variants()->create([
        'name' => '80 mm', 'sku' => 'PU-80', 'price_vnd' => 200000, 'stock_quantity' => 4, 'sort_order' => 1,
    ]);
    $this->large = $this->product->variants()->create([
        'name' => '100 mm', 'sku' => 'PU-100', 'price_vnd' => null, 'stock_quantity' => 0, 'sort_order' => 2,
    ]);
});

it('shows the selected variant price and stock and rejects a variant from another product', function () {
    $this->large->update(['sort_order' => 0]);

    $this->get(route('products.show', $this->product->slug))->assertOk()
        ->assertSee('id="product-variant"', false)
        ->assertSee('id="variant-stock" aria-live="polite">Còn 4</dd>', false)
        ->assertSee('data-price="200.000 ₫" data-stock="Còn 4"', false)
        ->assertSee('data-price="Liên hệ báo giá" data-stock="Hết hàng"', false)
        ->assertDontSee('999.000 ₫')
        ->assertDontSee('<dd>PU-BASE</dd>', false);

    $this->get(route('products.show', ['slug' => $this->product->slug, 'variant' => $this->large->id]))->assertOk()
        ->assertSee('id="variant-stock" aria-live="polite">Hết hàng</dd>', false);

    $other = Product::create([
        'category_id' => $this->product->category_id, 'name' => 'Bánh xe khác', 'slug' => 'banh-xe-khac',
    ]);
    $foreign = $other->variants()->create(['name' => '80 mm']);

    $add = route('quote.add', $this->product->slug);
    $this->postJson($add)->assertUnprocessable()->assertJsonValidationErrors('variant_id');
    $this->postJson($add, ['variant_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('variant_id');
    $this->getJson(route('quote.show'))->assertJsonPath('count', 0);
});

it('shows catalog availability in each theme without using the parent stock', function (string $theme) {
    $this->app->instance(Storefront::class, new Storefront($theme));
    $listing = route('categories.show', 'banh-xe-bao-gia');

    $this->get($listing)->assertOk()->assertSee('Có biến thể còn hàng');

    $this->small->update(['stock_quantity' => null]);
    $this->large->update(['sort_order' => 0]);
    $this->get($listing)->assertOk()->assertSee('Tồn kho cần xác nhận');
    $this->get(route('products.show', $this->product->slug))->assertOk()
        ->assertSee('id="variant-stock" aria-live="polite">Cần xác nhận tồn kho</dd>', false);

    $this->small->update(['stock_quantity' => 0]);
    $this->get($listing)->assertOk()->assertSee('Hết hàng');

    $this->product->variants()->delete();
    $this->get($listing)->assertOk()->assertSee('Chưa có biến thể');
})->with(['forklift', 'classic']);

it('keeps separate cart lines and snapshots the selected variants on the quote', function () {
    $add = route('quote.add', $this->product->slug);
    foreach ([$this->small, $this->large, $this->small] as $variant) {
        $this->postJson($add, ['variant_id' => $variant->id])->assertNoContent();
    }

    $update = route('quote.update', ['product' => $this->product->id, 'variant' => $this->large->id]);
    $this->patchJson($update, ['quantity' => 3])->assertNoContent();
    $this->small->update(['stock_quantity' => 1]);

    $this->get(route('quote.show'))->assertOk()
        ->assertSeeInOrder(['Bánh xe PU', '80 mm', 'PU-80', '200.000 ₫', 'Còn 1 · Cần xác nhận thêm 1', '100 mm', 'PU-100', 'Liên hệ báo giá', 'Hết hàng']);
    $cart = $this->getJson(route('quote.show'))->assertOk()
        ->assertJsonPath('count', 5)->assertJsonPath('total', 400000)
        ->assertJsonPath('items.0.variant', '80 mm')->assertJsonPath('items.0.quantity', 2)
        ->assertJsonPath('items.0.stock_label', 'Còn 1 · Cần xác nhận thêm 1')
        ->assertJsonPath('items.1.variant', '100 mm')->assertJsonPath('items.1.update', $update)
        ->assertJsonPath('items.1.stock_label', 'Hết hàng')
        ->assertJsonPath('items.1.quantity', 3)->assertJsonPath('items.1.price', null);

    $this->postJson(route('quote.submit'), [
        'reference' => $cart->json('reference'), 'customer_name' => 'Khách thử',
        'phone' => '0901234567', 'topic' => 'parts',
    ])->assertOk();

    $items = QuoteRequest::where('reference', $cart->json('reference'))->sole()->items()->orderBy('id')->get();
    expect($items->pluck('product_variant_id')->all())->toBe([$this->small->id, $this->large->id])
        ->and($items->pluck('variant_name')->all())->toBe(['80 mm', '100 mm'])
        ->and($items->pluck('sku')->all())->toBe(['PU-80', 'PU-100'])
        ->and($items->pluck('price_vnd')->all())->toBe([200000, null])
        ->and($items->pluck('quantity')->all())->toBe([2, 3])
        ->and($this->small->fresh()->stock_quantity)->toBe(1)
        ->and($this->large->fresh()->stock_quantity)->toBe(0);

    $this->small->delete();
    expect($items[0]->fresh()->product_variant_id)->toBeNull()
        ->and($items[0]->fresh()->variant_name)->toBe('80 mm');
});

it('removes a stale variant without touching the other lines or a legacy product-only cart', function () {
    $add = route('quote.add', $this->product->slug);
    $this->postJson($add, ['variant_id' => $this->small->id])->assertNoContent();
    $this->postJson($add, ['variant_id' => $this->large->id])->assertNoContent();
    $this->large->delete();

    $this->getJson(route('quote.show'))->assertJsonPath('count', 1)->assertJsonPath('items.0.variant', '80 mm');

    $this->product->update(['variants_enabled' => false]);
    $this->getJson(route('quote.show'))->assertJsonPath('count', 0);
    $this->postJson($add, ['variant_id' => $this->small->id])->assertUnprocessable()->assertJsonValidationErrors('variant_id');

    $this->withSession(['quote.cart' => [$this->product->id => 2]])
        ->getJson(route('quote.show'))->assertJsonPath('count', 2)
        ->assertJsonPath('items.0.variant', null)->assertJsonPath('items.0.price', 999000);
});
