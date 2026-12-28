<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\ActionIcons;
use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\ProductResource;
use App\Import\ProductSheet;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageProducts extends ListRecords
{
    use LinksTablePageSize;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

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
            Action::make('importProducts')->label('Nhập Excel')
                ->icon(ActionIcons::IMPORT)->color('gray')
                ->tooltip('Thêm nhiều sản phẩm từ file Excel')
                ->authorize(fn (): bool => ProductResource::canCreate())
                ->modalHeading('Nhập sản phẩm từ Excel')
                ->modalDescription('Tải file mẫu, điền mỗi sản phẩm một dòng rồi chọn file ở đây. Ảnh có thể chèn thẳng vào ô hoặc dán link. Các dòng [Mẫu] trong file không được nhập. Nếu có dòng lỗi, không sản phẩm nào được tạo.')
                ->schema([
                    FileUpload::make('file')->label('File Excel (.xlsx, tối đa 9 MB)')->required()->storeFiles(false)
                        ->acceptedFileTypes([self::XLSX])->maxSize(9216)
                        ->showAllValidationMessages()
                        ->helperText('Tối đa '.ProductSheet::MAX_ROWS.' sản phẩm và '.ProductSheet::MAX_IMAGES.' ảnh mỗi file. File quá nặng: dùng Nén ảnh (Compress Pictures) trong Excel hoặc chia nhỏ.')
                        ->hintAction(Action::make('downloadTemplate')->label('Tải file mẫu')->icon(ActionIcons::DOWNLOAD)
                            ->action(fn (): StreamedResponse => response()->streamDownload(
                                fn () => app(ProductSheet::class)->writeTemplate('php://output'),
                                'mau-nhap-san-pham.xlsx',
                                ['Content-Type' => self::XLSX],
                            ))),
                ])
                ->modalSubmitActionLabel('Nhập sản phẩm')
                ->action(fn (array $data) => $this->importProducts($data['file'])),
        ];
    }

    public function getTabs(): array
    {
        // Counted when the page renders: tabs are built before an action such as an import runs.
        $counts = null;
        $count = function (string $key) use (&$counts): int {
            $counts ??= Product::query()->toBase()->selectRaw(
                'COUNT(*) AS total,
                COUNT(*) FILTER (WHERE is_published) AS published,
                COUNT(*) FILTER (WHERE NOT is_published) AS draft,
                COUNT(*) FILTER (WHERE is_featured) AS featured'
            )->selectSub(Product::query()->outOfStock()->toBase()->selectRaw('COUNT(*)'), 'out_of_stock')->first();

            return $counts->{$key};
        };

        return [
            'all' => Tab::make('Tất cả')
                ->badge(fn (): int => $count('total')),
            'published' => Tab::make('Đang hiển thị')
                ->badge(fn (): int => $count('published'))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_published', true)),
            'draft' => Tab::make('Bản nháp')
                ->badge(fn (): int => $count('draft'))
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_published', false)),
            'featured' => Tab::make('Nổi bật')
                ->badge(fn (): int => $count('featured'))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_featured', true)),
            'out_of_stock' => Tab::make('Hết hàng')
                ->badge(fn (): int => $count('out_of_stock'))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->outOfStock()),
        ];
    }

    private function importProducts(TemporaryUploadedFile $file): void
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        // Excel files are read by path, which a remote upload disk does not have.
        $path = tempnam(sys_get_temp_dir(), 'products');

        try {
            file_put_contents($path, $file->readStream());
            $created = app(ProductSheet::class)->import($path, $actor);
        } catch (ValidationException $exception) {
            $statePath = $this->getSchema($this->getMountedActionSchemaName())->getStatePath();

            throw ValidationException::withMessages([$statePath.'.file' => $exception->errors()['file']]);
        } finally {
            unlink($path);
        }

        Notification::make()->title("Đã thêm {$created} sản phẩm")->success()->send();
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
