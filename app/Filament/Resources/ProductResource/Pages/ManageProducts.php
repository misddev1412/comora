<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageProducts extends ListRecords
{
    use LinksTablePageSize;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Sản phẩm';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Thêm sản phẩm'),
            Action::make('exportCsv')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function getTabs(): array
    {
        $outOfStockScope = fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $s) => $s->where('variants_enabled', false)->where('stock_quantity', 0))
            ->orWhere(fn (Builder $v) => $v->where('variants_enabled', true)->whereDoesntHave('variants', fn (Builder $vq) => $vq->where('stock_quantity', '>', 0))));

        return [
            'all' => Tab::make('Tất cả')
                ->badge(Product::count()),
            'published' => Tab::make('Đang hiển thị')
                ->badge(Product::where('is_published', true)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_published', true)),
            'draft' => Tab::make('Bản nháp')
                ->badge(Product::where('is_published', false)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_published', false)),
            'featured' => Tab::make('Nổi bật')
                ->badge(Product::where('is_featured', true)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_featured', true)),
            'out_of_stock' => Tab::make('Hết hàng')
                ->badge(Product::query()->tap($outOfStockScope)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing($outOfStockScope),
        ];
    }

    protected function exportCsv(): StreamedResponse
    {
        $records = Product::query()->with(['category', 'brand'])->latest('id')->get();

        return response()->streamDownload(function () use ($records): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Tên sản phẩm', 'SKU', 'Danh mục', 'Thương hiệu', 'Giá (VND)', 'Tồn kho', 'Nổi bật', 'Hiển thị']);

            foreach ($records as $product) {
                fputcsv($handle, [
                    $product->id,
                    $product->name,
                    $product->sku,
                    $product->category?->name,
                    $product->brand?->name,
                    $product->price_vnd,
                    $product->stock_quantity,
                    $product->is_featured ? 'Có' : 'Không',
                    $product->is_published ? 'Đang hiển thị' : 'Bản nháp',
                ]);
            }

            fclose($handle);
        }, 'san-pham-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
