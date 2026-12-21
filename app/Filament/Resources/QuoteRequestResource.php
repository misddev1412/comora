<?php

namespace App\Filament\Resources;

use App\Filament\Forms\CustomerPhoneField;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Filament\Resources\Support\NavigationBadgeCounts;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestItem;
use App\Orders\CreateOrderFromQuote;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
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
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class QuoteRequestResource extends Resource
{
    protected static ?string $model = QuoteRequest::class;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?string $modelLabel = 'Yêu cầu báo giá';

    protected static ?string $pluralModelLabel = 'Yêu cầu báo giá';

    protected static ?string $navigationLabel = 'Yêu cầu báo giá';

    protected static string|UnitEnum|null $navigationGroup = 'Vận hành';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 1;

    protected static int $globalSearchResultsLimit = 8;

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'customer_name', 'phone', 'email'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->select(['id', 'reference', 'customer_name', 'phone', 'email', 'topic', 'status', 'created_at'])
            ->latest('created_at');
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->customer_name;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([
            'Điện thoại' => $record->phone,
            'Nhu cầu' => QuoteRequest::TOPICS[$record->topic] ?? $record->topic,
            'Trạng thái' => QuoteRequest::STATUSES[$record->status] ?? $record->status,
            'Tiếp nhận' => $record->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
        ], filled(...));
    }

    /** Lists the matching quote and opens it for processing. */
    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl(parameters: [
            'search' => $record->reference,
            'tableAction' => 'edit',
            'tableActionRecord' => $record->getKey(),
        ]);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = NavigationBadgeCounts::get('new_quotes');

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return static::getNavigationBadge() === null ? null : 'Yêu cầu báo giá mới chưa xử lý';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Xử lý & Ghi chú nội bộ')->schema([
                TextInput::make('reference')->label('Mã tham chiếu')->disabled(),
                Select::make('status')->label('Trạng thái')
                    ->options(QuoteRequest::STATUSES)
                    ->in(array_keys(QuoteRequest::STATUSES))
                    ->required(),
                Textarea::make('internal_notes')
                    ->label('Ghi chú nội bộ')
                    ->placeholder('Ghi lại trao đổi với khách hàng, giá đã báo, lịch hẹn...')
                    ->rows(3)
                    ->columnSpanFull(),
            ])->columns(2),
            Section::make('Thông tin khách hàng')->schema([
                TextInput::make('customer_name')->label('Khách hàng')->disabled(),
                Select::make('topic')->label('Nhu cầu')->options(QuoteRequest::TOPICS)->disabled(),
                CustomerPhoneField::make(32)->required()
                    ->helperText('Dùng để liên hệ báo giá. Số của đơn đã tạo được sửa trong Đơn hàng.'),
                TextInput::make('email')->label('Email')->disabled(),
                TextEntry::make('quick_contact')
                    ->label('Liên hệ nhanh')
                    ->state(function (?QuoteRequest $record): HtmlString {
                        if (! $record) {
                            return new HtmlString('—');
                        }

                        $links = [];
                        if (filled($record->phone)) {
                            $tel = e(preg_replace('/[^+0-9]/', '', (string) $record->phone));
                            $links[] = '<a href="tel:'.$tel.'" class="text-primary-600 underline font-medium">Gọi '.e($record->phone).'</a>';
                        }
                        if (filled($record->email)) {
                            $email = e((string) $record->email);
                            $links[] = '<a href="mailto:'.$email.'" class="text-primary-600 underline font-medium">Gửi email '.$email.'</a>';
                        }

                        return new HtmlString($links !== [] ? implode(' &nbsp;·&nbsp; ', $links) : '—');
                    })
                    ->html()
                    ->columnSpanFull(),
                TextInput::make('address')->label('Địa chỉ')->disabled()->columnSpanFull(),
                TextInput::make('subject')->label('Tiêu đề yêu cầu')->disabled()->columnSpanFull(),
                Textarea::make('message')->label('Ghi chú của khách')->disabled()->columnSpanFull(),
            ])->columns(2),
            Section::make('Sản phẩm đã chọn')->schema([
                TextEntry::make('items_summary')
                    ->label('Tóm tắt giá & tạm tính')
                    ->state(function (?QuoteRequest $record): HtmlString {
                        if (! $record) {
                            return new HtmlString('Chưa có sản phẩm.');
                        }

                        $items = $record->items()->get();
                        if ($items->isEmpty()) {
                            return new HtmlString('<span>Yêu cầu này không đính kèm sản phẩm cụ thể.</span>');
                        }

                        $rows = [];
                        $subtotal = 0;

                        foreach ($items as $item) {
                            $qty = max(1, (int) $item->quantity);
                            $unitPrice = $item->price_vnd !== null ? (float) $item->price_vnd : null;
                            $priceText = $unitPrice !== null
                                ? number_format($unitPrice, 0, ',', '.').' ₫'
                                : 'Liên hệ';

                            if ($unitPrice !== null) {
                                $subtotal += $qty * $unitPrice;
                            }

                            $variant = filled($item->variant_name) ? ' ('.e($item->variant_name).')' : '';
                            $rows[] = '<li><strong>'.e($item->product_name).'</strong>'.$variant.' — SL: '.$qty.' × '.$priceText.'</li>';
                        }

                        $subtotalText = number_format($subtotal, 0, ',', '.').' ₫';

                        return new HtmlString(
                            '<ul style="margin:0 0 .5rem 1rem;padding:0;">'.implode('', $rows).'</ul>'
                            .'<div><strong>Tổng tạm tính:</strong> '.$subtotalText.'</div>'
                        );
                    })
                    ->html()
                    ->columnSpanFull(),
                Repeater::make('items')->label('Chi tiết mặt hàng')->relationship()->disabled()
                    ->schema([
                        TextInput::make('product_name')->label('Sản phẩm'),
                        TextInput::make('variant_name')->label('Biến thể'),
                        TextInput::make('sku')->label('Mã'),
                        TextInput::make('quantity')->label('Số lượng'),
                        TextInput::make('price_vnd')->label('Giá ghi nhận (VND)'),
                    ])->columns(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->withExists('items')->with('order:id,quote_request_id,number'));

        return $table->extraAttributes(['class' => 'admin-fit-table quote-list-table'])->columns([
            TruncatedTextColumn::make('reference')->label('Mã tham chiếu')->searchable()->copyable(),
            TruncatedTextColumn::make('customer_name')->label('Khách hàng')->searchable(),
            TruncatedTextColumn::make('phone')->label('Điện thoại')->searchable()->copyable(),
            TruncatedTextColumn::make('email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('topic')->label('Nhu cầu')->badge()->color('gray')
                ->formatStateUsing(fn (?string $state) => QuoteRequest::TOPICS[$state ?? ''] ?? ($state ?: '—'))
                ->toggleable(),
            TextColumn::make('items_count')->counts('items')->label('Số SP')->sortable()->toggleable(),
            TextColumn::make('status')->label('Trạng thái')->badge()
                ->formatStateUsing(fn (string $state) => QuoteRequest::STATUSES[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'new' => 'warning',
                    'contacted' => 'success',
                    default => 'gray',
                }),
            TextColumn::make('created_at')->label('Tiếp nhận')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
        ])->filters([
            SelectFilter::make('status')->label('Trạng thái')->options(QuoteRequest::STATUSES),
            SelectFilter::make('topic')->label('Nhu cầu')->options(QuoteRequest::TOPICS),
            Filter::make('created_at')
                ->label('Thời gian tiếp nhận')
                ->schema([
                    DatePicker::make('from')->label('Từ ngày'),
                    DatePicker::make('until')->label('Đến ngày'),
                ])
                ->query(function (Builder $query, array $data): Builder {
                    return $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date));
                }),
        ])->recordActions([
            EditAction::make()->label('Xem & cập nhật'),
            Action::make('markContacted')
                ->authorize('update')
                ->label('Đã liên hệ')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (QuoteRequest $record): bool => $record->status !== 'contacted')
                ->action(function (QuoteRequest $record): void {
                    $record->update(['status' => 'contacted']);

                    Notification::make()
                        ->title('Đã đánh dấu đã liên hệ')
                        ->success()
                        ->send();
                }),
            Action::make('close')
                ->authorize('update')
                ->label('Đóng')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->visible(fn (QuoteRequest $record): bool => $record->status !== 'closed')
                ->action(function (QuoteRequest $record): void {
                    $record->update(['status' => 'closed']);

                    Notification::make()
                        ->title('Đã đóng yêu cầu báo giá')
                        ->success()
                        ->send();
                }),
            static::createOrderAction(),
            Action::make('viewOrder')->label('Mở đơn hàng')->icon(Heroicon::OutlinedShoppingBag)
                ->visible(fn (QuoteRequest $record): bool => $record->order !== null)
                ->authorize(fn (): bool => OrderResource::canViewAny())
                ->url(fn (QuoteRequest $record): string => OrderResource::getUrl(parameters: ['search' => $record->order?->number])),
            DeleteAction::make()->label('Xóa'),
        ])->toolbarActions([
            BulkActionGroup::make([
                BulkAction::make('updateStatus')
                    ->authorize('update', QuoteRequest::class)
                    ->label('Cập nhật trạng thái')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->schema([
                        Select::make('status')
                            ->label('Trạng thái mới')
                            ->options(QuoteRequest::STATUSES)
                            ->in(array_keys(QuoteRequest::STATUSES))
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $records->each->update(['status' => $data['status']]);

                        Notification::make()
                            ->title('Đã cập nhật trạng thái cho '.$records->count().' yêu cầu')
                            ->success()
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->label('Xóa đã chọn'),
            ]),
        ])->defaultSort('created_at', 'desc');
    }

    public static function generateUniqueOrderNumber(): string
    {
        $prefix = 'DH-'.now()->format('Ymd').'-';

        do {
            $number = $prefix.strtoupper(Str::random(4));
        } while (Order::where('number', $number)->exists());

        return $number;
    }

    private static function createOrderAction(): Action
    {
        return Action::make('convertToOrder')->label('Tạo đơn hàng')->icon(Heroicon::OutlinedShoppingBag)->color('primary')
            ->authorize(fn (QuoteRequest $record): bool => static::canEdit($record) && OrderResource::canCreate())
            ->visible(fn (QuoteRequest $record): bool => $record->items_exists && $record->order === null)
            ->modalDescription('Xác nhận đơn giá cho từng mặt hàng. Yêu cầu báo giá sẽ được đóng khi tạo đơn.')
            ->modalSubmitActionLabel('Tạo đơn hàng')
            ->fillForm(fn (QuoteRequest $record): array => ['prices' => $record->items->pluck('price_vnd', 'id')->all()])
            ->schema(fn (QuoteRequest $record): array => $record->items->map(fn (QuoteRequestItem $item): TextInput => TextInput::make('prices.'.$item->id)
                ->label(implode(' · ', array_filter([$item->product_name, $item->variant_name, $item->sku])))
                ->helperText('Số lượng đặt: '.$item->quantity)
                ->suffix('₫')->integer()->minValue(0)->maxValue(CreateOrderFromQuote::MAX_AMOUNT_VND)->required()
            )->all())
            ->action(function (QuoteRequest $record, array $data, Action $action, CreateOrderFromQuote $orders): void {
                try {
                    $order = $orders->create($record, $data['prices'] ?? []);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Chưa thể tạo đơn hàng')->body($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Đã tạo đơn hàng')->body($order->number)->send();
                $action->redirect(OrderResource::getUrl(parameters: ['search' => $order->number]));
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuoteRequests::route('/')];
    }
}
