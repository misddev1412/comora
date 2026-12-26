<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class ProductStockVisibilityAdminTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_staff_can_turn_storefront_stock_on_and_off_without_a_stock_adjustment(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $id = strtolower((string) Str::ulid());
        $category = Category::create(['name' => 'Danh mục hiển thị', 'slug' => 'show-admin-'.$id]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Phụ tùng '.$id, 'slug' => 'show-admin-'.$id, 'stock_quantity' => 9]);

        foreach ([true, false] as $visible) {
            Livewire::test(EditProduct::class, ['record' => $product->id])
                ->assertSet('data.show_stock', ! $visible)
                ->set('data.show_stock', $visible)
                ->call('save')->assertHasNoFormErrors();
            $this->assertSame($visible, $product->fresh()->show_stock);
        }
        $this->assertSame(9, $product->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_adjustments', ['product_id' => $product->id]);
    }
}
