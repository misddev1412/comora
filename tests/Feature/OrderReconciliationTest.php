<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Order;
use App\Models\OrderPaymentEntry;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class OrderReconciliationTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_accountant_reconciles_multiple_receipts_and_refunds_to_the_exact_order_balance(): void
    {
        $accountant = User::factory()->create(['staff_role' => 'accounting']);
        $this->actingAs($accountant);
        $order = $this->order();
        $receipt = TestAction::make('recordPayment')->table($order);
        $refund = TestAction::make('recordRefund')->table($order);
        $list = Livewire::test(ListOrders::class);

        $list->callAction($receipt, $this->payment('400.25', 'RCPT-01'))->assertHasNoActionErrors();
        $this->assertBalance($order, '400.25', 'partially_paid');
        $list->callAction($receipt, $this->payment('600.25', 'RCPT-02', 'cash'))->assertHasNoActionErrors();
        $this->assertBalance($order, '1000.50', 'paid');
        $list->callAction($refund, $this->payment('125.10', 'REFUND-01'))->assertHasNoActionErrors();
        $this->assertBalance($order, '875.40', 'partially_paid');
        $list->callAction($refund, $this->payment('875.40', 'REFUND-02'))->assertHasNoActionErrors();
        $this->assertBalance($order, '0.00', 'refunded');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame($accountant->id, $order->paymentEntries()->where('reference', 'REFUND-02')->sole()->actor_id);
        $this->assertSame(4, $order->paymentEntries()->count());
        $this->get(OrderResource::getUrl('history', ['record' => $order]))->assertOk()
            ->assertSee('Chuyển khoản')->assertSee('Tiền mặt')->assertSee('RCPT-01')->assertSee('REFUND-02')->assertSee($accountant->name);
    }

    public function test_existing_paid_amount_is_recorded_once_and_refunds_work_on_cancelled_orders(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'accounting']));
        $order = $this->order(['paid_vnd' => '250.50', 'payment_status' => 'partially_paid', 'status' => 'cancelled']);
        $list = Livewire::test(ListOrders::class);
        $list->assertActionHidden(TestAction::make('recordPayment')->table($order));
        $refund = TestAction::make('recordRefund')->table($order);
        $list->callAction($refund, $this->payment('100.25', 'LEGACY-REFUND-01'))->assertHasNoActionErrors();
        $list->callAction($refund, $this->payment('150.25', 'LEGACY-REFUND-02'))->assertHasNoActionErrors();

        $this->assertBalance($order, '0.00', 'refunded');
        $this->assertSame('cancelled', $order->fresh()->status);
        $opening = $order->paymentEntries()->where('type', 'opening')->sole();
        $this->assertSame('250.50', $opening->amount_vnd);
        $this->assertNull($opening->reference);
    }

    public function test_invalid_duplicate_and_unauthorized_entries_leave_the_balance_unchanged(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'accounting']));
        $order = $this->order();
        $receipt = TestAction::make('recordPayment')->table($order);
        $refund = TestAction::make('recordRefund')->table($order);
        Livewire::test(ListOrders::class)->callAction($receipt, ['amount_vnd' => '1'])->assertHasActionErrors(['method', 'reference']);
        Livewire::test(ListOrders::class)->callAction($receipt, $this->payment('0', 'ZERO'))->assertHasActionErrors(['amount_vnd']);
        Livewire::test(ListOrders::class)->callAction($receipt, $this->payment('400.25', 'BANK-001'))->assertHasNoActionErrors();
        Livewire::test(ListOrders::class)->callAction($receipt, $this->payment('400.25', ' bank-001 '))->assertHasActionErrors(['reference']);
        Livewire::test(ListOrders::class)->callAction($receipt, $this->payment('600.26', 'BANK-002'))->assertHasActionErrors(['amount_vnd']);
        Livewire::test(ListOrders::class)->callAction($refund, $this->payment('400.26', 'REFUND-OVER'))->assertHasActionErrors(['amount_vnd']);
        $this->assertBalance($order, '400.25', 'partially_paid');
        $this->assertSame(1, $order->paymentEntries()->count());

        foreach (['sales', 'warehouse'] as $role) {
            $this->actingAs(User::factory()->create(['staff_role' => $role]));
            Livewire::test(ListOrders::class)->assertActionHidden($receipt)->assertActionHidden($refund)
                ->mountAction($refund)->assertActionNotMounted();
            $this->get(OrderResource::getUrl('history', ['record' => $order]))->assertForbidden();
        }
    }

    public function test_reconciled_order_cannot_be_deleted_or_edited_out_of_balance(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $order = $this->order();
        $list = Livewire::test(ListOrders::class);
        $list->callAction(TestAction::make('recordPayment')->table($order), $this->payment('400.25', 'RCPT-01'))->assertHasNoActionErrors();
        $list->callTableAction('edit', $order, ['total_vnd' => '400.24'])->assertHasTableActionErrors(['total_vnd']);
        Livewire::test(ListOrders::class)->callTableAction('edit', $order, ['paid_vnd' => 1, 'payment_status' => 'failed', 'total_vnd' => '400.25'])
            ->assertHasNoTableActionErrors();
        Livewire::test(ListOrders::class)->callTableAction('delete', $order);
        $this->assertModelExists($order);
        $this->assertBalance($order, '400.25', 'paid');
        $this->assertSame('400.25', $order->fresh()->total_vnd);
        $this->assertSame(1, $order->paymentEntries()->count());
    }

    private function order(array $data = []): Order
    {
        return Order::create($data + [
            'number' => 'RECON-'.Str::ulid(), 'customer_name' => 'Khách đối soát',
            'subtotal_vnd' => '1000.50', 'total_vnd' => '1000.50', 'ordered_at' => now(),
        ])->refresh();
    }

    private function payment(string $amount, string $reference, string $method = 'bank_transfer'): array
    {
        return ['amount_vnd' => $amount, 'method' => $method, 'reference' => $reference];
    }

    private function assertBalance(Order $order, string $net, string $status): void
    {
        $this->assertSame($net, $order->fresh()->paid_vnd);
        $this->assertSame($status, $order->fresh()->payment_status);
        $this->assertDatabaseHas(OrderPaymentEntry::class, ['order_id' => $order->id]);
        $this->assertSame($net, $order->paymentEntries()
            ->selectRaw("SUM(CASE WHEN type = 'refund' THEN -amount_vnd ELSE amount_vnd END) AS net")->first()->net);
    }
}
