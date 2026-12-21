<?php

namespace App\Filament\Resources;

use App\Filament\Forms\CustomerPhoneField;
use App\Filament\Forms\ManualOrderItems;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewDeliveryHistory;
use App\Filament\Resources\OrderResource\Pages\ViewOrderHistory;
use App\Filament\Resources\Support\NavigationBadgeCounts;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPaymentEntry;
use App\Models\User;
use App\Orders\OrderInventory;
use App\Orders\OrderPayment;
use App\Orders\ReconcileOrderPayment;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'Đơn hàng';

    protected static ?string $pluralModelLabel = 'Đơn hàng';

    protected static ?string $navigationLabel = 'Đơn hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Vận hành';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 2;

    protected static int $globalSearchResultsLimit = 8;

    public static function getGloballySearchableAttributes(): array
    {
        return static::canSeeContact()
            ? ['number', 'customer_name', 'phone', 'email']
            : ['number', 'customer_name'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->select(['id', 'number', 'customer_name', 'phone', 'status', 'payment_status', 'total_vnd', 'ordered_at'])
            ->latest('ordered_at');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([
            'Khách hàng' => $record->customer_name,
            'Điện thoại' => static::canSeeContact() ? $record->phone : null,
            'Trạng thái' => Order::STATUSES[$record->status] ?? $record->status,
            'Tổng tiền' => static::canSeeAmounts() ? self::formatVnd($record->total_vnd) : null,
            'Ngày đặt' => $record->ordered_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
        ], filled(...));
    }

    /** Lists the matching order, and opens it for editing when the user may update orders. */
    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl(parameters: ['search' => $record->number] + (static::canEdit($record) ? [
            'tableAction' => 'edit',
            'tableActionRecord' => $record->getKey(),
        ] : []));
    }

    /**
     * Order managers see orders awaiting confirmation; warehouse staff, who only
     * fulfil orders, see confirmed orders still waiting to be shipped.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = match (static::navigationBadgeQueue()) {
            'pending' => NavigationBadgeCounts::get('pending_orders'),
            'fulfill' => NavigationBadgeCounts::get('orders_to_fulfill'),
            default => 0,
        };

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return static::navigationBadgeQueue() === 'fulfill' ? 'info' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return match (static::navigationBadgeQueue()) {
            'pending' => 'Đơn hàng chờ xác nhận',
            'fulfill' => 'Đơn đã xác nhận, chờ xuất kho và giao hàng',
            default => null,
        };
    }

    private static function navigationBadgeQueue(): ?string
    {
        return match (true) {
            ! static::canViewAny() => null,
            Gate::allows('fulfill', Order::class) && Gate::denies('create', Order::class) => 'fulfill',
            default => 'pending',
        };
    }

    public static function statusColor(string $state): string
    {
        return match ($state) {
            'pending' => 'warning',
            'confirmed', 'shipped' => 'info',
            'processing' => 'primary',
            'delivered' => 'success',
            'cancelled' => 'danger',
            'returned', 'refunded' => 'gray',
            default => 'gray',
        };
    }

    public static function paymentStatusColor(string $state): string
    {
        return match ($state) {
            'pending' => 'warning',
            'paid' => 'success',
            'partially_paid' => 'info',
            'failed', 'cancelled' => 'danger',
            'refunded' => 'gray',
            default => 'gray',
        };
    }

    public static function formatVnd(mixed $state): string
    {
        $numeric = (float) ($state ?? 0);
        $decimals = str_ends_with(number_format($numeric, 2, '.', ''), '.00') ? 0 : 2;

        return number_format($numeric, $decimals, ',', '.').' ₫';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin đơn')->schema([
                TextInput::make('number')
                    ->label('Mã đơn')
                    ->default(fn (): string => QuoteRequestResource::generateUniqueOrderNumber())
                    ->required()
                    ->maxLength(64)
                    ->unique(ignoreRecord: true)
                    ->visible(static::canEditOrderDetails(...)),
                Select::make('status')
                    ->label('Trạng thái')
                    ->options(fn (?Order $record): array => $record ? static::fulfillmentStatuses($record) : Order::STATUSES)
                    ->default('pending')
                    ->in(array_keys(Order::STATUSES))
                    ->required()
                    ->visible(fn (): bool => Gate::allows('orders.refund')),
                TextInput::make('customer_name')
                    ->label('Khách hàng')
                    ->required()
                    ->maxLength(255),
                CustomerPhoneField::make(50)->helperText('Khách dùng số này cùng mã đơn để tra cứu.'),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->maxLength(255),
                Select::make('payment_status')
                    ->label('Thanh toán')
                    ->helperText('Chọn trạng thái theo số tiền đã thu và tổng tiền đơn.')
                    ->disabled(static::hasPaymentEntries(...))
                    ->options(Order::PAYMENT_STATUSES)
                    ->default('pending')
                    ->visible(fn (): bool => Gate::allows('orders.refund'))
                    ->hidden(ManualOrderItems::hasItems(...))
                    ->in(array_keys(Order::PAYMENT_STATUSES))
                    ->required(),
                DateTimePicker::make('ordered_at')
                    ->label('Ngày đặt')
                    ->default(fn () => now())
                    ->required()
                    ->visible(static::canEditOrderDetails(...)),
                Textarea::make('shipping_address')
                    ->label('Địa chỉ giao hàng')
                    ->rows(2)
                    ->columnSpanFull(),
                ...static::shippingFields(adminOnly: true),
                Textarea::make('notes')
                    ->label('Ghi chú')
                    ->rows(3)
                    ->columnSpanFull(),
            ])->columns(2),
            Section::make('Sản phẩm và số tiền')->visible(static::canEditOrderDetails(...))->schema([
                ManualOrderItems::field(),
                Repeater::make('items')
                    ->label('Mặt hàng')
                    ->relationship()
                    ->disabled()
                    ->defaultItems(0)
                    ->visible(fn (?Order $record): bool => $record !== null && $record->items()->exists())
                    ->schema([
                        TextInput::make('product_name')->label('Sản phẩm'),
                        TextInput::make('variant_name')->label('Biến thể'),
                        TextInput::make('sku')->label('Mã phụ tùng'),
                        TextInput::make('quantity')->label('Số lượng'),
                        TextInput::make('unit_price_vnd')->label('Đơn giá (₫)'),
                        TextInput::make('total_vnd')->label('Thành tiền (₫)'),
                    ])->columns(2)->columnSpanFull(),
                TextInput::make('subtotal_vnd')->label('Tạm tính (₫)')->numeric()->minValue(0)->default(0)->required()
                    ->hidden(ManualOrderItems::hasItems(...)),
                ManualOrderItems::total('subtotal', 'Tạm tính'),
                TextInput::make('discount_vnd')->label('Giảm giá (₫)')->numeric()->minValue(0)->default(0)->required()->live(debounce: 350, condition: ManualOrderItems::hasItems(...)),
                TextInput::make('shipping_vnd')->label('Vận chuyển (₫)')->numeric()->minValue(0)->default(0)->required()->live(debounce: 350, condition: ManualOrderItems::hasItems(...)),
                TextInput::make('tax_vnd')->label('Thuế (₫)')->numeric()->minValue(0)->default(0)->required()->live(debounce: 350, condition: ManualOrderItems::hasItems(...)),
                TextInput::make('total_vnd')->label('Tổng cộng (₫)')->numeric()->minValue(0)->default(0)->required()
                    ->hidden(ManualOrderItems::hasItems(...)),
                ManualOrderItems::total('total', 'Tổng cộng'),
                TextInput::make('paid_vnd')->label('Đã thu ròng (₫)')->numeric()->minValue(0)->default(0)->required()
                    ->visible(fn (): bool => Gate::allows('orders.refund'))
                    ->disabled(static::hasPaymentEntries(...)),
            ])->columns(2),
        ]);
    }

    private static function hasPaymentEntries(?Order $record): bool
    {
        return $record?->paymentEntries()->exists() ?? false;
    }

    private static function canEditOrderDetails(string $operation): bool
    {
        return $operation === 'create' || Gate::allows('orders.refund');
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table order-list-table'])->columns([
            TruncatedTextColumn::make('number')->label('Mã đơn')->searchable()->copyable(),
            TruncatedTextColumn::make('customer_name')->label('Khách hàng')->searchable(),
            TruncatedTextColumn::make('phone')->label('Điện thoại')->searchable()->copyable()->toggleable()
                ->visible(fn (): bool => static::canSeeContact()),
            TruncatedTextColumn::make('email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true)
                ->visible(fn (): bool => static::canSeeContact()),
            TextColumn::make('status')->label('Trạng thái')->badge()
                ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state)
                ->color(fn (string $state) => self::statusColor($state)),
            TextColumn::make('payment_status')->label('Thanh toán')->badge()
                ->visible(static::canSeeAmounts(...))
                ->formatStateUsing(fn (string $state) => Order::PAYMENT_STATUSES[$state] ?? $state)
                ->color(fn (string $state) => self::paymentStatusColor($state)),
            TextColumn::make('total_vnd')->label('Tổng tiền')->sortable()
                ->visible(static::canSeeAmounts(...))
                ->formatStateUsing(self::formatVnd(...)),
            TextColumn::make('paid_vnd')->label('Đã thu ròng')->sortable()->toggleable(isToggledHiddenByDefault: true)
                ->visible(static::canSeeAmounts(...))
                ->formatStateUsing(self::formatVnd(...)),
            TextColumn::make('ordered_at')->label('Ngày đặt')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
        ])->filters([
            SelectFilter::make('status')->label('Trạng thái')->options(Order::STATUSES),
            SelectFilter::make('payment_status')->label('Thanh toán')->options(Order::PAYMENT_STATUSES)
                ->visible(static::canSeeAmounts(...)),
            Filter::make('ordered_at')
                ->label('Ngày đặt hàng')
                ->schema([
                    DatePicker::make('from')->label('Từ ngày'),
                    DatePicker::make('until')->label('Đến ngày'),
                ])
                ->query(function (Builder $query, array $data): Builder {
                    return $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('ordered_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('ordered_at', '<=', $date));
                }),
        ])->recordActions([
            EditAction::make()->label('Xem & cập nhật')
                ->using(fn (Order $record, array $data, ListOrders $livewire, OrderInventory $inventory): Order => static::withFormErrors(
                    $livewire,
                    fn (): Order => $inventory->update($record, Gate::allows('orders.refund')
                        ? $data
                        : Arr::only($data, ['customer_name', 'phone', 'email', 'shipping_address', 'notes'])),
                )),
            Action::make('updateProgress')->label('Cập nhật tiến độ')->icon(Heroicon::OutlinedArrowPath)
                ->authorize('fulfill')
                ->fillForm(fn (Order $record): array => $record->only(['status', 'notes', 'shipping_carrier', 'tracking_number']))
                ->schema([
                    TextEntry::make('shipping_address')->label('Địa chỉ giao hàng')->placeholder('Chưa có địa chỉ'),
                    TextEntry::make('shipment_items')->label('Mặt hàng')
                        ->state(fn (Order $record): array => $record->items->map(
                            fn (OrderItem $item): string => collect([$item->product_name, $item->variant_name, $item->sku])->filter()->join(' · ').' × '.$item->quantity,
                        )->all())
                        ->listWithLineBreaks()
                        ->placeholder('Chưa có mặt hàng'),
                    Select::make('status')->label('Trạng thái đơn')
                        ->options(fn (Order $record): array => static::fulfillmentStatuses($record))
                        ->in(fn (): array => array_keys(static::fulfillmentStatuses()))
                        ->disabled(fn (Order $record): bool => $record->status === 'refunded' && Gate::denies('orders.refund'))
                        ->required(),
                    ...static::shippingFields(),
                    Textarea::make('notes')->label('Ghi chú nội bộ'),
                ])
                ->modalSubmitActionLabel('Lưu tiến độ')
                ->action(fn (Order $record, array $data, ListOrders $livewire, OrderInventory $inventory): Order => static::withFormErrors(
                    $livewire,
                    fn (): Order => $inventory->update(
                        $record,
                        Arr::only($data, ['status', 'notes', 'shipping_carrier', 'tracking_number']),
                        canChangeRefundStatus: Gate::allows('orders.refund'),
                    ),
                ))
                ->successNotificationTitle('Đã cập nhật tiến độ'),
            static::paymentEntryAction('receipt'),
            static::paymentEntryAction('refund'),
            Action::make('history')->label('Lịch sử')->icon(Heroicon::OutlinedClock)
                ->authorize('viewHistory')
                ->url(fn (Order $record): string => static::getUrl('history', ['record' => $record])),
            Action::make('deliveryHistory')->label('Lịch sử thông tin giao hàng')->icon(Heroicon::OutlinedTruck)
                ->authorize('viewDeliveryHistory')
                ->url(fn (Order $record): string => static::getUrl('delivery-history', ['record' => $record])),
            DeleteAction::make()->label('Xóa')
                ->using(fn (Order $record, Action $action, OrderInventory $inventory): bool => static::deleteOrders($record->newCollection([$record]), $action, $inventory) === 1),
        ])->toolbarActions([
            BulkActionGroup::make([
                BulkAction::make('updateStatus')
                    ->authorize('fulfill', Order::class)
                    ->label('Cập nhật trạng thái')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->schema([
                        Select::make('status')
                            ->label('Trạng thái mới')
                            ->helperText('Tất cả đơn đã chọn phải cho phép chuyển sang trạng thái này.')
                            ->options(static::fulfillmentStatuses(...))
                            ->in(fn (): array => array_keys(static::fulfillmentStatuses()))
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data, ListOrders $livewire, OrderInventory $inventory): void {
                        static::withFormErrors($livewire, fn () => $inventory->updateStatus(
                            $records,
                            $data['status'],
                            canChangeRefundStatus: Gate::allows('orders.refund'),
                        ));

                        Notification::make()
                            ->title('Đã cập nhật trạng thái cho '.$records->count().' đơn hàng')
                            ->success()
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->label('Xóa đã chọn')
                    ->using(fn (Collection $records, DeleteBulkAction $action, OrderInventory $inventory) => $action
                        ->reportBulkProcessingSuccessfulRecordsCount(static::deleteOrders($records, $action, $inventory))),
            ]),
        ])->defaultSort('ordered_at', 'desc');
    }

    private static function fulfillmentStatuses(?Order $record = null): array
    {
        $statuses = Gate::allows('orders.refund') ? Order::STATUSES : Arr::except(Order::STATUSES, 'refunded');

        return $record ? Arr::only($statuses, $record->statusOptions()) : $statuses;
    }

    private static function canSeeContact(): bool
    {
        return Gate::allows('create', Order::class) || Gate::allows('fulfill', Order::class);
    }

    private static function canSeeAmounts(): bool
    {
        return Gate::allows('create', Order::class) || Gate::allows('recordPayment', Order::class);
    }

    /** @return list<TextInput> */
    private static function shippingFields(bool $adminOnly = false): array
    {
        return [
            TextInput::make('shipping_carrier')->label('Đơn vị vận chuyển')->maxLength(120)
                ->visible(fn (): bool => ! $adminOnly || Gate::allows('orders.refund')),
            TextInput::make('tracking_number')->label('Mã vận đơn')->maxLength(100)
                ->visible(fn (): bool => ! $adminOnly || Gate::allows('orders.refund'))
                ->helperText('Khách xem thông tin giao vận sau khi tra cứu bằng mã đơn và số điện thoại.'),
        ];
    }

    public static function withFormErrors(ListOrders $livewire, Closure $save): mixed
    {
        try {
            return $save();
        } catch (ValidationException $exception) {
            $path = $livewire->getSchema($livewire->getMountedActionSchemaName())->getStatePath();
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[$path.'.'.$field] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    private static function deleteOrders(Collection $records, Action $action, OrderInventory $inventory): int
    {
        try {
            return $inventory->delete($records);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }
    }

    private static function paymentEntryAction(string $type): Action
    {
        $refund = $type === 'refund';

        return Action::make($refund ? 'recordRefund' : 'recordPayment')
            ->label($refund ? 'Ghi nhận hoàn tiền' : 'Ghi nhận thanh toán')
            ->icon($refund ? Heroicon::OutlinedArrowUturnLeft : Heroicon::OutlinedBanknotes)
            ->authorize('recordPayment')
            ->visible(fn (Order $record): bool => $refund
                ? OrderPayment::amount($record->paid_vnd) > 0
                : ReconcileOrderPayment::acceptsReceipts($record))
            ->schema([
                TextEntry::make('total_vnd')->label('Tổng tiền đơn')->formatStateUsing(self::formatVnd(...)),
                TextEntry::make('paid_vnd')->label('Đã thu ròng')->formatStateUsing(self::formatVnd(...)),
                TextInput::make('amount_vnd')->label($refund ? 'Số tiền hoàn' : 'Số tiền thu')->suffix('₫')
                    ->required()->numeric()->minValue(0.01)->regex(OrderPayment::AMOUNT_PATTERN),
                Select::make('method')->label('Phương thức')->options(OrderPaymentEntry::METHODS)
                    ->in(array_keys(OrderPaymentEntry::METHODS))->required(),
                TextInput::make('reference')->label('Mã tham chiếu')->maxLength(120)->required(),
            ])
            ->modalSubmitActionLabel($refund ? 'Lưu khoản hoàn' : 'Lưu khoản thu')
            ->action(function (Order $record, array $data, ListOrders $livewire, ReconcileOrderPayment $payments) use ($type): Order {
                $actor = Filament::auth()->user();
                abort_unless($actor instanceof User, 403);

                return static::withFormErrors($livewire, fn (): Order => $payments->record($record, $type, $data, $actor));
            })
            ->successNotificationTitle($refund ? 'Đã ghi nhận khoản hoàn' : 'Đã ghi nhận khoản thu');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'history' => ViewOrderHistory::route('/{record}/history'),
            'delivery-history' => ViewDeliveryHistory::route('/{record}/delivery-history'),
        ];
    }
}
