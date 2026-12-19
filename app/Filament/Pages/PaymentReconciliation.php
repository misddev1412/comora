<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\Order;
use App\Models\OrderPaymentEntry;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class PaymentReconciliation extends Page implements HasTable
{
    use InteractsWithTable;

    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    private const TYPES = ['receipt', 'refund'];

    protected static ?string $title = 'Đối soát thanh toán theo kỳ';

    protected static string|UnitEnum|null $navigationGroup = 'Vận hành';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.payment-reconciliation';

    public static function canAccess(): bool
    {
        return Gate::allows('viewHistory', Order::class);
    }

    public function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table reconciliation-table'])
            ->query(OrderPaymentEntry::query()->whereIn('type', self::TYPES))
            ->columns([
                TextColumn::make('created_at')->label('Thời gian ghi nhận')->extraCellAttributes(['data-label' => 'Thời gian ghi nhận'])->dateTime('d/m/Y H:i:s', self::TIMEZONE)->sortable(),
                TruncatedTextColumn::make('order.number')->label('Mã đơn')->extraCellAttributes(['data-label' => 'Mã đơn'])
                    ->url(fn (OrderPaymentEntry $record): string => OrderResource::getUrl('history', ['record' => $record->order_id])),
                TextColumn::make('type')->label('Giao dịch')->extraCellAttributes(['data-label' => 'Giao dịch'])->badge()
                    ->formatStateUsing(fn (string $state): string => OrderPaymentEntry::TYPES[$state])
                    ->color(fn (string $state): string => $state === 'receipt' ? 'success' : 'warning'),
                TextColumn::make('amount_vnd')->label('Số tiền')->extraCellAttributes(['data-label' => 'Số tiền'])->formatStateUsing(static::formatAmount(...)),
                TextColumn::make('method')->label('Phương thức')->extraCellAttributes(['data-label' => 'Phương thức'])
                    ->formatStateUsing(fn (string $state): string => OrderPaymentEntry::METHODS[$state]),
                TruncatedTextColumn::make('reference')->label('Mã tham chiếu')->extraCellAttributes(['data-label' => 'Mã tham chiếu'])->searchable()->copyable(),
                TruncatedTextColumn::make('actor_name')->label('Người ghi nhận')->extraCellAttributes(['data-label' => 'Người ghi nhận'])->placeholder('—'),
            ])
            ->searchPlaceholder('Tìm mã tham chiếu')
            ->filters([
                Filter::make('period')->label('Ngày ghi nhận (giờ Việt Nam)')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày'),
                        DatePicker::make('until')->label('Đến ngày'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $from = self::localDate($data['from'] ?? null);
                        $until = self::localDate($data['until'] ?? null);

                        return $query
                            ->when($from, fn (Builder $query): Builder => $query->where('created_at', '>=', $from->utc()))
                            ->when($until, fn (Builder $query): Builder => $query->where('created_at', '<', $until->addDay()->utc()));
                    })
                    ->indicateUsing(fn (array $data): ?string => match (true) {
                        filled($data['from'] ?? null) && filled($data['until'] ?? null) => 'Ngày ghi nhận: '.$data['from'].' – '.$data['until'],
                        filled($data['from'] ?? null) => 'Từ ngày '.$data['from'],
                        filled($data['until'] ?? null) => 'Đến ngày '.$data['until'],
                        default => null,
                    }),
                SelectFilter::make('method')->label('Phương thức')->options(OrderPaymentEntry::METHODS),
                SelectFilter::make('type')->label('Giao dịch')->options(array_intersect_key(OrderPaymentEntry::TYPES, array_flip(self::TYPES))),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Không có giao dịch trong kết quả lọc');
    }

    protected function getViewData(): array
    {
        $filtered = $this->getFilteredTableQuery()->toBase();
        $totals = $filtered->selectRaw("
            COALESCE(SUM(amount_vnd) FILTER (WHERE type = 'receipt'), 0) AS receipts,
            COALESCE(SUM(amount_vnd) FILTER (WHERE type = 'refund'), 0) AS refunds,
            COALESCE(SUM(CASE WHEN type = 'receipt' THEN amount_vnd ELSE -amount_vnd END), 0) AS net
        ")->first();

        return [
            'totals' => [
                'Tổng thu' => self::formatAmount($totals->receipts),
                'Tổng hoàn' => self::formatAmount($totals->refunds),
                'Thu ròng' => self::formatAmount($totals->net),
            ],
        ];
    }

    private static function localDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value, self::TIMEZONE)->startOfDay();
    }

    private static function formatAmount(string $state): string
    {
        [$whole, $fraction] = array_pad(explode('.', $state, 2), 2, '00');
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return $grouped.($fraction === '00' ? '' : ','.$fraction).' ₫';
    }
}
