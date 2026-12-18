<?php

namespace App\Orders;

use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OrderPaymentEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReconcileOrderPayment
{
    public function record(Order $record, string $type, array $data, User $actor): Order
    {
        $data['reference'] = is_string($data['reference'] ?? null) ? trim($data['reference']) : null;
        $validated = Validator::make(['type' => $type] + $data, [
            'type' => ['required', Rule::in(['receipt', 'refund'])],
            'amount_vnd' => ['required', 'regex:'.OrderPayment::AMOUNT_PATTERN],
            'method' => ['required', Rule::in(array_keys(OrderPaymentEntry::METHODS))],
            'reference' => ['required', 'string', 'max:120'],
        ])->validate();
        $amount = OrderPayment::amount($validated['amount_vnd']);
        if ($amount === null || $amount === 0) {
            throw ValidationException::withMessages(['amount_vnd' => 'Nhập số tiền lớn hơn 0.']);
        }

        return DB::transaction(function () use ($record, $validated, $type, $amount, $actor): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($record->getKey());
            $entries = $order->paymentEntries();

            if ($order->paymentEntries()->where('type', $type)->where('method', $validated['method'])
                ->whereRaw('lower(reference) = lower(?)', [$validated['reference']])->exists()) {
                throw ValidationException::withMessages(['reference' => 'Mã tham chiếu đã được ghi cho phương thức và loại giao dịch này trên đơn.']);
            }

            $hasEntries = $entries->exists();
            $balance = $hasEntries
                ? OrderPayment::amount($order->paymentEntries()->selectRaw("SUM(CASE WHEN type = 'refund' THEN -amount_vnd ELSE amount_vnd END) AS net")->first()->net)
                : OrderPayment::amount($order->paid_vnd);
            if ($balance === null) {
                throw ValidationException::withMessages(['amount_vnd' => 'Số dư hiện tại của đơn cần được kiểm tra.']);
            }

            $net = $type === 'refund' ? $balance - $amount : $balance + $amount;
            if ($net < 0) {
                throw ValidationException::withMessages(['amount_vnd' => 'Số tiền hoàn không được vượt số tiền đã thu ròng.']);
            }

            if ($type === 'receipt' && ! self::acceptsReceipts($order)) {
                throw ValidationException::withMessages(['amount_vnd' => 'Đơn đã hủy hoặc hoàn tiền không thể ghi thêm khoản thu.']);
            }

            $total = OrderPayment::amount($order->total_vnd);
            if ($total === null || $net > $total) {
                throw ValidationException::withMessages(['amount_vnd' => 'Số tiền đã thu ròng không được vượt tổng tiền đơn.']);
            }

            if (! $hasEntries && $balance > 0) {
                $entries->create(['type' => 'opening', 'amount_vnd' => OrderPayment::decimal($balance)]);
            }

            $entries->create([
                'type' => $type,
                'amount_vnd' => OrderPayment::decimal($amount),
                'method' => $validated['method'],
                'reference' => $validated['reference'],
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
            ]);

            $before = $order->getRawOriginal();
            $paid = OrderPayment::decimal($net);
            $order->update([
                'paid_vnd' => $paid,
                'payment_status' => $net === 0 ? 'refunded' : OrderPayment::statusForAmounts($paid, $order->total_vnd),
            ]);
            $order->refresh();
            OrderActivity::record($order, $type === 'refund' ? 'refund_recorded' : 'payment_recorded', $before);

            return $order;
        }, 3);
    }

    public static function acceptsReceipts(Order $order): bool
    {
        return ! in_array($order->status, ['cancelled', 'refunded'], true)
            && $order->payment_status !== 'cancelled';
    }
}
