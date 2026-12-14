<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $modelLabel = 'Đơn hàng';

    protected static ?string $pluralModelLabel = 'Đơn hàng';

    protected static ?string $navigationLabel = 'Đơn hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Vận hành';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin đơn')->schema([
                TextInput::make('number')->label('Mã đơn'),
                Select::make('status')->label('Trạng thái')->options(Order::STATUSES),
                TextInput::make('customer_name')->label('Khách hàng'),
                TextInput::make('phone')->label('Điện thoại'),
                TextInput::make('email')->label('Email'),
                Select::make('payment_status')->label('Thanh toán')->options(Order::PAYMENT_STATUSES),
                Textarea::make('shipping_address')->label('Địa chỉ giao hàng')->columnSpanFull(),
                Textarea::make('notes')->label('Ghi chú')->columnSpanFull(),
            ])->columns(2),
            Section::make('Sản phẩm và số tiền')->schema([
                Repeater::make('items')->label('Mặt hàng')->relationship()->disabled()->schema([
                    TextInput::make('product_name')->label('Sản phẩm'),
                    TextInput::make('quantity')->label('Số lượng'),
                    TextInput::make('unit_price_vnd')->label('Đơn giá (₫)'),
                    TextInput::make('total_vnd')->label('Thành tiền (₫)'),
                ])->columns(2)->columnSpanFull(),
                TextInput::make('subtotal_vnd')->label('Tạm tính (₫)'),
                TextInput::make('discount_vnd')->label('Giảm giá (₫)'),
                TextInput::make('shipping_vnd')->label('Vận chuyển (₫)'),
                TextInput::make('tax_vnd')->label('Thuế (₫)'),
                TextInput::make('total_vnd')->label('Tổng cộng (₫)'),
                TextInput::make('paid_vnd')->label('Đã thanh toán (₫)'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('number')->label('Mã đơn')->searchable(),
            TextColumn::make('customer_name')->label('Khách hàng')->searchable(),
            TextColumn::make('status')->label('Trạng thái')->badge()
                ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state),
            TextColumn::make('payment_status')->label('Thanh toán')->badge()
                ->formatStateUsing(fn (string $state) => Order::PAYMENT_STATUSES[$state] ?? $state),
            TextColumn::make('total_vnd')->label('Tổng tiền')
                ->formatStateUsing(fn ($value) => number_format($value, str_ends_with((string) $value, '.00') ? 0 : 2, ',', '.').' ₫'),
            TextColumn::make('ordered_at')->label('Ngày đặt')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
        ])->filters([
            SelectFilter::make('status')->label('Trạng thái')->options(Order::STATUSES),
            SelectFilter::make('payment_status')->label('Thanh toán')->options(Order::PAYMENT_STATUSES),
        ])->recordActions([ViewAction::make()->label('Xem đơn')])->defaultSort('ordered_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/')];
    }
}
