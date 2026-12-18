<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\StockAdjustment;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class ViewStockHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Lịch sử điều chỉnh tồn kho';

    protected string $view = 'filament.pages.stock-history';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('products')->label('Về danh sách sản phẩm')->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')->outlined()->url(ProductResource::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(StockAdjustment::query())
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),
                TextColumn::make('product_name')->label('Sản phẩm')->searchable(),
                TextColumn::make('variant_name')->label('Biến thể')->placeholder('—')->searchable(),
                TextColumn::make('sku')->label('SKU')->placeholder('—')->searchable(),
                TextColumn::make('quantity_before')->label('Tồn trước')->numeric()->placeholder('Chưa cập nhật'),
                TextColumn::make('quantity_after')->label('Tồn sau')->numeric()->placeholder('Chưa cập nhật'),
                TextColumn::make('reason')->label('Lý do')->wrap()->searchable(),
                TextColumn::make('actor_name')->label('Người thao tác')->searchable(),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Chưa có điều chỉnh tồn kho');
    }
}
