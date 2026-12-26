<?php

namespace Tests\Feature;

use App\Filament\Pages\Inventory;
use App\Inventory\AdjustStock;
use App\Inventory\StockItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\AdminTestCase;

class InventoryPageTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_warehouse_receives_issues_and_counts_products_and_variants(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $simple = $this->product(['stock_quantity' => 8]);
        $configurable = $this->product(['variants_enabled' => true, 'stock_quantity' => 90]);
        $variant = $configurable->variants()->create(['name' => '80 mm', 'sku' => 'INV-'.Str::ulid()]);
        $item = StockItem::findOrFail('p'.$simple->id);
        $variantItem = StockItem::findOrFail('v'.$variant->id);
        $this->assertNull(StockItem::find('p'.$configurable->id));

        $this->get(Inventory::getUrl())->assertOk()->assertSee('Chưa kiểm kê');

        Livewire::test(Inventory::class)
            ->callAction(TestAction::make('receive')->table($item), ['quantity' => 5, 'note' => 'Lô tháng 12'])->assertHasNoActionErrors()
            ->callAction(TestAction::make('issue')->table($item), ['quantity' => 3])->assertHasNoActionErrors()
            ->callAction(TestAction::make('issue')->table($item), ['quantity' => 11])->assertHasActionErrors(['quantity']);
        $this->assertSame(10, $simple->fresh()->stock_quantity);
        $this->assertSame(
            [[8, 13, 'Nhập kho: Lô tháng 12'], [13, 10, 'Xuất kho']],
            StockAdjustment::where('product_id', $simple->id)->orderBy('id')->get()
                ->map(fn ($entry) => [$entry->quantity_before, $entry->quantity_after, $entry->reason])->all(),
        );

        Livewire::test(Inventory::class)->searchTable($variant->sku)
            ->assertCanSeeTableRecords([$variantItem])->assertCanNotSeeTableRecords([$item])
            ->assertActionHidden(TestAction::make('receive')->table($variantItem))
            ->callAction(TestAction::make('count')->table($variantItem), ['quantity' => 4, 'reason' => 'Kiểm kê'])->assertHasNoActionErrors()
            ->assertActionVisible(TestAction::make('receive')->table($variantItem))
            ->callAction(TestAction::make('receive')->table($variantItem), ['quantity' => 2])->assertHasNoActionErrors();
        $this->assertSame(6, $variant->fresh()->stock_quantity);
        $this->assertSame(90, $configurable->fresh()->stock_quantity);
    }

    public function test_movements_use_the_current_quantity_and_reject_invalid_changes(): void
    {
        $user = User::factory()->create(['staff_role' => 'warehouse']);
        $product = $this->product(['stock_quantity' => 5]);
        $stale = Product::find($product->id);
        $product->update(['stock_quantity' => 2]);
        $stock = app(AdjustStock::class);

        $stock->move($stale, 'receive', ['quantity' => 4], $user);
        $this->assertSame(6, $product->fresh()->stock_quantity);

        foreach ([['issue', 7], ['issue', 0], ['receive', -1], ['receive', AdjustStock::MAX_QUANTITY]] as [$direction, $quantity]) {
            try {
                $stock->move($product, $direction, ['quantity' => $quantity], $user);
                $this->fail("Expected {$direction} {$quantity} to be rejected");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('quantity', $exception->errors());
            }
        }
        $this->assertSame(6, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockAdjustment::where('product_id', $product->id)->count());
    }

    public function test_product_photo_and_details_open_without_leaving_the_page(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $product = $this->product([
            'variants_enabled' => true, 'image_path' => 'https://example.test/part.webp', 'summary' => 'Dùng cho xe 3 tấn',
        ]);
        $variant = $product->variants()->create(['name' => '80 mm', 'price_vnd' => 1250000, 'stock_quantity' => 4]);
        $item = StockItem::findOrFail('v'.$variant->id);

        Livewire::test(Inventory::class)->searchTable($product->name)
            ->assertSeeHtml('https://example.test/part.webp')
            ->mountAction(TestAction::make('viewProduct')->table($item))
            ->assertMountedActionModalSee([$product->name.' · 80 mm', '1.250.000 ₫', 'Danh mục kho', 'Dùng cho xe 3 tấn', 'Sửa sản phẩm']);
    }

    public function test_quantity_is_typed_directly_in_the_table_and_recorded(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $product = $this->product(['stock_quantity' => 8]);
        $configurable = $this->product(['variants_enabled' => true]);
        $variant = $configurable->variants()->create(['name' => '80 mm']);
        $page = Livewire::test(Inventory::class);

        $page->call('updateTableColumnState', 'stock_quantity', 'p'.$product->id, '250');
        $page->call('updateTableColumnState', 'stock_quantity', 'v'.$variant->id, '37');
        $this->assertSame(250, $product->fresh()->stock_quantity);
        $this->assertSame(37, $variant->fresh()->stock_quantity);

        foreach (['250', '', '-1', '1.5', 'abc', '2147483648'] as $input) {
            $page->call('updateTableColumnState', 'stock_quantity', 'p'.$product->id, $input);
        }
        $this->assertSame(250, $product->fresh()->stock_quantity);
        $entry = StockAdjustment::where('product_id', $product->id)->sole();
        $this->assertSame([8, 250, 'Sửa trực tiếp trên bảng tồn kho'], [$entry->quantity_before, $entry->quantity_after, $entry->reason]);
    }

    public function test_category_filter_includes_child_categories(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $prefix = 'Lọc '.Str::ulid();
        [$inChild, $elsewhere] = [$this->product(['name' => $prefix]), $this->product(['name' => $prefix])];
        $parent = Category::create(['name' => 'Danh mục cha', 'slug' => 'inventory-parent-'.Str::lower(Str::ulid())]);
        $inChild->category->update(['parent_id' => $parent->id, 'name' => 'Danh mục con']);
        $item = StockItem::findOrFail('p'.$inChild->id);

        foreach ([$parent->id, $inChild->category_id] as $category) {
            Livewire::test(Inventory::class)->searchTable($prefix)->filterTable('category', $category)
                ->assertCanSeeTableRecords([$item])->assertCountTableRecords(1)->assertSee('Danh mục con');
        }
        Livewire::test(Inventory::class)->searchTable($prefix)->assertCountTableRecords(2);
        $this->assertNotSame($inChild->category_id, $elsewhere->category_id);
    }

    public function test_storefront_visibility_can_be_switched_in_the_table(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $product = $this->product(['stock_quantity' => 5]);

        foreach ([true, false] as $visible) {
            Livewire::test(Inventory::class)->call('updateTableColumnState', 'product.show_stock', 'p'.$product->id, $visible);
            $this->assertSame($visible, $product->fresh()->show_stock);
        }
        $this->assertSame(5, $product->fresh()->stock_quantity);
    }

    public function test_status_filter_separates_low_empty_and_uncounted_items(): void
    {
        config(['admin-notifications.low_stock_threshold' => 5]);
        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $prefix = 'Kho '.Str::ulid();
        $items = collect(['in_stock' => 6, 'low' => 5, 'out' => 0, 'untracked' => null])->map(
            fn (?int $quantity): StockItem => StockItem::findOrFail('p'.$this->product(['name' => $prefix, 'stock_quantity' => $quantity])->id),
        );

        foreach ($items as $status => $item) {
            Livewire::test(Inventory::class)->searchTable($prefix)->filterTable('status', $status)
                ->assertCanSeeTableRecords([$item])->assertCountTableRecords(1);
        }
    }

    public function test_sales_and_accounting_cannot_open_inventory(): void
    {
        foreach (['sales', 'accounting'] as $role) {
            $this->actingAs(User::factory()->create(['staff_role' => $role]));
            $this->get(Inventory::getUrl())->assertForbidden();
        }
    }

    private function product(array $data = []): Product
    {
        $id = strtolower((string) Str::ulid());
        $category = Category::create(['name' => 'Danh mục kho', 'slug' => 'inventory-category-'.$id]);

        return Product::create($data + ['category_id' => $category->id, 'name' => 'Phụ tùng '.$id, 'slug' => 'inventory-'.$id]);
    }
}
