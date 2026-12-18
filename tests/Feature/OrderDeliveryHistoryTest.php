<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\User;
use App\Orders\OrderInventory;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\AdminTestCase;

class OrderDeliveryHistoryTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_sales_edits_the_phone_and_address_and_history_records_exact_values_and_time(): void
    {
        $this->freezeTime();
        $sales = User::factory()->create(['staff_role' => 'sales', 'name' => 'Nhân viên sửa giao hàng']);
        $this->actingAs($sales);
        $order = $this->order();
        $changes = ['phone' => '+84 912 345 678', 'shipping_address' => "25 Đường Mới\nTầng 2"];

        Livewire::test(ListOrders::class)
            ->assertActionVisible(TestAction::make('deliveryHistory')->table($order))
            ->callTableAction('edit', $order, $changes)->assertHasNoTableActionErrors();

        $this->assertSame($changes, $order->fresh()->only(['phone', 'shipping_address']));
        $activity = $order->activities()->sole();
        $this->assertSame(OrderActivity::DELIVERY_UPDATED, $activity->event);
        $this->assertSame($sales->id, $activity->actor_id);
        $this->assertSame($sales->name, $activity->actor_name);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $activity->created_at->format('Y-m-d H:i:s'));
        $this->assertSame(['after' => '+84 912 345 678', 'before' => '0900000123'], $activity->changes['phone']);
        $this->assertSame(['after' => "25 Đường Mới\nTầng 2", 'before' => '10 Đường Cũ'], $activity->changes['shipping_address']);

        $url = OrderResource::getUrl('delivery-history', ['record' => $order]);
        $this->get($url)->assertOk()->assertSee($sales->name)
            ->assertSee('0900000123 → +84 912 345 678')->assertSee('10 Đường Cũ → 25 Đường Mới')->assertSee('Tầng 2')
            ->assertSee($activity->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s'));

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, $changes + ['notes' => 'Chỉ sửa ghi chú'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(1, $order->activities()->count());

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['shipping_address' => null])->assertHasNoTableActionErrors();
        $this->assertNull($order->fresh()->shipping_address);
        $this->assertSame(['shipping_address' => ['after' => null, 'before' => "25 Đường Mới\nTầng 2"]], $order->activities()->latest('id')->first()->changes);
    }

    public function test_delivery_history_permissions_keep_contact_values_out_of_accounting_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $order = $this->order();
        $other = $this->order(['phone' => '0939999999']);
        Livewire::test(ListOrders::class)->callTableAction('edit', $other, ['phone' => '0949999999'])->assertHasNoTableActionErrors();
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, [
            'status' => 'confirmed', 'phone' => '0912345678', 'shipping_address' => '456 Địa chỉ riêng',
        ])->assertHasNoTableActionErrors();

        $this->assertSame(['updated', OrderActivity::DELIVERY_UPDATED], $order->activities()->orderBy('id')->pluck('event')->all());
        $this->assertSame(['status'], array_keys($order->activities()->where('event', 'updated')->sole()->changes));
        $deliveryUrl = OrderResource::getUrl('delivery-history', ['record' => $order]);
        $historyUrl = OrderResource::getUrl('history', ['record' => $order]);

        $this->get($deliveryUrl)->assertOk()->assertSee('456 Địa chỉ riêng')->assertDontSee('0949999999');
        $this->get($historyUrl)->assertOk()->assertSee('Lịch sử thông tin giao hàng');

        $this->actingAs(User::factory()->create(['staff_role' => 'warehouse']));
        $this->get($deliveryUrl)->assertOk()->assertSee('456 Địa chỉ riêng')->assertDontSee('>Đối soát thanh toán</h2>', escape: false);
        Livewire::test(ListOrders::class)->assertActionVisible(TestAction::make('deliveryHistory')->table($order))
            ->assertActionHidden(TestAction::make('edit')->table($order));

        $this->actingAs(User::factory()->create(['staff_role' => 'accounting']));
        $this->get($deliveryUrl)->assertForbidden();
        $this->get($historyUrl)->assertOk()->assertSee('Đã xác nhận')
            ->assertDontSee('456 Địa chỉ riêng')->assertDontSee('0912345678');
        Livewire::test(ListOrders::class)->assertActionHidden(TestAction::make('deliveryHistory')->table($order));
    }

    public function test_invalid_phone_and_a_failed_history_write_leave_delivery_information_unchanged(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'sales']));
        $order = $this->order();

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['phone' => '091', 'shipping_address' => 'Địa chỉ bị từ chối'])
            ->assertHasTableActionErrors(['phone']);
        $this->assertSame('10 Đường Cũ', $order->fresh()->shipping_address);
        $this->assertFalse($order->activities()->exists());

        OrderActivity::creating(fn () => throw new RuntimeException('History write failed'));
        try {
            app(OrderInventory::class)->update($order, ['phone' => '0912345678', 'shipping_address' => 'Địa chỉ không được lưu']);
            $this->fail('Expected the history write to fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('History write failed', $exception->getMessage());
        }

        $this->assertSame('0900000123', $order->fresh()->phone);
        $this->assertSame('10 Đường Cũ', $order->fresh()->shipping_address);
        $this->assertFalse($order->activities()->exists());
    }

    private function order(array $attributes = []): Order
    {
        return Order::create($attributes + [
            'number' => 'DELIVERY-'.Str::ulid(), 'customer_name' => 'Khách kiểm thử giao hàng', 'phone' => '0900000123',
            'shipping_address' => '10 Đường Cũ', 'subtotal_vnd' => 1000, 'total_vnd' => 1000, 'ordered_at' => now(),
        ])->refresh();
    }
}
