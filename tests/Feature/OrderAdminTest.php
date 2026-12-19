<?php

namespace Tests\Feature;

use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Orders\CreateOrderFromQuote;
use App\Storefront\VisitStatistics;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\AdminTestCase;

class OrderAdminTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_admin_saves_shipping_details_in_both_order_forms_and_tracks_changes(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Livewire::test(ListOrders::class)->callAction('create', [
            'number' => 'DH-SHIPPING', 'customer_name' => 'Khách giao hàng', 'phone' => '0912345678', 'status' => 'confirmed',
            'shipping_carrier' => 'Vận chuyển A', 'tracking_number' => 'QA-001',
        ])->assertHasNoActionErrors();
        $order = Order::where('number', 'DH-SHIPPING')->sole();
        $this->assertSame('QA-001', $order->tracking_number);

        $this->get(OrderResource::getUrl())->assertOk()
            ->assertSee('fi-ac-icon-btn-action', escape: false)
            ->assertSee('aria-label="Cập nhật tiến độ"', escape: false);

        $progress = TestAction::make('updateProgress')->table($order);
        Livewire::test(ListOrders::class)->callAction($progress, ['tracking_number' => str_repeat('a', 101)])
            ->assertHasActionErrors(['tracking_number' => 'max']);
        Livewire::test(ListOrders::class)->callAction($progress, [
            'status' => 'shipped', 'shipping_carrier' => 'Vận chuyển B', 'tracking_number' => 'QA-002',
        ])->assertHasNoActionErrors();

        $update = $order->activities()->where('event', 'updated')->sole();
        $this->assertSame($admin->id, $update->actor_id);
        $this->assertSame('QA-001', $update->changes['tracking_number']['before']);
        $this->assertSame('QA-002', $update->changes['tracking_number']['after']);
        $this->get(OrderResource::getUrl('history', ['record' => $order]))->assertOk()
            ->assertSee('Vận chuyển A → Vận chuyển B')->assertSee('QA-001 → QA-002');

        config(['app.surface' => 'app']);
        Route::middleware('web')->group(base_path('routes/storefront.php'));
        Route::getRoutes()->refreshNameLookups();
        $this->post('/tra-cuu-don-hang', ['number' => $order->number, 'phone' => '0912345678'])
            ->assertOk()->assertSee('Vận chuyển B')->assertSee('QA-002')->assertDontSee('QA-001');

        config(['app.surface' => 'admin']);
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['tracking_number' => null])
            ->assertHasNoTableActionErrors();
        $this->assertNull($order->fresh()->tracking_number);
        $this->assertSame('Vận chuyển B', $order->fresh()->shipping_carrier);
    }

    public function test_admin_can_correct_customer_phone_on_quotes_and_orders(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $quote = QuoteRequest::create(['reference' => Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0900000001', 'topic' => 'parts']);
        $order = Order::create([
            'number' => 'DH-CORRECT-PHONE', 'customer_name' => 'Khách đặt đơn', 'phone' => $quote->phone,
            'subtotal_vnd' => 1000, 'total_vnd' => 1000, 'ordered_at' => now(),
        ]);

        Livewire::test(ManageQuoteRequests::class)->callTableAction('edit', $quote, ['phone' => '09------'])
            ->assertHasTableActionErrors(['phone']);
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['phone' => '09123'])
            ->assertHasTableActionErrors(['phone']);
        $this->assertSame('0900000001', $quote->fresh()->phone);
        $this->assertSame('0900000001', $order->fresh()->phone);
        Livewire::test(ManageQuoteRequests::class)->callTableAction('edit', $quote, ['phone' => '+84 912 345 678'])
            ->assertHasNoTableActionErrors();
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['phone' => '0912.345.679'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('+84 912 345 678', $quote->fresh()->phone);

        config(['app.surface' => 'app']);
        Route::middleware('web')->group(base_path('routes/storefront.php'));
        Route::getRoutes()->refreshNameLookups();
        $this->post('/tra-cuu-don-hang', ['number' => $order->number, 'phone' => '0900000001'])
            ->assertOk()->assertSee('Không tìm thấy đơn hàng');
        $this->post('/tra-cuu-don-hang', ['number' => $order->number, 'phone' => '+84912345679'])
            ->assertOk()->assertSee('Trạng thái đơn hàng');
    }

    public function test_manual_order_without_items_requires_consistent_payment(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $data = ['number' => 'DH-RECONCILE', 'customer_name' => 'Khách kiểm thử', 'total_vnd' => '1000.50'];

        Livewire::test(ListOrders::class)->callAction('create', $data + ['payment_status' => 'paid', 'paid_vnd' => '1000.49'])
            ->assertHasActionErrors(['payment_status']);
        Livewire::test(ListOrders::class)->callAction('create', $data + ['payment_status' => 'paid', 'paid_vnd' => '1000.51'])
            ->assertHasActionErrors(['paid_vnd']);
        $this->assertDatabaseMissing('orders', ['number' => $data['number']]);

        Livewire::test(ListOrders::class)->callAction('create', $data + ['payment_status' => 'paid', 'paid_vnd' => '1000.50'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('orders', ['number' => $data['number'], 'payment_status' => 'paid', 'paid_vnd' => '1000.50']);
    }

    public function test_invalid_payment_edit_does_not_confirm_an_order_or_deduct_stock(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Kho đối soát', 'slug' => 'payment-stock']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Bộ lọc', 'slug' => 'payment-filter', 'stock_quantity' => 5]);
        $order = Order::create([
            'number' => 'DH-EDIT-PAYMENT', 'customer_name' => 'Khách kiểm thử', 'ordered_at' => now(),
            'subtotal_vnd' => '1000.50', 'total_vnd' => '1000.50', 'paid_vnd' => '400.25', 'payment_status' => 'partially_paid',
        ]);
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 1, 'unit_price_vnd' => 1000, 'total_vnd' => 1000]);

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['status' => 'confirmed', 'total_vnd' => '400.24'])
            ->assertHasTableActionErrors(['paid_vnd']);
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['status' => 'confirmed', 'payment_status' => 'paid'])
            ->assertHasTableActionErrors(['payment_status']);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertFalse($order->activities()->exists());

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['status' => 'confirmed', 'total_vnd' => '400.25', 'payment_status' => 'paid'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(4, $product->fresh()->stock_quantity);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_unrelated_edits_preserve_historical_payment_values(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $order = Order::create([
            'number' => 'DH-PAYMENT-LEGACY', 'customer_name' => 'Khách cũ', 'ordered_at' => now(),
            'subtotal_vnd' => '1000.00', 'total_vnd' => '1000.00', 'paid_vnd' => '400.25', 'payment_status' => 'paid',
        ]);

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['notes' => 'Bổ sung địa chỉ', 'total_vnd' => '1000'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Bổ sung địa chỉ', $order->fresh()->notes);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('400.25', $order->fresh()->paid_vnd);
        $this->assertFalse($order->activities()->exists());
    }

    public function test_manual_order_saves_the_calculated_total_with_catalog_snapshots(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Mặt hàng kiểm thử', 'slug' => 'manual-order-items']);
        $part = Product::create([
            'category_id' => $category->id, 'name' => 'Bộ lọc', 'slug' => 'manual-filter', 'sku' => 'LOC-1', 'price_vnd' => 120000,
        ]);
        $configurable = Product::create([
            'category_id' => $category->id, 'name' => 'Bánh xe', 'slug' => 'manual-wheel', 'variants_enabled' => true,
        ]);
        $variant = $configurable->variants()->create(['name' => 'Cỡ lớn', 'sku' => 'BANH-L', 'price_vnd' => 175000]);
        $items = [
            ['product_id' => $part->id, 'quantity' => 2, 'unit_price_vnd' => '120000.25'],
            ['product_id' => $configurable->id, 'product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price_vnd' => 175000],
        ];

        Livewire::test(ListOrders::class)->callAction('create', [
            'number' => 'DH-MANUAL-CATALOG', 'customer_name' => 'Khách đặt qua điện thoại',
            'manual_items' => $items, 'subtotal_vnd' => 1, 'total_vnd' => 2,
            'discount_vnd' => '10000.25', 'shipping_vnd' => 25000, 'tax_vnd' => '5000.50', 'paid_vnd' => 150000,
        ])->assertHasNoActionErrors();

        $order = Order::where('number', 'DH-MANUAL-CATALOG')->sole();
        $this->assertSame('415000.50', $order->subtotal_vnd);
        $this->assertSame('435000.75', $order->total_vnd);
        $this->assertSame('partially_paid', $order->payment_status);
        $this->assertSame(2, $order->items()->count());
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id, 'product_id' => $configurable->id, 'product_variant_id' => $variant->id,
            'product_name' => 'Bánh xe', 'variant_name' => 'Cỡ lớn', 'sku' => 'BANH-L', 'total_vnd' => 175000,
        ]);
        $this->get(OrderResource::getUrl(parameters: ['search' => $order->number]))
            ->assertOk()->assertSee('435.000,75 ₫');
    }

    public function test_manual_order_rejects_mismatched_variants_and_invalid_totals(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Mặt hàng kiểm thử', 'slug' => 'manual-order-validation']);
        $part = Product::create([
            'category_id' => $category->id, 'name' => 'Bánh xe', 'slug' => 'manual-order-validated-wheel', 'variants_enabled' => true,
        ]);
        $otherProduct = Product::create([
            'category_id' => $category->id, 'name' => 'Vòng bi', 'slug' => 'manual-order-other-bearing', 'variants_enabled' => true,
        ]);
        $variant = $part->variants()->create(['name' => 'Cỡ lớn']);
        $wrongVariant = $otherProduct->variants()->create(['name' => 'Cỡ nhỏ']);
        $data = ['number' => 'DH-MANUAL-INVALID', 'customer_name' => 'Khách kiểm thử'];
        $line = ['product_id' => $part->id, 'product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price_vnd' => 10000];

        Livewire::test(ListOrders::class)->callAction('create', $data + [
            'manual_items' => [array_replace($line, ['product_variant_id' => $wrongVariant->id])],
        ])->assertHasActionErrors();
        Livewire::test(ListOrders::class)->callAction('create', $data + [
            'manual_items' => [$line], 'paid_vnd' => 10001,
        ])->assertHasActionErrors(['paid_vnd']);
        Livewire::test(ListOrders::class)->callAction('create', $data + [
            'manual_items' => [$line], 'discount_vnd' => 10001,
        ])->assertHasActionErrors(['manual_items']);

        $this->assertDatabaseMissing('orders', ['number' => $data['number']]);
    }

    public function test_admin_confirms_quote_prices_and_creates_one_order_with_snapshots(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $quote = QuoteRequest::create([
            'reference' => Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0912345678',
            'address' => 'Kho khách hàng', 'topic' => 'parts', 'status' => 'contacted',
            'internal_notes' => 'Giao hàng tại kho',
        ]);
        $pricedItem = $quote->items()->create(['product_name' => 'Bộ lọc', 'quantity' => 1, 'price_vnd' => 100000]);
        $unpricedItem = $quote->items()->create([
            'product_name' => 'Bạc đạn', 'variant_name' => 'Cỡ lớn', 'sku' => 'BR-L', 'quantity' => 2,
        ]);
        $action = TestAction::make('convertToOrder')->table($quote);

        Livewire::test(ManageQuoteRequests::class)->mountAction($action)
            ->assertSchemaStateSet(['prices' => [$pricedItem->id => 100000, $unpricedItem->id => null]])
            ->callMountedAction()->assertHasFormErrors(['prices.'.$unpricedItem->id => 'required']);
        $this->assertNull($quote->order()->first());

        Livewire::test(ManageQuoteRequests::class)->callAction($action, [
            'prices' => [$pricedItem->id => 100000, $unpricedItem->id => 75000],
        ])->assertHasNoFormErrors();

        $order = $quote->order()->sole();
        $this->assertSame('250000.00', $order->total_vnd);
        $this->assertSame('pending', $order->status);
        $this->assertSame($quote->phone, $order->phone);
        $this->assertSame($quote->address, $order->shipping_address);
        $this->assertStringContainsString($quote->internal_notes, $order->notes);
        $this->assertSame('closed', $quote->fresh()->status);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id, 'product_name' => 'Bạc đạn', 'variant_name' => 'Cỡ lớn',
            'sku' => 'BR-L', 'quantity' => 2, 'unit_price_vnd' => 75000, 'total_vnd' => 150000,
        ]);
        $this->assertSame($order->id, app(CreateOrderFromQuote::class)->create($quote, [])->id);
        $this->assertSame(1, $quote->order()->count());

        Livewire::test(ManageQuoteRequests::class)
            ->assertActionHidden($action)
            ->assertActionVisible(TestAction::make('viewOrder')->table($quote));
    }

    public function test_total_overflow_leaves_the_quote_open_and_creates_no_order(): void
    {
        $quote = QuoteRequest::create([
            'reference' => Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0912345678', 'topic' => 'parts',
        ]);
        $item = $quote->items()->create(['product_name' => 'Bộ lọc', 'quantity' => 2]);

        try {
            app(CreateOrderFromQuote::class)->create($quote, [$item->id => CreateOrderFromQuote::MAX_AMOUNT_VND]);
            $this->fail('An order above the database amount limit was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('prices.'.$item->id, $exception->errors());
        }

        $this->assertNull($quote->order()->first());
        $this->assertSame('new', $quote->fresh()->status);
    }

    public function test_order_progress_update_preserves_imported_amounts(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $order = Order::create([
            'legacy_id' => Str::uuid(), 'number' => 'MGA-OLD-1', 'customer_name' => 'Khách cũ',
            'phone' => '0912345678', 'status' => 'confirmed', 'payment_status' => 'paid',
            'subtotal_vnd' => 100000, 'shipping_vnd' => '123.45', 'total_vnd' => '100123.45',
            'paid_vnd' => '100123.45', 'ordered_at' => now(),
        ]);

        $action = TestAction::make('updateProgress')->table($order);
        Livewire::test(ListOrders::class)->callAction($action, ['status' => 'bad-status'])
            ->assertHasFormErrors(['status']);
        Livewire::test(ListOrders::class)->callAction($action, ['status' => 'shipped', 'notes' => 'Đã bàn giao đơn vị vận chuyển'])
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame('shipped', $order->status);
        $this->assertSame('Đã bàn giao đơn vị vận chuyển', $order->notes);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('100123.45', $order->total_vnd);
        $this->assertSame('100123.45', $order->paid_vnd);

        config(['app.surface' => 'app']);
        Route::middleware('web')->group(base_path('routes/storefront.php'));
        Route::getRoutes()->refreshNameLookups();
        $this->post('/tra-cuu-don-hang', ['number' => $order->number, 'phone' => $order->phone])
            ->assertOk()->assertSee('Đang giao')->assertSee('Đã thanh toán')
            ->assertDontSee('Đã bàn giao đơn vị vận chuyển');
    }

    public function test_dashboard_links_to_pending_orders_and_shows_storefront_metrics(): void
    {
        $this->get(OrderResource::getUrl())->assertRedirect();
        $this->actingAs(User::factory()->create())->get(QuoteRequestResource::getUrl())->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        app(VisitStatistics::class)->record((string) Str::uuid());
        $pendingOrders = OrderResource::getUrl(parameters: ['filters' => ['status' => ['value' => 'pending']]]);
        $this->get(OperationsDashboard::getUrl())->assertOk()
            ->assertSee($pendingOrders)->assertSee('Đơn chờ xác nhận')
            ->assertSee('Lượt truy cập 7 ngày')->assertSee('Hoạt động trong 5 phút');

        Livewire::withQueryParams(['filters' => ['status' => ['value' => 'pending']]])
            ->test(ListOrders::class)->assertSet('tableFilters.status.value', 'pending');
    }

    public function test_recording_payment_updates_the_status_and_rejects_excess_amounts(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $order = Order::create([
            'number' => 'MGA-PAY-1', 'customer_name' => 'Khách đặt đơn',
            'subtotal_vnd' => '120000.45', 'total_vnd' => '120000.45', 'ordered_at' => now(),
        ])->refresh();
        $action = TestAction::make('recordPayment')->table($order);

        Livewire::test(ListOrders::class)->callAction($action, ['amount_vnd' => '120000.46', 'method' => 'cash', 'reference' => 'TOO-MUCH'])
            ->assertHasFormErrors(['amount_vnd']);
        $this->assertSame('0.00', $order->fresh()->paid_vnd);

        Livewire::test(ListOrders::class)->callAction($action, ['amount_vnd' => '50000.45', 'method' => 'cash', 'reference' => 'FIRST'])->assertHasNoFormErrors();
        $this->assertSame('partially_paid', $order->fresh()->payment_status);

        Livewire::test(ListOrders::class)->callAction($action, ['amount_vnd' => '70000.00', 'method' => 'cash', 'reference' => 'SECOND'])->assertHasNoFormErrors();
        $order->refresh();
        $this->assertSame('120000.45', $order->paid_vnd);
        $this->assertSame('paid', $order->payment_status);
    }
}
