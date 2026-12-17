<?php

namespace App\Filament\Forms;

use App\Filament\Resources\OrderResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Orders\CreateManualOrder;
use App\Orders\OrderPayment;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

class ManualOrderItems
{
    public static function field(): Repeater
    {
        return Repeater::make('manual_items')->label('Mặt hàng')->addActionLabel('Thêm mặt hàng')
            ->defaultItems(0)->reorderable(false)->live()->visibleOn('create')->columnSpanFull()
            ->columns(2)->schema([
                Select::make('product_id')->label('Sản phẩm')->required()->searchable()->live()
                    ->getSearchResultsUsing(fn (string $search): array => Product::query()
                        ->where(fn (Builder $query): Builder => $query->where('name', 'ilike', '%'.$search.'%')->orWhere('sku', 'ilike', '%'.$search.'%'))
                        ->orderBy('name')->limit(30)->get()->mapWithKeys(fn (Product $product): array => [$product->id => self::label($product)])->all())
                    ->getOptionLabelUsing(fn ($value): ?string => self::label(Product::find($value)))
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $product = $state ? Product::find($state) : null;

                        $set('product_variant_id', null);
                        $set('unit_price_vnd', $product?->variants_enabled ? null : $product?->price_vnd);
                    }),
                Select::make('product_variant_id')->label('Biến thể')->required()->searchable()->live()
                    ->visible(fn (Get $get): bool => self::productHasVariants($get))
                    ->options(fn (Get $get): array => ProductVariant::query()->where('product_id', $get('product_id'))
                        ->orderBy('sort_order')->orderBy('id')->get()
                        ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => self::label($variant)])->all())
                    ->afterStateUpdated(fn (Get $get, Set $set, $state) => $set('unit_price_vnd', ProductVariant::query()
                        ->where('product_id', $get('product_id'))->find($state)?->price_vnd)),
                TextInput::make('quantity')->label('Số lượng')->integer()->default(1)->minValue(1)->maxValue(2147483647)
                    ->required()->live(debounce: 350),
                TextInput::make('unit_price_vnd')->label('Đơn giá')->suffix('₫')->numeric()->regex(OrderPayment::AMOUNT_PATTERN)
                    ->required()->live(debounce: 350),
                TextEntry::make('line_amount')->label('Thành tiền')->state(fn (Get $get): string => self::format(CreateManualOrder::lineTotal($get()))),
            ]);
    }

    public static function hasItems(string $operation, Get $get): bool
    {
        return $operation === 'create' && filled($get('manual_items'));
    }

    public static function total(string $name, string $label): TextEntry
    {
        return TextEntry::make('calculated_'.$name)->label($label)->visible(self::hasItems(...))
            ->state(fn (Get $get): string => self::format(CreateManualOrder::totals($get('manual_items') ?? [], $get())[$name] ?? null));
    }

    private static function productHasVariants(Get $get): bool
    {
        $productId = $get('product_id');

        return $productId && Product::query()->whereKey($productId)->where('variants_enabled', true)->exists();
    }

    private static function label(Product|ProductVariant|null $record): ?string
    {
        return $record?->sku ? $record->name.' · '.$record->sku : $record?->name;
    }

    private static function format(?int $hundredths): string
    {
        return $hundredths === null ? '—' : OrderResource::formatVnd(CreateManualOrder::decimal($hundredths));
    }
}
