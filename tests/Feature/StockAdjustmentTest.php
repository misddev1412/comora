<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Filament\Resources\ProductResource\Pages\ViewStockHistory;
use App\Inventory\AdjustStock;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Orders\OrderInventory;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\AdminTestCase;

class StockAdjustmentTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_warehouse_adjusts_products_and_variants_and_can_find_current_and_past_changes(): void
    {
        $this->freezeTime();
        $warehouse = User::factory()->create(['staff_role' => 'warehouse', 'name' => 'Nhân viên kiểm kê']);
        $this->actingAs($warehouse);
        $simple = $this->product(['stock_quantity' => 8]);
        $configurable = $this->product(['variants_enabled' => true, 'stock_quantity' => 90]);
        $variant = $configurable->variants()->create(['name' => '80 mm', 'sku' => 'QA-STOCK-80', 'stock_quantity' => 4]);
        $other = $configurable->variants()->create(['name' => '100 mm', 'stock_quantity' => 7]);

        Livewire::test(ManageProducts::class)
            ->assertActionVisible('stockHistory')
            ->callAction(TestAction::make('adjustStock')->table($simple), ['quantity' => 11, 'reason' => '  Đếm lại kệ A  '])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('adjustStock')->table($configurable), [
                'variant_id' => $variant->id, 'quantity' => 0, 'reason' => 'Hàng hỏng sau kiểm kê',
            ])->assertHasNoActionErrors();

        $this->assertSame(11, $simple->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->stock_quantity);
        $this->assertSame(7, $other->fresh()->stock_quantity);
        $this->assertSame(90, $configurable->fresh()->stock_quantity);
        $simpleEntry = StockAdjustment::where('product_id', $simple->id)->sole();
        $variantEntry = StockAdjustment::where('variant_id', $variant->id)->sole();
        $this->assertSame([8, 11, null, 'Đếm lại kệ A'], [
            $simpleEntry->quantity_before, $simpleEntry->quantity_after, $simpleEntry->variant_id, $simpleEntry->reason,
        ]);
        $this->assertSame([4, 0, $warehouse->id, $warehouse->name], [
            $variantEntry->quantity_before, $variantEntry->quantity_after, $variantEntry->actor_id, $variantEntry->actor_name,
        ]);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $variantEntry->created_at->format('Y-m-d H:i:s'));

        $variant->delete();
        $this->get(ProductResource::getUrl('stock-history'))->assertOk()
            ->assertSee('admin-fit-table stock-history-table', escape: false)
            ->assertSee('admin-truncated-cell', escape: false)
            ->assertSee('QA-STOCK-80')->assertSee('Hàng hỏng sau kiểm kê')->assertSee($warehouse->name);
        Livewire::test(ViewStockHistory::class)->searchTable('QA-STOCK-80')
            ->assertCanSeeTableRecords([$variantEntry])->assertCanNotSeeTableRecords([$simpleEntry]);
    }

    public function test_invalid_target_reason_or_quantity_does_not_change_stock_or_write_history(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $product = $this->product(['variants_enabled' => true]);
        $variant = $product->variants()->create(['name' => 'Biến thể cần chỉnh']);
        $foreign = $this->product(['variants_enabled' => true])->variants()->create(['name' => 'Biến thể sai']);
        $action = TestAction::make('adjustStock')->table($product);

        foreach ([
            [['quantity' => 5, 'reason' => 'Kiểm kê'], 'variant_id'],
            [['variant_id' => $foreign->id, 'quantity' => 5, 'reason' => 'Kiểm kê'], 'variant_id'],
            [['variant_id' => $variant->id, 'quantity' => 5, 'reason' => '  '], 'reason'],
            [['variant_id' => $variant->id, 'quantity' => -1, 'reason' => 'Kiểm kê'], 'quantity'],
            [['variant_id' => $variant->id, 'quantity' => 2147483648, 'reason' => 'Kiểm kê'], 'quantity'],
        ] as [$data, $field]) {
            Livewire::test(ManageProducts::class)->callAction($action, $data)->assertHasActionErrors([$field]);
        }
        $this->assertNull($variant->fresh()->stock_quantity);
        $this->assertNull($foreign->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_adjustments', ['product_id' => $product->id]);

        Livewire::test(ManageProducts::class)->callAction($action, [
            'variant_id' => $variant->id, 'quantity' => 0, 'reason' => 'Kiểm kê lần đầu',
        ])->assertHasNoActionErrors();
        Livewire::test(ManageProducts::class)->callAction($action, [
            'variant_id' => $variant->id, 'quantity' => 0, 'reason' => 'Không đổi',
        ])->assertHasActionErrors(['quantity']);
        $entry = StockAdjustment::where('variant_id', $variant->id)->sole();
        $this->assertNull($entry->quantity_before);
        $this->assertSame(0, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $entry->quantity_after);
    }

    public function test_inline_editor_requires_a_reason_and_rejects_stock_changes_from_a_stale_form(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $this->actingAs($user);
        $product = $this->product(['stock_quantity' => 7]);
        $edit = Livewire::test(EditProduct::class, ['record' => $product->id]);
        $edit->set('data.stock_quantity', 6)->call('save')->assertHasFormErrors(['stock_reason']);
        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_adjustments', ['product_id' => $product->id]);

        $edit->set('data.stock_reason', 'Kiểm kê cuối ca')->call('save')->assertHasNoFormErrors();
        $this->assertSame(6, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_adjustments', [
            'product_id' => $product->id, 'quantity_before' => 7, 'quantity_after' => 6,
            'reason' => 'Kiểm kê cuối ca', 'actor_id' => $user->id,
        ]);

        $stale = Livewire::test(EditProduct::class, ['record' => $product->id]);
        $order = Order::create([
            'number' => 'STOCK-ADJUST-'.Str::ulid(), 'customer_name' => 'Khách kiểm thử',
            'subtotal_vnd' => 0, 'total_vnd' => 0, 'ordered_at' => now(),
        ]);
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2, 'unit_price_vnd' => 0, 'total_vnd' => 0]);
        app(OrderInventory::class)->update($order, ['status' => 'confirmed']);
        $stale->set('data.stock_quantity', 9)->set('data.stock_reason', 'Giá trị cũ')
            ->call('save')->assertHasFormErrors(['stock_reason']);
        $this->assertSame(4, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockAdjustment::where('product_id', $product->id)->count());

        Livewire::test(ManageProducts::class)->callAction(TestAction::make('adjustStock')->table($product), [
            'quantity' => 10, 'reason' => 'Nhập thêm sau khi xác nhận đơn',
        ])->assertHasNoActionErrors();
        $this->assertDatabaseHas('stock_adjustments', [
            'product_id' => $product->id, 'quantity_before' => 4, 'quantity_after' => 10,
        ]);
        $this->assertSame(10, $product->fresh()->stock_quantity);
    }

    public function test_stock_change_rolls_back_when_the_history_write_fails(): void
    {
        $user = User::factory()->create(['staff_role' => 'warehouse']);
        $product = $this->product(['stock_quantity' => 7]);
        StockAdjustment::creating(fn () => throw new RuntimeException('History write failed'));

        try {
            app(AdjustStock::class)->adjust($product, ['quantity' => 5, 'reason' => 'Kiểm kê'], $user);
            $this->fail('Expected the history write to fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('History write failed', $exception->getMessage());
        }

        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_adjustments', ['product_id' => $product->id]);
    }

    public function test_sales_and_accounting_cannot_open_the_adjustment_history_or_catalog(): void
    {
        foreach (['sales', 'accounting'] as $role) {
            $this->actingAs(User::factory()->create(['staff_role' => $role]));
            $this->get(ProductResource::getUrl())->assertForbidden();
            $this->get(ProductResource::getUrl('stock-history'))->assertForbidden();
        }
    }

    private function product(array $data = []): Product
    {
        $id = strtolower((string) Str::ulid());
        $category = Category::create(['name' => 'Danh mục điều chỉnh', 'slug' => 'stock-category-'.$id]);

        return Product::create($data + ['category_id' => $category->id, 'name' => 'Phụ tùng '.$id, 'slug' => 'stock-'.$id]);
    }
}
