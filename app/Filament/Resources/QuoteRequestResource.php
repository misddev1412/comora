<?php

namespace App\Filament\Resources;

use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Models\QuoteRequest;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class QuoteRequestResource extends Resource
{
    protected static ?string $model = QuoteRequest::class;

    protected static ?string $modelLabel = 'Yêu cầu báo giá';

    protected static ?string $pluralModelLabel = 'Yêu cầu báo giá';

    protected static ?string $navigationLabel = 'Yêu cầu báo giá';

    protected static string|UnitEnum|null $navigationGroup = 'Vận hành';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('reference')->label('Mã tham chiếu')->disabled(),
            Select::make('status')->label('Trạng thái')->options(QuoteRequest::STATUSES)->required(),
            TextInput::make('customer_name')->label('Khách hàng')->disabled(),
            TextInput::make('phone')->label('Điện thoại')->disabled(),
            TextInput::make('email')->label('Email')->disabled(),
            TextInput::make('address')->label('Địa chỉ')->disabled(),
            Select::make('topic')->label('Nhu cầu')->options(QuoteRequest::TOPICS)->disabled(),
            TextInput::make('subject')->label('Tiêu đề yêu cầu')->disabled()->columnSpanFull(),
            Textarea::make('message')->label('Ghi chú của khách')->disabled()->columnSpanFull(),
            Repeater::make('items')->label('Sản phẩm đã chọn')->relationship()->disabled()
                ->schema([
                    TextInput::make('product_name')->label('Sản phẩm'),
                    TextInput::make('variant_name')->label('Biến thể'),
                    TextInput::make('sku')->label('Mã'),
                    TextInput::make('quantity')->label('Số lượng'),
                    TextInput::make('price_vnd')->label('Giá ghi nhận (VND)'),
                ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->label('Mã tham chiếu')->searchable()->copyable(),
            TextColumn::make('customer_name')->label('Khách hàng')->searchable(),
            TextColumn::make('phone')->label('Điện thoại')->searchable(),
            TextColumn::make('status')->label('Trạng thái')->badge()
                ->formatStateUsing(fn (string $state) => QuoteRequest::STATUSES[$state])
                ->color(fn (string $state) => match ($state) {
                    'new' => 'warning',
                    'contacted' => 'success',
                    default => 'gray',
                }),
            TextColumn::make('created_at')->label('Tiếp nhận')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
        ])->filters([
            SelectFilter::make('status')->label('Trạng thái')->options(QuoteRequest::STATUSES),
        ])->recordActions([EditAction::make()->label('Xem & cập nhật')])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuoteRequests::route('/')];
    }
}
