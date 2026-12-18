@php
    use App\Filament\Resources\OrderResource\Pages\ViewOrderHistory;
    use App\Filament\Resources\OrderResource;
    use App\Models\OrderActivity;
    use App\Models\OrderPaymentEntry;
@endphp

<x-filament-panels::page>
    <div class="operations-section operations-table-wrap">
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
                        <td>{{ $payment->actor_name ?? 'Hệ thống' }}</td>
                        <td>{{ OrderPaymentEntry::TYPES[$payment->type] }}</td>
                        <td>{{ $payment->type === 'refund' ? '−' : '' }}{{ OrderResource::formatVnd($payment->amount_vnd) }}</td>
                        <td>{{ OrderPaymentEntry::METHODS[$payment->method] ?? '—' }}</td>
                        <td>{{ $payment->reference ?? '—' }}</td>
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

    <div class="operations-section operations-table-wrap">
        <h2 class="font-semibold">Thay đổi đơn hàng</h2>
        <table class="operations-table">
            <thead>
                <tr>
                    <th scope="col">Thời gian</th>
                    <th scope="col">Người thực hiện</th>
                    <th scope="col">Thao tác</th>
                    <th scope="col">Thay đổi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($activities as $activity)
                    <tr wire:key="order-activity-{{ $activity->id }}">
                        <td><time datetime="{{ $activity->created_at->toAtomString() }}">{{ $activity->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</time></td>
                        <td>{{ $activity->actor_name ?? 'Hệ thống' }}</td>
                        <td>{{ OrderActivity::EVENTS[$activity->event] }}</td>
                        <td>
                            <ul>
                                @foreach ($activity->changes as $field => $change)
                                    <li>
                                        <strong>{{ OrderActivity::FIELDS[$field] }}</strong>
                                        <span>{{ ViewOrderHistory::formatValue($field, $change['before']) }} → {{ ViewOrderHistory::formatValue($field, $change['after']) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="operations-empty">Chưa có lịch sử cho đơn hàng này.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($activities->hasPages())
        <x-filament::pagination :paginator="$activities" />
    @endif
</x-filament-panels::page>
