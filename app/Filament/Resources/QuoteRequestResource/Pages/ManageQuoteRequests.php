<?php

namespace App\Filament\Resources\QuoteRequestResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\QuoteRequestResource;
use App\Models\QuoteRequest;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageQuoteRequests extends ManageRecords
{
    use LinksTablePageSize;

    protected static string $resource = QuoteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->authorize('quotes.export')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function getTabs(): array
    {
        $counts = QuoteRequest::query()->toBase()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total);

        return [
            'all' => Tab::make('Tất cả')
                ->badge($counts->sum()),
            'new' => Tab::make('Mới')
                ->badge($counts['new'] ?? 0)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'new')),
            'contacted' => Tab::make('Đã liên hệ')
                ->badge($counts['contacted'] ?? 0)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'contacted')),
            'closed' => Tab::make('Đã đóng')
                ->badge($counts['closed'] ?? 0)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'closed')),
        ];
    }

    protected function exportCsv(): StreamedResponse
    {
        $records = QuoteRequest::query()->latest('created_at')->get();

        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Mã tham chiếu', 'Khách hàng', 'Điện thoại', 'Email', 'Nhu cầu', 'Trạng thái', 'Ghi chú nội bộ', 'Tiếp nhận']);

            foreach ($records as $quote) {
                fputcsv($handle, [
                    $quote->reference,
                    $quote->customer_name,
                    $quote->phone,
                    $quote->email,
                    QuoteRequest::TOPICS[$quote->topic] ?? $quote->topic,
                    QuoteRequest::STATUSES[$quote->status] ?? $quote->status,
                    $quote->internal_notes,
                    $quote->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
                ]);
            }

            fclose($handle);
        }, 'yeu-cau-bao-gia-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
