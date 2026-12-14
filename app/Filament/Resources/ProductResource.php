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
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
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
            ->columns([
                ImageColumn::make('image_path')->label('Ảnh')->imageSize(42)
                    ->state(fn (Product $record) => $record->imageUrl())
                    ->defaultImageUrl(fn (): string => app(Storefront::class)->productFallbackUrl())
                    ->url(fn (Product $record): string => $record->imageUrl() ?? app(Storefront::class)->productFallbackUrl(), shouldOpenInNewTab: true),
                TextColumn::make('name')->label('Sản phẩm')->searchable(['name', 'sku'])->sortable()
                    ->description(fn (Product $record) => $record->sku === null ? null : 'SKU · '.$record->sku)
                    ->wrap(),
                TextColumn::make('category.name')->label('Danh mục')->sortable(),
                TextColumn::make('price_vnd')->label('Giá')->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.').' ₫')->placeholder('Liên hệ'),
                TextColumn::make('stock_quantity')->label('Tồn kho')->sortable()->placeholder('—'),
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
