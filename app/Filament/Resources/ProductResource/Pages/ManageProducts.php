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
            Action::make('stockHistory')->label('Lịch sử điều chỉnh tồn kho')
                ->icon(Heroicon::OutlinedClock)->color('gray')->url(ProductResource::getUrl('stock-history')),
            Action::make('exportCsv')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function getTabs(): array
    {
        $counts = Product::query()->toBase()->selectRaw(
            'COUNT(*) AS total,
            COUNT(*) FILTER (WHERE is_published) AS published,
            COUNT(*) FILTER (WHERE NOT is_published) AS draft,
            COUNT(*) FILTER (WHERE is_featured) AS featured'
        )->selectSub(Product::query()->outOfStock()->toBase()->selectRaw('COUNT(*)'), 'out_of_stock')->first();

        return [
            'all' => Tab::make('Tất cả')
                ->badge($counts->total),
            'published' => Tab::make('Đang hiển thị')
                ->badge($counts->published)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_published', true)),
            'draft' => Tab::make('Bản nháp')
                ->badge($counts->draft)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_published', false)),
            'featured' => Tab::make('Nổi bật')
                ->badge($counts->featured)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_featured', true)),
            'out_of_stock' => Tab::make('Hết hàng')
                ->badge($counts->out_of_stock)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->outOfStock()),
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
