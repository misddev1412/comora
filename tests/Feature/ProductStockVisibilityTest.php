<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductStockVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_simple_product_shows_stock_only_when_enabled(): void
    {
        $product = $this->product(['stock_quantity' => 1234]);
        $this->assertFalse($product->fresh()->show_stock);
        $url = route('products.show', $product->slug);
        $this->get($url)->assertOk()->assertDontSee('Còn 1.234')->assertDontSee('<dt>Tồn kho</dt>', false);
        $this->post(route('quote.add', $product->slug))->assertSessionHasNoErrors();
        $this->get(route('quote.show'))->assertOk()->assertSee($product->name)->assertDontSee('Còn 1.234');

        $product->update(['show_stock' => true]);
        $this->get($url)->assertOk()->assertSee('Còn 1.234')->assertSee('<dt>Tồn kho</dt>', false);
        $this->get(route('quote.show'))->assertOk()->assertSee('Còn 1.234');
        foreach ([[0, 'Hết hàng'], [null, 'Cần xác nhận tồn kho']] as [$quantity, $label]) {
            $product->update(['stock_quantity' => $quantity]);
            $this->get($url)->assertOk()->assertSee($label);
        }
    }

    public function test_product_with_variants_can_hide_its_availability(): void
    {
        $product = $this->product(['variants_enabled' => true]);
        $variant = $product->variants()->create(['name' => 'Cỡ 80', 'stock_quantity' => 4]);
        $this->assertTrue($product->fresh()->show_stock);
        $url = route('products.show', $product->slug);
        $this->get($url)->assertOk()->assertSee('Cỡ 80 · Còn hàng');
        $this->assertSame('Có biến thể còn hàng', Product::withVariantAvailability()->find($product->id)->storefrontStockLabel());
        $this->post(route('quote.add', $product->slug), ['variant_id' => $variant->id])->assertSessionHasNoErrors();
        $this->get(route('quote.show'))->assertSee('Còn 4');

        $product->update(['show_stock' => false]);
        $this->get($url)->assertOk()->assertSee('Cỡ 80')->assertDontSee('Còn hàng');
        $this->assertNull(Product::withVariantAvailability()->find($product->id)->storefrontStockLabel());
        $this->get(route('quote.show'))->assertSee('Cỡ 80')->assertDontSee('Còn 4');
    }

    private function product(array $data): Product
    {
        $id = strtolower((string) Str::ulid());
        $category = Category::create(['name' => 'Danh mục hiển thị', 'slug' => 'show-stock-'.$id]);

        return Product::create($data + ['category_id' => $category->id, 'name' => 'Phụ tùng '.$id, 'slug' => 'show-'.$id, 'is_published' => true]);
    }
}
