<?php

namespace Tests\Feature\E2E\Tier1;

use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Models\Order;
use App\Models\QuoteRequest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class OperationsHubE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    public function test_quote_request_index_loads_and_displays_navigation_badge_for_new_quotes(): void
    {
        $this->actingAsAdmin();
        $baselineNew = QuoteRequest::where('status', 'new')->count();

        $newQuote = $this->createQuoteRequest(['status' => 'new']);
        $closedQuote = $this->createQuoteRequest(['status' => 'closed']);

        $this->get(QuoteRequestResource::getUrl('index'))
            ->assertOk()
            ->assertSee($newQuote->customer_name)
            ->assertSee($closedQuote->customer_name);

        $badge = QuoteRequestResource::getNavigationBadge();
        $this->assertSame((string) ($baselineNew + 1), (string) $badge);
    }

    public function test_quote_request_triage_saves_internal_notes_and_status(): void
    {
        $this->actingAsAdmin();
        $this->assertTrue(Schema::hasColumn('quote_requests', 'internal_notes'), 'quote_requests.internal_notes column must exist (Feature #8)');

        $quote = $this->createQuoteRequest(['status' => 'new']);

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('edit', $quote, [
                'status' => 'contacted',
                'internal_notes' => 'Đã gọi điện báo giá lọc thủy lực, khách hẹn xác nhận chiều mai.',
            ])
            ->assertHasNoTableActionErrors();

        $quote->refresh();
        $this->assertSame('contacted', $quote->status);
        $this->assertSame('Đã gọi điện báo giá lọc thủy lực, khách hẹn xác nhận chiều mai.', $quote->internal_notes);
    }

    public function test_quote_request_modal_displays_formatted_item_prices_subtotal_and_contact_links(): void
    {
        $this->actingAsAdmin();
        $quote = $this->createQuoteRequest([
            'phone' => '0909888777',
            'email' => 'triage@example.test',
        ], [
            ['product_name' => 'Lọc dầu Toyota 8FD25', 'quantity' => 2, 'price_vnd' => 350000],
            ['product_name' => 'Bố thắng xe nâng', 'quantity' => 1, 'price_vnd' => 500000],
        ]);

        $component = Livewire::test(ManageQuoteRequests::class)
            ->mountTableAction('edit', $quote);

        $modalHtml = $component->html(true).implode('', $component->effects['partials'] ?? []);

        $this->assertStringContainsString('Lọc dầu Toyota 8FD25', $modalHtml);
        $this->assertStringContainsString('350.000', $modalHtml);
        $this->assertStringContainsString('500.000', $modalHtml);
        $this->assertStringContainsString('1.200.000', $modalHtml);
        $this->assertStringContainsString('tel:0909888777', $modalHtml);
        $this->assertStringContainsString('mailto:triage@example.test', $modalHtml);
    }

    public function test_quote_request_quick_action_marks_quote_as_contacted_and_closed(): void
    {
        $this->actingAsAdmin();
        $quote = $this->createQuoteRequest(['status' => 'new']);

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('markContacted', $quote)
            ->assertHasNoTableActionErrors();

        $this->assertSame('contacted', $quote->fresh()->status);

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('close', $quote)
            ->assertHasNoTableActionErrors();

        $this->assertSame('closed', $quote->fresh()->status);
    }

    public function test_quote_request_convert_to_order_creates_order_with_items_and_updates_quote_status(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $product = $this->createProduct($category, ['name' => 'Bơm thủy lực Komatsu', 'sku' => $this->uniqueSku('KMT'), 'price_vnd' => 1200000]);

        $quote = $this->createQuoteRequest([
            'customer_name' => 'Công ty Logistics Miền Nam',
            'phone' => '0901234567',
            'email' => 'logistics@example.test',
            'address' => '123 Quốc lộ 1A, Thủ Đức',
            'status' => 'new',
        ], [
            [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => 2,
                'price_vnd' => 1200000,
            ],
        ]);

        $orderCountBefore = Order::count();

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('convertToOrder', $quote)
            ->assertHasNoTableActionErrors();

        $this->assertSame($orderCountBefore + 1, Order::count());
        $this->assertSame('contacted', $quote->fresh()->status);

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('Công ty Logistics Miền Nam', $order->customer_name);
        $this->assertSame('0901234567', $order->phone);
        $this->assertSame('123 Quốc lộ 1A, Thủ Đức', $order->shipping_address);
        $this->assertSame('pending', $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertEquals(2400000, (float) $order->subtotal_vnd);
        $this->assertEquals(2400000, (float) $order->total_vnd);

        $orderItem = $order->items()->sole();
        $this->assertSame($product->id, $orderItem->product_id);
        $this->assertSame(2, (int) $orderItem->quantity);
        $this->assertEquals(1200000, (float) $orderItem->unit_price_vnd);
        $this->assertEquals(2400000, (float) $orderItem->total_vnd);
    }

    public function test_quote_request_status_tabs_and_filters_narrow_records(): void
    {
        $this->actingAsAdmin();
        $newQuote = $this->createQuoteRequest(['status' => 'new', 'topic' => 'parts']);
        $contactedQuote = $this->createQuoteRequest(['status' => 'contacted', 'topic' => 'service']);
        $closedQuote = $this->createQuoteRequest(['status' => 'closed', 'topic' => 'rental']);

        Livewire::test(ManageQuoteRequests::class)
            ->set('activeTab', 'new')
            ->assertCanSeeTableRecords([$newQuote])
            ->assertCanNotSeeTableRecords([$contactedQuote, $closedQuote])
            ->set('activeTab', 'contacted')
            ->assertCanSeeTableRecords([$contactedQuote])
            ->assertCanNotSeeTableRecords([$newQuote, $closedQuote]);

        Livewire::test(ManageQuoteRequests::class)
            ->filterTable('topic', 'service')
            ->assertCanSeeTableRecords([$contactedQuote])
            ->assertCanNotSeeTableRecords([$newQuote, $closedQuote]);
    }

    public function test_quote_request_global_search_matches_reference_customer_phone_and_email(): void
    {
        $this->actingAsAdmin();
        $quote = $this->createQuoteRequest([
            'customer_name' => 'Kho Vận Hải Phòng Alpha',
            'phone' => '0987654321',
            'email' => 'haiphong-alpha@example.test',
        ]);

        $this->assertNotEmpty(QuoteRequestResource::getGloballySearchableAttributes());

        $byReference = QuoteRequestResource::getGlobalSearchResults($quote->reference);
        $byName = QuoteRequestResource::getGlobalSearchResults('Kho Vận Hải Phòng Alpha');
        $byPhone = QuoteRequestResource::getGlobalSearchResults('0987654321');
        $byEmail = QuoteRequestResource::getGlobalSearchResults('haiphong-alpha@example.test');

        $this->assertGreaterThanOrEqual(1, $byReference->count());
        $this->assertGreaterThanOrEqual(1, $byName->count());
        $this->assertGreaterThanOrEqual(1, $byPhone->count());
        $this->assertGreaterThanOrEqual(1, $byEmail->count());
    }

    public function test_quote_request_delete_and_bulk_status_update_work(): void
    {
        $this->actingAsAdmin();
        $quoteToDelete = $this->createQuoteRequest(['status' => 'closed']);
        $quoteA = $this->createQuoteRequest(['status' => 'new']);
        $quoteB = $this->createQuoteRequest(['status' => 'new']);

        Livewire::test(ManageQuoteRequests::class)
            ->callTableAction('delete', $quoteToDelete)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('quote_requests', ['id' => $quoteToDelete->id]);

        Livewire::test(ManageQuoteRequests::class)
            ->callTableBulkAction('updateStatus', [$quoteA, $quoteB], ['status' => 'contacted'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('contacted', $quoteA->fresh()->status);
        $this->assertSame('contacted', $quoteB->fresh()->status);
    }

    public function test_order_index_loads_and_displays_navigation_badge_for_pending_orders(): void
    {
        $this->actingAsAdmin();
        $baselinePending = Order::where('status', 'pending')->count();

        $pendingOrder = $this->createOrder(['status' => 'pending']);
        $deliveredOrder = $this->createOrder(['status' => 'delivered', 'payment_status' => 'paid']);

        $this->get(OrderResource::getUrl('index'))
            ->assertOk()
            ->assertSee($pendingOrder->number)
            ->assertSee($deliveredOrder->number);

        $badge = OrderResource::getNavigationBadge();
        $this->assertSame((string) ($baselinePending + 1), (string) $badge);
    }

    public function test_admin_can_create_manual_order_via_order_resource(): void
    {
        $this->actingAsAdmin();
        $orderNumber = $this->uniqueOrderNumber('MAN');

        $this->createOrderViaResource([
            'number' => $orderNumber,
            'customer_name' => 'Công ty Cơ khí Bình Chánh',
            'phone' => '0903111222',
            'email' => 'cokhi@example.test',
            'shipping_address' => 'KCN Lê Minh Xuân, Bình Chánh',
            'status' => 'confirmed',
            'payment_status' => 'pending',
            'subtotal_vnd' => 1500000,
            'discount_vnd' => 100000,
            'shipping_vnd' => 50000,
            'tax_vnd' => 0,
            'total_vnd' => 1450000,
            'paid_vnd' => 0,
            'ordered_at' => now()->format('Y-m-d H:i:s'),
            'notes' => 'Đơn đặt trực tiếp qua điện thoại',
        ]);

        $this->assertDatabaseHas('orders', [
            'number' => $orderNumber,
            'customer_name' => 'Công ty Cơ khí Bình Chánh',
            'status' => 'confirmed',
        ]);
    }

    public function test_admin_can_update_order_status_payment_status_paid_amount_shipping_and_notes(): void
    {
        $this->actingAsAdmin();
        $order = $this->createOrder([
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal_vnd' => 2000000,
            'total_vnd' => 2000000,
            'paid_vnd' => 0,
        ]);

        $this->editOrderViaResource($order, [
            'status' => 'shipped',
            'payment_status' => 'partially_paid',
            'paid_vnd' => 1000000,
            'shipping_address' => 'Kho mới Quận 7, TP.HCM',
            'notes' => 'Đã đặt cọc 50%, đang giao chành xe',
        ]);

        $order->refresh();
        $this->assertSame('shipped', $order->status);
        $this->assertSame('partially_paid', $order->payment_status);
        $this->assertEquals(1000000, (float) $order->paid_vnd);
        $this->assertSame('Kho mới Quận 7, TP.HCM', $order->shipping_address);
        $this->assertSame('Đã đặt cọc 50%, đang giao chành xe', $order->notes);
    }

    public function test_order_table_renders_semantic_status_and_payment_badges_and_supports_tabs_and_filters(): void
    {
        $this->actingAsAdmin();
        $pendingOrder = $this->createOrder(['status' => 'pending', 'payment_status' => 'pending']);
        $deliveredPaidOrder = $this->createOrder(['status' => 'delivered', 'payment_status' => 'paid']);

        Livewire::test(ListOrders::class)
            ->set('activeTab', 'pending')
            ->assertCanSeeTableRecords([$pendingOrder])
            ->assertCanNotSeeTableRecords([$deliveredPaidOrder])
            ->set('activeTab', 'delivered')
            ->assertCanSeeTableRecords([$deliveredPaidOrder])
            ->assertCanNotSeeTableRecords([$pendingOrder]);

        Livewire::test(ListOrders::class)
            ->filterTable('payment_status', 'paid')
            ->assertCanSeeTableRecords([$deliveredPaidOrder])
            ->assertCanNotSeeTableRecords([$pendingOrder]);
    }

    public function test_order_global_search_matches_number_customer_phone_and_email(): void
    {
        $this->actingAsAdmin();
        $order = $this->createOrder([
            'customer_name' => 'Tập đoàn Kho Bãi Đông Nam',
            'phone' => '0912345678',
            'email' => 'dongnam-order@example.test',
        ]);

        $this->assertNotEmpty(OrderResource::getGloballySearchableAttributes());

        $this->assertGreaterThanOrEqual(1, OrderResource::getGlobalSearchResults($order->number)->count());
        $this->assertGreaterThanOrEqual(1, OrderResource::getGlobalSearchResults('Tập đoàn Kho Bãi Đông Nam')->count());
        $this->assertGreaterThanOrEqual(1, OrderResource::getGlobalSearchResults('0912345678')->count());
        $this->assertGreaterThanOrEqual(1, OrderResource::getGlobalSearchResults('dongnam-order@example.test')->count());
    }

    public function test_order_delete_and_bulk_status_update_work(): void
    {
        $this->actingAsAdmin();
        $orderToDelete = $this->createOrder(['status' => 'cancelled']);
        $orderA = $this->createOrder(['status' => 'pending']);
        $orderB = $this->createOrder(['status' => 'pending']);

        Livewire::test(ListOrders::class)
            ->callTableAction('delete', $orderToDelete)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('orders', ['id' => $orderToDelete->id]);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('updateStatus', [$orderA, $orderB], ['status' => 'confirmed'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('confirmed', $orderA->fresh()->status);
        $this->assertSame('confirmed', $orderB->fresh()->status);
    }

    public function test_operations_dashboard_loads_and_displays_accurate_kpi_counts(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();

        $quote = $this->createQuoteRequest(['status' => 'new', 'customer_name' => 'Khách KPI Dashboard E2E']);
        $this->createOrder([
            'status' => 'delivered',
            'payment_status' => 'paid',
            'subtotal_vnd' => 3_500_000,
            'total_vnd' => 3_500_000,
            'paid_vnd' => 3_500_000,
        ]);
        $this->createOrder([
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal_vnd' => 0,
            'total_vnd' => 0,
            'paid_vnd' => 0,
        ]);
        $outOfStock = $this->createProduct($category, [
            'name' => 'Sản Phẩm KPI Hết Hàng E2E',
            'is_published' => true,
            'stock_quantity' => 0,
        ]);
        $this->createArticle(['published_at' => now()->subMinute()]);

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertSee('3.500.000')
            ->assertDontSee('operations-theme-link')
            ->assertSee($quote->customer_name)
            ->assertSee($outOfStock->name)
            ->assertSee(QuoteRequestResource::getUrl(), false)
            ->assertSee(OrderResource::getUrl(), false)
            ->assertSee(ProductResource::getUrl(), false)
            ->assertSee(ArticleResource::getUrl(), false);
    }

    public function test_operations_dashboard_displays_recent_quotes_recent_products_and_quick_actions(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $quote = $this->createQuoteRequest(['customer_name' => 'Khách Hàng Dashboard E2E']);
        $recentProduct = $this->createProduct($category, ['name' => 'Sản Phẩm Dashboard E2E']);

        $this->get(OperationsDashboard::getUrl())
            ->assertOk()
            ->assertDontSee('operations-theme-link')
            ->assertSee($quote->customer_name)
            ->assertSee($recentProduct->name)
            ->assertSee(ProductResource::getUrl('edit', ['record' => $recentProduct]), false)
            ->assertSee(QuoteRequestResource::getUrl(), false);
    }
}
