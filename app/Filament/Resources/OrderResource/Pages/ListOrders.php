<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Orders\CreateManualOrder;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListOrders extends ManageRecords
{
    use LinksTablePageSize;

    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'Đơn hàng';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tạo đơn hàng')
                ->using(fn (array $data, CreateManualOrder $orders): Order => OrderResource::withFormErrors(
                    $this,
                    fn (): Order => $orders->create(Gate::allows('orders.refund') ? $data : array_replace(
                        Arr::except($data, ['shipping_carrier', 'tracking_number']),
                        ['status' => 'pending', 'payment_status' => 'pending', 'paid_vnd' => 0],
                    )),
                )),
            Action::make('exportCsv')
                ->authorize('orders.export')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function getTabs(): array
    {
        $counts = $this->statusCounts();

        return [
            'all' => Tab::make('Tất cả')
                ->badge(array_sum($counts)),
            'pending' => Tab::make('Chờ xác nhận')
                ->badge($counts['pending'] ?? 0)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'pending')),
            'confirmed' => Tab::make('Đã xác nhận')
                ->badge($counts['confirmed'] ?? 0)
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'confirmed')),
            'processing' => Tab::make('Đang xử lý')
                ->badge($counts['processing'] ?? 0)
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'processing')),
            'shipped' => Tab::make('Đang giao')
                ->badge($counts['shipped'] ?? 0)
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'shipped')),
            'delivered' => Tab::make('Đã giao')
                ->badge($counts['delivered'] ?? 0)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'delivered')),
            'cancelled' => Tab::make('Đã hủy')
                ->badge($counts['cancelled'] ?? 0)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'cancelled')),
        ];
    }

    /** @return array<string, int> One grouped query for every tab badge instead of one count per tab. */
    private function statusCounts(): array
    {
        return Order::query()->toBase()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    protected function exportCsv(): StreamedResponse
    {
        $records = Order::query()->latest('ordered_at')->get();

        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Mã đơn', 'Khách hàng', 'Điện thoại', 'Email', 'Trạng thái', 'Thanh toán', 'Tổng cộng (VND)', 'Đã thanh toán (VND)', 'Ngày đặt']);

            foreach ($records as $order) {
                fputcsv($handle, [
                    $order->number,
                    $order->customer_name,
                    $order->phone,
                    $order->email,
                    Order::STATUSES[$order->status] ?? $order->status,
                    Order::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status,
                    $order->total_vnd,
                    $order->paid_vnd,
                    $order->ordered_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
                ]);
            }

            fclose($handle);
        }, 'don-hang-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
