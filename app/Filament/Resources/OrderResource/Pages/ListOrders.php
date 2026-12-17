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
use Illuminate\Validation\ValidationException;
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
                ->using(function (array $data, CreateManualOrder $orders): Order {
                    try {
                        return $orders->create($data);
                    } catch (ValidationException $exception) {
                        $path = $this->getMountedActionSchema()->getStatePath();
                        $errors = [];
                        foreach ($exception->errors() as $field => $messages) {
                            $errors[$path.'.'.$field] = $messages;
                        }

                        throw ValidationException::withMessages($errors);
                    }
                }),
            Action::make('exportCsv')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tất cả')
                ->badge(Order::count()),
            'pending' => Tab::make('Chờ xác nhận')
                ->badge(Order::where('status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'pending')),
            'confirmed' => Tab::make('Đã xác nhận')
                ->badge(Order::where('status', 'confirmed')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'confirmed')),
            'processing' => Tab::make('Đang xử lý')
                ->badge(Order::where('status', 'processing')->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'processing')),
            'shipped' => Tab::make('Đang giao')
                ->badge(Order::where('status', 'shipped')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'shipped')),
            'delivered' => Tab::make('Đã giao')
                ->badge(Order::where('status', 'delivered')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'delivered')),
            'cancelled' => Tab::make('Đã hủy')
                ->badge(Order::where('status', 'cancelled')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'cancelled')),
        ];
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
