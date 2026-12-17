<?php

namespace App\Filament\Resources;

use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Models\Order;
use App\Models\QuoteRequest;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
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

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'customer_name', 'phone', 'email'];
    }

    public static function getNavigationBadge(): ?string
    {
        $count = QuoteRequest::where('status', 'new')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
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
                TextInput::make('phone')->label('Điện thoại')->disabled(),
                TextInput::make('email')->label('Email')->disabled(),
                TextEntry::make('quick_contact')
                    ->label('Liên hệ nhanh')
                    ->state(function (?QuoteRequest $record): HtmlString {
                        if (! $record) {
                            return new HtmlString('—');
                        }

                        $links = [];
                        if (filled($record->phone)) {
                            $tel = e(preg_replace('/\s+/', '', (string) $record->phone));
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
        return $table->columns([
            TextColumn::make('reference')->label('Mã tham chiếu')->searchable()->copyable(),
            TextColumn::make('customer_name')->label('Khách hàng')->searchable(),
            TextColumn::make('phone')->label('Điện thoại')->searchable()->copyable(),
            TextColumn::make('email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true),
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
            Action::make('convertToOrder')
                ->label('Chuyển thành đơn hàng')
                ->icon(Heroicon::OutlinedShoppingBag)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Chuyển báo giá thành đơn hàng')
                ->modalDescription('Hệ thống sẽ tạo đơn hàng mới ở trạng thái Chờ xác nhận từ các mặt hàng trong yêu cầu này.')
                ->action(function (QuoteRequest $record): void {
                    $order = self::convertQuoteToOrder($record);

                    Notification::make()
                        ->title('Đã tạo đơn hàng '.$order->number)
                        ->body('Yêu cầu báo giá đã được chuyển thành đơn hàng mới.')
                        ->success()
                        ->actions([
                            Action::make('viewOrder')
                                ->label('Xem danh sách đơn hàng')
                                ->url(OrderResource::getUrl('index', ['search' => $order->number])),
                        ])
                        ->send();
                }),
            DeleteAction::make()->label('Xóa'),
        ])->toolbarActions([
            BulkActionGroup::make([
                BulkAction::make('updateStatus')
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

    public static function convertQuoteToOrder(QuoteRequest $quote): Order
    {
        return DB::transaction(function () use ($quote): Order {
            $quote->load('items');

            $subtotal = 0.0;
            $orderItemsData = [];

            foreach ($quote->items as $item) {
                $qty = max(1, (int) $item->quantity);
                $unitPrice = max(0.0, (float) ($item->price_vnd ?? 0));
                $lineTotal = $qty * $unitPrice;
                $subtotal += $lineTotal;

                $orderItemsData[] = [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => $qty,
                    'unit_price_vnd' => $unitPrice,
                    'total_vnd' => $lineTotal,
                ];
            }

            $notesParts = array_filter([
                filled($quote->message) ? 'Ghi chú khách: '.$quote->message : null,
                filled($quote->internal_notes) ? 'Ghi chú nội bộ: '.$quote->internal_notes : null,
                'Chuyển từ báo giá: '.$quote->reference,
            ]);

            $order = Order::create([
                'number' => self::generateUniqueOrderNumber(),
                'customer_name' => $quote->customer_name,
                'email' => $quote->email,
                'phone' => $quote->phone,
                'shipping_address' => $quote->address,
                'notes' => implode("\n", $notesParts),
                'status' => 'pending',
                'payment_status' => 'pending',
                'subtotal_vnd' => $subtotal,
                'discount_vnd' => 0,
                'shipping_vnd' => 0,
                'tax_vnd' => 0,
                'total_vnd' => $subtotal,
                'paid_vnd' => 0,
                'ordered_at' => now(),
            ]);

            foreach ($orderItemsData as $itemData) {
                $order->items()->create($itemData);
            }

            if ($quote->status === 'new') {
                $quote->update(['status' => 'contacted']);
            }

            return $order;
        });
    }

    public static function generateUniqueOrderNumber(): string
    {
        $prefix = 'DH-'.now()->format('Ymd').'-';

        do {
            $number = $prefix.strtoupper(Str::random(4));
        } while (Order::where('number', $number)->exists());

        return $number;
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuoteRequests::route('/')];
    }
}
