<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderActivity;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;

class ViewOrderHistory extends Page
{
    use InteractsWithRecord;
    use WithPagination;

    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'Lịch sử đơn hàng';

    protected string $view = 'filament.pages.order-history';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        return $record instanceof Order && Gate::allows('viewHistory', $record);
    }

    public function getSubheading(): string
    {
        return $this->getRecord()->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deliveryHistory')->label('Lịch sử thông tin giao hàng')->icon(Heroicon::OutlinedClock)
                ->authorize(fn (): bool => Gate::allows('viewDeliveryHistory', $this->getRecord()))
                ->url(fn (): string => OrderResource::getUrl('delivery-history', ['record' => $this->getRecord()])),
            Action::make('orders')->label('Về danh sách đơn hàng')->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')->outlined()->url(OrderResource::getUrl(parameters: ['search' => $this->getRecord()->number])),
        ];
    }

    protected function getViewData(): array
    {
        $order = $this->getRecord();

        return [
            'order' => $order,
            'payments' => $order->paymentEntries()->latest('id')->paginate(20, pageName: 'paymentPage'),
            'activities' => $order->activities()->where('event', '!=', OrderActivity::DELIVERY_UPDATED)->latest('id')->paginate(20),
        ];
    }

    public static function formatValue(string $field, mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($field) {
            'status' => Order::STATUSES[$value] ?? $value,
            'payment_status' => Order::PAYMENT_STATUSES[$value] ?? $value,
            'paid_vnd', 'total_vnd' => OrderResource::formatVnd($value),
            default => (string) $value,
        };
    }
}
