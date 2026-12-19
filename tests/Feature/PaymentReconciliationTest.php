<?php

namespace Tests\Feature;

use App\Filament\Pages\PaymentReconciliation;
use App\Models\Order;
use App\Models\OrderPaymentEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class PaymentReconciliationTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_accounting_filters_a_vietnamese_day_and_totals_all_matching_pages(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'accounting']));
        $first = $this->order();
        $second = $this->order();
        $start = '2026-12-17 17:00:00';
        $end = '2026-12-18 16:59:59';

        $old = $this->entry($first, 'receipt', '999', '2026-12-17 16:59:59', 'PERIOD-OLD');
        $next = $this->entry($first, 'refund', '999', '2026-12-18 17:00:00', 'PERIOD-NEXT');
        $opening = $this->entry($first, 'opening', '5000', $start, null, null);
        $cashReceipt = $this->entry($first, 'receipt', '50.20', $start, 'PERIOD-CASH', 'cash');
        $refund = $this->entry($second, 'refund', '125.10', $end, 'PERIOD-REFUND');
        foreach (range(1, 11) as $index) {
            $this->entry($first, 'receipt', '100.05', $start, 'PERIOD-BANK-'.$index);
        }

        $report = Livewire::test(PaymentReconciliation::class)
            ->filterTable('period', ['from' => '2026-12-18', 'until' => '2026-12-18'])
            ->assertCanNotSeeTableRecords([$old, $next, $opening])
            ->assertViewHas('totals', ['Tổng thu' => '1.150,75 ₫', 'Tổng hoàn' => '125,10 ₫', 'Thu ròng' => '1.025,65 ₫']);

        $report->filterTable('method', 'bank_transfer')
            ->assertCanSeeTableRecords([$refund])
            ->assertCanNotSeeTableRecords([$cashReceipt])
            ->assertViewHas('totals', ['Tổng thu' => '1.100,55 ₫', 'Tổng hoàn' => '125,10 ₫', 'Thu ròng' => '975,45 ₫'])
            ->call('gotoPage', 2)
            ->assertCountTableRecords(12)
            ->assertCanNotSeeTableRecords([$refund])
            ->assertViewHas('totals', ['Tổng thu' => '1.100,55 ₫', 'Tổng hoàn' => '125,10 ₫', 'Thu ròng' => '975,45 ₫'])
            ->searchTable('period-refund')
            ->assertCanSeeTableRecords([$refund])
            ->assertViewHas('totals', ['Tổng thu' => '0 ₫', 'Tổng hoàn' => '125,10 ₫', 'Thu ròng' => '-125,10 ₫'])
            ->filterTable('type', 'receipt')
            ->assertCanNotSeeTableRecords([$refund])
            ->assertViewHas('totals', ['Tổng thu' => '0 ₫', 'Tổng hoàn' => '0 ₫', 'Thu ròng' => '0 ₫']);

        $this->get(PaymentReconciliation::getUrl())->assertOk()->assertSee('Đối soát thanh toán theo kỳ')
            ->assertSee('admin-fit-table reconciliation-table', escape: false)
            ->assertSee('admin-truncated-cell', escape: false);
    }

    public function test_only_accounting_and_administrators_can_view_the_report(): void
    {
        $url = PaymentReconciliation::getUrl();
        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));

        foreach (['sales', 'warehouse'] as $role) {
            $this->actingAs(User::factory()->create(['staff_role' => $role]))->get($url)->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url)->assertOk();
    }

    private function order(): Order
    {
        return Order::create([
            'number' => 'PERIOD-'.Str::ulid(), 'customer_name' => 'Khách đối soát', 'subtotal_vnd' => 10000,
            'total_vnd' => 10000, 'ordered_at' => now(),
        ]);
    }

    private function entry(Order $order, string $type, string $amount, string $date, ?string $reference, ?string $method = 'bank_transfer'): OrderPaymentEntry
    {
        $entry = $order->paymentEntries()->make([
            'type' => $type, 'amount_vnd' => $amount, 'method' => $method, 'reference' => $reference,
        ]);
        $entry->created_at = $date;
        $entry->save();

        return $entry;
    }
}
