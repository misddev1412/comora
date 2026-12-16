<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Filament\Resources\ProductResource\Schemas\ProductForm;
use App\Models\Product;
use App\Storefront\Storefront;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $modelLabel = 'Sản phẩm';

    protected static ?string $pluralModelLabel = 'Sản phẩm';

    protected static ?string $navigationLabel = 'Sản phẩm';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withVariantAvailability()->selectRaw('
                CASE WHEN products.variants_enabled
                    THEN (SELECT SUM(stock_quantity) FROM product_variants WHERE product_id = products.id)
                    ELSE products.stock_quantity
                END AS inventory_quantity
            '))
            ->columns([
                ViewColumn::make('image_path')->label('Ảnh')->view('filament.tables.media-thumbnail')->disabledClick()
                    ->state(fn (Product $record): array => [
                        'url' => $record->imageUrl() ?? app(Storefront::class)->productFallbackUrl(),
                        'name' => $record->name,
                        'video' => false,
                    ]),
                TextColumn::make('name')->label('Sản phẩm')->searchable(['name', 'sku'])->sortable()
                    ->description(fn (Product $record) => $record->sku === null ? null : 'SKU · '.$record->sku)
                    ->wrap(),
                TextColumn::make('category.name')->label('Danh mục')->sortable(),
                TextColumn::make('price_vnd')->label('Giá')->state(fn (Product $record): string => $record->priceLabel()),
                TextColumn::make('stock_quantity')->label('Tồn kho')->sortable(['inventory_quantity'])
                    ->state(fn (Product $record): string => match (true) {
                        $record->inventory_quantity > 0 => 'Còn '.number_format($record->inventory_quantity, 0, ',', '.'),
                        $record->variants_enabled => $record->variantAvailabilityLabel(),
                        $record->stock_quantity === 0 => 'Hết hàng',
                        default => 'Chưa cập nhật',
                    })
                    ->description(fn (Product $record): ?string => $record->variants_enabled && $record->variants_count > 0
                        ? sprintf('%d còn hàng · %d hết hàng · %d chưa cập nhật',
                            $record->available_variants_count,
                            $record->variants_count - $record->available_variants_count - $record->unconfirmed_variants_count,
                            $record->unconfirmed_variants_count)
                        : null),
                TextColumn::make('is_published')->label('Trạng thái')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Đang hiển thị' : 'Bản nháp')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('category')->label('Danh mục')->relationship('category', 'name'),
                TernaryFilter::make('is_published')->label('Hiển thị'),
            ])
            ->recordActions([EditAction::make()->label('Chỉnh sửa')])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
