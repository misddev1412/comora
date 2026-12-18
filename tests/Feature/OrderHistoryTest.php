<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrderHistory;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Orders\CreateOrderFromQuote;
use App\Orders\ReconcileOrderPayment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class OrderHistoryTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_history_shows_who_changed_status_and_payment_exactly_once(): void
    {
        $sales = User::factory()->create(['is_admin' => true, 'name' => 'Nhân viên bán hàng']);
        $accountant = User::factory()->create(['is_admin' => true, 'name' => 'Kế toán thu tiền']);
        $this->actingAs($sales);
        Livewire::test(ListOrders::class)->callAction('create', [
            'number' => 'DH-HISTORY-1', 'customer_name' => 'Khách kiểm thử', 'total_vnd' => '1000.50',
        ])->assertHasNoActionErrors();
        $order = Order::where('number', 'DH-HISTORY-1')->sole();
        $this->assertSame('created', $order->activities()->sole()->event);

        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$order], ['status' => 'confirmed'])
            ->assertHasNoTableBulkActionErrors();
        $this->actingAs($accountant);
        $payment = TestAction::make('recordPayment')->table($order);
        $first = ['amount_vnd' => '400.25', 'method' => 'bank_transfer', 'reference' => 'PAY-FIRST'];
        Livewire::test(ListOrders::class)->callAction($payment, $first)->assertHasNoActionErrors();
        Livewire::test(ListOrders::class)->callAction($payment, $first)->assertHasActionErrors(['reference']);
        Livewire::test(ListOrders::class)->callAction($payment, [
            'amount_vnd' => '600.25', 'method' => 'bank_transfer', 'reference' => 'PAY-SECOND',
        ])->assertHasNoActionErrors();

        $history = $order->activities()->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'payment_recorded', 'payment_recorded'], $history->pluck('event')->all());
        $this->assertSame($sales->id, $history[1]->actor_id);
        $this->assertSame(['after' => 'confirmed', 'before' => 'pending'], $history[1]->changes['status']);
        $this->assertSame($accountant->id, $history[3]->actor_id);
        $this->assertSame(['after' => '1000.50', 'before' => '400.25'], $history[3]->changes['paid_vnd']);

        $url = OrderResource::getUrl('history', ['record' => $order]);
        $this->get($url)->assertOk()->assertSee('Nhân viên bán hàng')->assertSee('Kế toán thu tiền')
            ->assertSee('400,25 ₫ → 1.000,50 ₫')->assertSee('Chờ xác nhận → Đã xác nhận');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs($sales);
        $accountant->delete();
        $this->assertNull($history[3]->fresh()->actor_id);
        $this->get($url)->assertOk()->assertSee('Kế toán thu tiền');
    }

    public function test_quote_conversion_and_failed_confirmation_do_not_leave_duplicate_or_partial_history(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Kho kiểm thử', 'slug' => 'history-stock']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Bộ lọc', 'slug' => 'history-filter', 'stock_quantity' => 1,
        ]);
        $quote = QuoteRequest::create(['reference' => Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0900000001', 'topic' => 'parts']);
        $item = $quote->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2]);
        $orders = app(CreateOrderFromQuote::class);
        $order = $orders->create($quote, [$item->id => 1000]);
        $this->assertSame($order->id, $orders->create($quote, [])->id);

        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['status' => 'confirmed'])
            ->assertHasTableActionErrors(['status']);
        $this->assertSame('created_from_quote', $order->activities()->sole()->event);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(1, $product->fresh()->stock_quantity);

        Livewire::test(ListOrders::class)->callTableAction('delete', $order);
        $this->assertModelMissing($order);
        $this->assertSame(['created_from_quote', 'deleted'], OrderActivity::where('order_number', $order->number)
            ->whereNull('order_id')->orderBy('id')->pluck('event')->all());
    }

    public function test_history_paginates_only_the_current_orders_changes(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Người cập nhật']);
        $this->actingAs($admin);
        $data = ['customer_name' => 'Khách kiểm thử', 'subtotal_vnd' => 1000, 'total_vnd' => 1000, 'ordered_at' => now()];
        $order = Order::create($data + ['number' => 'DH-HISTORY-PAGES']);
        $other = Order::create($data + ['number' => 'DH-HISTORY-OTHER']);
        $payments = app(ReconcileOrderPayment::class);
        foreach (range(1, 21) as $payment) {
            $payments->record($order, 'receipt', ['amount_vnd' => '1', 'method' => 'cash', 'reference' => 'REF-'.$payment], $admin);
        }
        $payments->record($other, 'receipt', ['amount_vnd' => '999', 'method' => 'cash', 'reference' => 'OTHER'], $admin);

        Livewire::test(ViewOrderHistory::class, ['record' => $order->id])
            ->assertSee('20 ₫ → 21 ₫')->assertDontSee('0 ₫ → 1 ₫')->assertDontSee('0 ₫ → 999 ₫')
            ->call('nextPage')->assertSee('0 ₫ → 1 ₫')->assertDontSee('20 ₫ → 21 ₫');
    }
}
