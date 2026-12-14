<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;

class ProductVariants
{
    public static function fields(): array
    {
        return [
            Toggle::make('variants_enabled')->label('Bật biến thể')->default(false)->live()
                ->helperText('Tắt biến thể sẽ giữ lại danh sách để dùng khi bật lại.'),
            Repeater::make('variants')->label('Danh sách biến thể')
                ->relationship()->orderColumn('sort_order')
                ->visible(fn (Get $get): bool => (bool) $get('variants_enabled'))
                ->defaultItems(0)->minItems(1)
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Tên biến thể')->required()->maxLength(255)->distinct()->live(onBlur: true),
                    TextInput::make('sku')->label('Mã biến thể (SKU)')->maxLength(255)->distinct(),
                    TextInput::make('price_vnd')->label('Giá (VND)')->integer()->minValue(0)->maxValue(999999999999),
                    TextInput::make('stock_quantity')->label('Tồn kho')->integer()->minValue(0)->maxValue(2147483647),
                ])
                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                ->addActionLabel('Thêm biến thể'),
        ];
    }
}
