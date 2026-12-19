@php
    use App\Filament\Resources\OrderResource;
    use App\Models\OrderPaymentEntry;
@endphp

<x-filament-panels::page>
    <div class="operations-section admin-history-table-wrap">
        <h2 class="font-semibold">Đối soát thanh toán</h2>
        <p>Tổng tiền đơn {{ OrderResource::formatVnd($order->total_vnd) }} · Đã thu ròng {{ OrderResource::formatVnd($order->paid_vnd) }}</p>
        <table class="operations-table">
            <thead>
                <tr>
                    <th scope="col">Thời gian ghi nhận</th>
                    <th scope="col">Người thao tác</th>
                    <th scope="col">Giao dịch</th>
                    <th scope="col">Số tiền</th>
                    <th scope="col">Phương thức</th>
                    <th scope="col">Mã tham chiếu</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr wire:key="order-payment-{{ $payment->id }}">
                        <td><time datetime="{{ $payment->created_at->toAtomString() }}">{{ $payment->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</time></td>
                        <td><x-admin.truncated-value :value="$payment->actor_name ?? 'Hệ thống'" /></td>
                        <td>{{ OrderPaymentEntry::TYPES[$payment->type] }}</td>
                        <td>{{ $payment->type === 'refund' ? '−' : '' }}{{ OrderResource::formatVnd($payment->amount_vnd) }}</td>
                        <td>{{ OrderPaymentEntry::METHODS[$payment->method] ?? '—' }}</td>
                        <td><x-admin.truncated-value :value="$payment->reference ?? '—'" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="operations-empty">Chưa có giao dịch đối soát.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($payments->hasPages())
            <x-filament::pagination :paginator="$payments" />
        @endif
    </div>

    @include('filament.partials.order-activity-table', ['heading' => 'Thay đổi đơn hàng', 'emptyMessage' => 'Chưa có lịch sử cho đơn hàng này.'])
</x-filament-panels::page>
