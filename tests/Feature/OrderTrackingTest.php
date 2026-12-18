<?php

use App\Models\Order;
use App\Models\StorefrontMenu;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

it('shows an order status only after verification and keeps the result private', function () {
    Order::create([
        'number' => 'MGA-TRACK-001',
        'customer_name' => 'Tên khách riêng tư',
        'phone' => '+84 912 345 678',
        'email' => 'private@example.test',
        'notes' => 'Ghi chú nội bộ',
        'shipping_address' => 'Địa chỉ giao hàng riêng tư',
        'shipping_carrier' => 'Nhà vận chuyển kiểm thử',
        'tracking_number' => 'QA-SHIP-12345',
        'status' => 'shipped',
        'payment_status' => 'paid',
        'subtotal_vnd' => 150000,
        'total_vnd' => 150000,
        'ordered_at' => now(),
    ]);

    $this->get(route('orders.track'))->assertOk()->assertSee('Tra cứu đơn hàng')
        ->assertDontSee('Nhà vận chuyển kiểm thử')->assertDontSee('QA-SHIP-12345');

    $wrongPhone = $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-001', 'phone' => '0912345670']);
    $missing = $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-002', 'phone' => '0912345678']);
    foreach ([$wrongPhone, $missing] as $response) {
        $response->assertOk()->assertSee('Không tìm thấy đơn hàng')->assertDontSee('Đang giao')
            ->assertDontSee('Nhà vận chuyển kiểm thử')->assertDontSee('QA-SHIP-12345');
    }

    $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-001', 'phone' => '0912 345 678'])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('MGA-TRACK-001')
        ->assertSee('Đang giao')
        ->assertSee('Đã thanh toán')
        ->assertSee('Nhà vận chuyển kiểm thử')
        ->assertSee('QA-SHIP-12345')
        ->assertDontSee('Tên khách riêng tư')
        ->assertDontSee('private@example.test')
        ->assertDontSee('Ghi chú nội bộ')
        ->assertDontSee('Địa chỉ giao hàng riêng tư');
});

it('omits missing shipping information on an existing order', function () {
    Order::create([
        'number' => 'MGA-TRACK-OLD', 'customer_name' => 'Khách cũ', 'phone' => '0912345678',
        'subtotal_vnd' => 0, 'total_vnd' => 0, 'ordered_at' => now(),
    ]);

    $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-OLD', 'phone' => '0912345678'])->assertOk()
        ->assertSee('Trạng thái đơn hàng')->assertDontSee('Đơn vị vận chuyển')->assertDontSee('Mã vận đơn');
});

it('locally resolves the saved legacy tracking link', function () {
    StorefrontMenu::create(['theme' => 'forklift', 'items' => [
        'header' => [['label' => 'Tra cứu đơn hàng', 'url' => 'https://phutungxenangvn.net/order-tracking']],
    ]]);

    $this->get(route('orders.track'))->assertOk()->assertSee('href="/tra-cuu-don-hang"', false)
        ->assertDontSee('https://phutungxenangvn.net/order-tracking');
});
