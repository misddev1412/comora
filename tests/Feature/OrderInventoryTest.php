<?php

namespace Tests\Feature;

use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Orders\CreateOrderFromQuote;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class OrderInventoryTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_dashboard_tab_and_catalog_filters_use_the_same_stock_rules(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $before = Product::outOfStock()->count();
        $simple = $this->product(['stock_quantity' => 0, 'is_published' => true]);
        $emptyVariants = $this->product(['variants_enabled' => true, 'stock_quantity' => 20, 'is_published' => false]);
        $emptyVariants->variants()->create(['name' => 'A', 'stock_quantity' => 0]);
        $emptyVariants->variants()->create(['name' => 'B', 'stock_quantity' => 0]);
        $inStockSimple = $this->product(['stock_quantity' => 3]);
        $inStockVariant = $this->product(['variants_enabled' => true, 'stock_quantity' => 0]);
        $inStockVariant->variants()->create(['name' => 'C', 'stock_quantity' => 2]);
        $inStockVariant->variants()->create(['name' => 'Chưa kiểm kê']);
        $unknownVariant = $this->product(['variants_enabled' => true, 'stock_quantity' => 0]);
        $unknownVariant->variants()->create(['name' => 'D', 'stock_quantity' => 0]);
        $unknownVariant->variants()->create(['name' => 'E']);
        $noVariants = $this->product(['variants_enabled' => true, 'stock_quantity' => 0]);
        $unknownSimple = $this->product();
        $allUnknown = $this->product(['variants_enabled' => true, 'stock_quantity' => 30]);
        $allUnknown->variants()->create(['name' => 'Chưa kiểm kê']);

        $groups = [
            'out_of_stock' => [$simple, $emptyVariants],
            'in_stock' => [$inStockSimple, $inStockVariant],
            'untracked' => [$unknownVariant, $noVariants, $unknownSimple, $allUnknown],
        ];
        Livewire::test(ManageProducts::class)->set('activeTab', 'out_of_stock')
            ->assertCanSeeTableRecords($groups['out_of_stock'])
            ->assertCanNotSeeTableRecords([...$groups['in_stock'], ...$groups['untracked']]);

        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        foreach ($groups as $status => $records) {
            $otherRecords = collect($groups)->except($status)->collapse();
            Livewire::test(ManageProducts::class)->filterTable('stock_status', $status)
                ->assertCanSeeTableRecords($records)
                ->assertCanNotSeeTableRecords($otherRecords);
        }
        $this->actingAs($admin);
        $this->get(OperationsDashboard::getUrl())->assertOk()
            ->assertSee(number_format($before + 2, 0, ',', '.').' hết hàng')
            ->assertSee('tab=out_of_stock')->assertSeeInOrder([$emptyVariants->name, '0 trong kho']);
    }

    public function test_confirm_and_return_adjust_only_the_selected_stock_once(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $simple = $this->product(['stock_quantity' => 10]);
        $configurable = $this->product(['variants_enabled' => true, 'stock_quantity' => 50]);
        $variant = $configurable->variants()->create(['name' => 'Đã chọn', 'stock_quantity' => 7]);
        $otherVariant = $configurable->variants()->create(['name' => 'Khác', 'stock_quantity' => 9]);
        $order = $this->order();
        $this->line($order, $simple, 2);
        $this->line($order, $simple, 3);
        $this->line($order, $configurable, 4, $variant);

        $progress = TestAction::make('updateProgress')->table($order);
        foreach (['confirmed', 'confirmed', 'processing', 'shipped', 'delivered'] as $status) {
            Livewire::test(ListOrders::class)->callAction($progress, ['status' => $status])->assertHasNoActionErrors();
            $this->assertSame(5, $simple->fresh()->stock_quantity);
            $this->assertSame(3, $variant->fresh()->stock_quantity);
        }
        $this->assertSame(50, $configurable->fresh()->stock_quantity);
        $this->assertSame(9, $otherVariant->fresh()->stock_quantity);

        Livewire::test(ListOrders::class)->callTableAction('delete', $order);
        $this->assertModelExists($order);
        $unconfirmed = $this->order();
        Livewire::test(ListOrders::class)->callTableBulkAction('delete', [$unconfirmed, $order]);
        $this->assertModelExists($unconfirmed);

        // Returning stock must use the quantities already deducted, even if a line is later corrected.
        $order->items()->where('product_variant_id', $variant->id)->update(['quantity' => 1]);
        foreach (['returned', 'returned'] as $status) {
            Livewire::test(ListOrders::class)->callAction($progress, ['status' => $status])->assertHasNoActionErrors();
            $this->assertSame(10, $simple->fresh()->stock_quantity);
            $this->assertSame(7, $variant->fresh()->stock_quantity);
        }
        $this->assertNull($order->fresh()->stock_deductions);
        $this->assertSame(50, $configurable->fresh()->stock_quantity);
        $this->assertSame(9, $otherVariant->fresh()->stock_quantity);
        Livewire::test(ListOrders::class)->callAction($progress, ['status' => 'refunded'])->assertHasNoActionErrors();
        $this->assertSame(10, $simple->fresh()->stock_quantity);
        $this->assertSame(7, $variant->fresh()->stock_quantity);
    }

    public function test_converted_quote_deducts_the_linked_variant_when_edited_into_fulfillment(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $product = $this->product(['variants_enabled' => true]);
        $variant = $product->variants()->create(['name' => 'Cỡ lớn', 'stock_quantity' => 4]);
        $quote = QuoteRequest::create([
            'reference' => Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0900000001', 'topic' => 'parts',
        ]);
        $item = $quote->items()->create([
            'product_id' => $product->id, 'product_variant_id' => $variant->id, 'product_name' => $product->name,
            'variant_name' => $variant->name, 'price_vnd' => 20000, 'quantity' => 2,
        ]);

        $order = app(CreateOrderFromQuote::class)->create($quote, [$item->id => 20000]);
        $this->assertSame(4, $variant->fresh()->stock_quantity);
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['status' => 'confirmed'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(2, $variant->fresh()->stock_quantity);
        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$order], ['status' => 'cancelled'])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame(4, $variant->fresh()->stock_quantity);
        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$order], ['status' => 'cancelled'])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame(4, $variant->fresh()->stock_quantity);
        $this->assertNull($order->fresh()->stock_deductions);
    }

    public function test_progress_and_edit_reject_skipped_steps_and_leave_order_and_stock_unchanged(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $product = $this->product(['stock_quantity' => 10]);
        $order = $this->order();
        $this->line($order, $product, 2);
        $progress = TestAction::make('updateProgress')->table($order);

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['status' => 'processing'])
            ->assertHasTableActionErrors(['status']);
        Livewire::test(ListOrders::class)->callAction($progress, ['status' => 'shipped', 'notes' => 'Lưu nhầm'])
            ->assertHasActionErrors(['status']);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertNull($order->fresh()->notes);
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertFalse($order->activities()->exists());

        foreach (['confirmed', 'shipped'] as $status) {
            Livewire::test(ListOrders::class)->callAction($progress, ['status' => $status])->assertHasNoActionErrors();
        }
        Livewire::test(ListOrders::class)->callAction($progress, ['status' => 'cancelled'])
            ->assertHasActionErrors(['status']);
        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertSame(8, $product->fresh()->stock_quantity);

        Livewire::test(ListOrders::class)->callAction($progress, ['status' => 'returned'])->assertHasNoActionErrors();
        Livewire::test(ListOrders::class)->callAction($progress, ['status' => 'confirmed'])->assertHasActionErrors(['status']);
        $this->assertSame('returned', $order->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertSame(3, $order->activities()->count());
    }

    public function test_bulk_return_rolls_back_stock_and_history_when_any_order_cannot_be_returned(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $product = $this->product(['stock_quantity' => 10]);
        $shipped = $this->order();
        $pending = $this->order();
        $this->line($shipped, $product, 2);
        $this->line($pending, $product, 3);

        $progress = TestAction::make('updateProgress')->table($shipped);
        foreach (['confirmed', 'shipped'] as $status) {
            Livewire::test(ListOrders::class)->callAction($progress, ['status' => $status])->assertHasNoActionErrors();
        }
        $deductions = $shipped->fresh()->stock_deductions;
        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$shipped, $pending], ['status' => 'returned'])
            ->assertHasTableBulkActionErrors(['status']);
        $this->assertSame('shipped', $shipped->fresh()->status);
        $this->assertSame($deductions, $shipped->fresh()->stock_deductions);
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame(8, $product->fresh()->stock_quantity);
        $this->assertSame(2, $shipped->activities()->count());
        $this->assertFalse($pending->activities()->exists());

        $legacy = $this->order(['status' => 'delivered']);
        $this->line($legacy, $product, 5);
        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$shipped, $legacy], ['status' => 'returned'])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame('returned', $legacy->fresh()->status);
        $this->assertSame('returned', $shipped->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock_quantity);
    }

    public function test_bulk_confirmation_does_not_partially_change_orders_when_stock_is_insufficient(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $product = $this->product(['stock_quantity' => 4]);
        $first = $this->order();
        $second = $this->order();
        $this->line($first, $product, 3);
        $this->line($second, $product, 2);

        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$first, $second], ['status' => 'confirmed'])
            ->assertHasTableBulkActionErrors(['status']);
        $this->assertSame(4, $product->fresh()->stock_quantity);
        $this->assertSame('pending', $first->fresh()->status);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertNull($first->fresh()->stock_deductions);
        $this->assertFalse($first->activities()->exists());
        $this->assertFalse($second->activities()->exists());
    }

    public function test_creating_a_confirmed_order_checks_stock_and_does_not_create_incomplete_orders(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $unknown = $this->product();
        $available = $this->product(['stock_quantity' => 3]);
        $data = ['number' => 'STOCK-CREATE', 'customer_name' => 'Khách kiểm thử', 'status' => 'confirmed'];

        Livewire::test(ListOrders::class)->callAction('create', $data + [
            'manual_items' => [['product_id' => $unknown->id, 'quantity' => 1, 'unit_price_vnd' => 1000]],
        ])->assertHasActionErrors(['status']);
        $this->assertDatabaseMissing('orders', ['number' => $data['number']]);

        Livewire::test(ListOrders::class)->callAction('create', $data + [
            'manual_items' => [['product_id' => $available->id, 'quantity' => 3, 'unit_price_vnd' => 1000]],
        ])->assertHasNoActionErrors();
        $this->assertSame(0, $available->fresh()->stock_quantity);
        $this->assertDatabaseHas('orders', ['number' => $data['number'], 'status' => 'confirmed']);
    }

    public function test_cancel_does_not_restore_stock_for_orders_confirmed_before_tracking(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $product = $this->product(['stock_quantity' => 8]);
        $existing = $this->order(['status' => 'confirmed']);
        $pending = $this->order();
        $this->line($existing, $product, 4);
        $this->line($pending, $product, 2);

        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$existing, $pending], ['status' => 'cancelled'])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame(8, $product->fresh()->stock_quantity);
    }

    private function product(array $attributes = []): Product
    {
        $id = (string) Str::ulid();
        $category = Category::create(['name' => 'Danh mục '.$id, 'slug' => 'stock-'.strtolower($id)]);

        return Product::create($attributes + ['category_id' => $category->id, 'slug' => 'stock-part-'.strtolower($id), 'name' => 'Mặt hàng '.$id]);
    }

    private function order(array $attributes = []): Order
    {
        return Order::create($attributes + [
            'number' => 'STOCK-'.Str::ulid(), 'customer_name' => 'Khách kiểm thử', 'status' => 'pending',
            'subtotal_vnd' => 0, 'total_vnd' => 0, 'ordered_at' => now(),
        ]);
    }

    private function line(Order $order, Product $product, int $quantity, ?ProductVariant $variant = null): void
    {
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'product_variant_id' => $variant?->id, 'variant_name' => $variant?->name,
            'quantity' => $quantity, 'unit_price_vnd' => 0, 'total_vnd' => 0,
        ]);
    }
}
