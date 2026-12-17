@php
    use App\Filament\Resources\OrderResource\Pages\ViewOrderHistory;
    use App\Models\OrderActivity;
@endphp

<x-filament-panels::page>
    <div class="operations-section operations-table-wrap">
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
