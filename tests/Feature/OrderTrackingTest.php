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
        'status' => 'shipped',
        'payment_status' => 'paid',
        'subtotal_vnd' => 150000,
        'total_vnd' => 150000,
        'ordered_at' => now(),
    ]);

    $this->get(route('orders.track'))->assertOk()->assertSee('Tra cứu đơn hàng');

    $wrongPhone = $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-001', 'phone' => '0912345670']);
    $missing = $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-002', 'phone' => '0912345678']);
    foreach ([$wrongPhone, $missing] as $response) {
        $response->assertOk()->assertSee('Không tìm thấy đơn hàng')->assertDontSee('Đang giao');
    }

    $this->post(route('orders.lookup'), ['number' => 'MGA-TRACK-001', 'phone' => '0912 345 678'])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('MGA-TRACK-001')
        ->assertSee('Đang giao')
        ->assertSee('Đã thanh toán')
        ->assertDontSee('Tên khách riêng tư')
        ->assertDontSee('private@example.test')
        ->assertDontSee('Ghi chú nội bộ');
});

it('locally resolves the saved legacy tracking link', function () {
    StorefrontMenu::create(['theme' => 'forklift', 'items' => [
        'header' => [['label' => 'Tra cứu đơn hàng', 'url' => 'https://phutungxenangvn.net/order-tracking']],
    ]]);

    $this->get(route('orders.track'))->assertOk()->assertSee('href="/tra-cuu-don-hang"', false)
        ->assertDontSee('https://phutungxenangvn.net/order-tracking');
});
