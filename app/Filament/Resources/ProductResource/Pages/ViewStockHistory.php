<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Tables\TruncatedTextColumn;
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
        return $table->extraAttributes(['class' => 'admin-fit-table stock-history-table'])
            ->query(StockAdjustment::query())
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->extraCellAttributes(['data-label' => 'Thời gian'])->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),
                TruncatedTextColumn::make('product_name')->label('Sản phẩm')->extraCellAttributes(['data-label' => 'Sản phẩm'])->searchable(),
                TruncatedTextColumn::make('variant_name')->label('Biến thể')->extraCellAttributes(['data-label' => 'Biến thể'])->placeholder('—')->searchable(),
                TruncatedTextColumn::make('sku')->label('SKU')->extraCellAttributes(['data-label' => 'SKU'])->placeholder('—')->searchable(),
                TextColumn::make('quantity_before')->label('Tồn trước')->extraCellAttributes(['data-label' => 'Tồn trước'])->numeric()->placeholder('Chưa cập nhật'),
                TextColumn::make('quantity_after')->label('Tồn sau')->extraCellAttributes(['data-label' => 'Tồn sau'])->numeric()->placeholder('Chưa cập nhật'),
                TruncatedTextColumn::make('reason')->label('Lý do')->extraCellAttributes(['data-label' => 'Lý do'])->searchable(),
                TruncatedTextColumn::make('actor_name')->label('Người thao tác')->extraCellAttributes(['data-label' => 'Người thao tác'])->searchable(),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Chưa có điều chỉnh tồn kho');
    }
}
