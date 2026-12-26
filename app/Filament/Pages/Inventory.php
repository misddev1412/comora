<?php

namespace App\Filament\Pages;

use App\Filament\ActionIcons;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\Support\NavigationBadgeCounts;
use App\Filament\Support\TableDefaults;
use App\Filament\Tables\TruncatedTextColumn;
use App\Inventory\AdjustStock;
use App\Inventory\StockItem;
use App\Inventory\StockSheet;
use App\Models\Category;
use App\Models\User;
use App\Storefront\Storefront;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class Inventory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Tồn kho';

    protected static ?string $slug = 'inventory';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.inventory';

    public static function canAccess(): bool
    {
        return ProductResource::canViewAny();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('stockHistory')->label('Lịch sử')->icon(ActionIcons::HISTORY)
                ->color('gray')->outlined()->url(ProductResource::getUrl('stock-history')),
            Action::make('exportStock')->label('Xuất Excel')->icon(Heroicon::OutlinedArrowDownTray)
                ->color('success')
                ->tooltip('Xuất các mặt hàng đang hiện theo bộ lọc và tìm kiếm')
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn (): StreamedResponse => $this->exportStock()),
            Action::make('importStock')->label('Nhập Excel')->icon(Heroicon::OutlinedArrowUpTray)
                ->color('info')
                ->authorize(fn (): bool => static::canAccess())
                ->modalDescription('Xuất Excel, điền số lượng thực tế vào cột “Tồn mới”, lưu file rồi chọn ở đây. Dòng để trống giữ nguyên tồn kho.')
                ->schema([
                    FileUpload::make('file')->label('File Excel (.xlsx, tối đa 5 MB)')->required()->storeFiles(false)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(5120),
                ])
                ->modalSubmitActionLabel('Nhập tồn kho')
                ->action(fn (array $data) => $this->importStock($data['file'])),
        ];
    }

    public function table(Table $table): Table
    {
        $threshold = NavigationBadgeCounts::lowStockThreshold();

        $table = $table->extraAttributes(['class' => 'inventory-table'])
            ->stackedOnMobile()
            ->query(StockItem::query()->with('product.category'))
            // A click anywhere on the row, including the photo, opens the product details.
            ->recordAction('viewProduct')
            ->columns([
                ImageColumn::make('image')->label('Ảnh')->grow(false)
                    ->state(fn (StockItem $record): string => self::imageUrl($record))
                    ->imageSize(48)
                    ->extraImgAttributes(['alt' => '', 'loading' => 'lazy', 'style' => 'border-radius: .5rem; object-fit: contain']),
                TruncatedTextColumn::make('product_name')->label('Mặt hàng')
                    ->searchable(['product_name', 'variant_name', 'sku'])->sortable()
                    ->description(fn (StockItem $record): ?string => $record->product->category?->name, position: 'above')
                    ->description(fn (StockItem $record): ?string => collect([
                        $record->variant_name,
                        filled($record->sku) ? 'SKU · '.$record->sku : null,
                    ])->filter()->implode(' · ') ?: null),
                // Text input without steps: any whole number can be typed straight in.
                TextInputColumn::make('stock_quantity')->label('Tồn kho')->sortable()->grow(false)
                    ->extraAttributes(['style' => 'min-width: 0; width: 7rem'])
                    ->placeholder('Nhập số')->inputMode('numeric')
                    ->extraInputAttributes(fn (StockItem $record): array => [
                        'aria-label' => 'Tồn kho · '.self::itemName($record), 'autocomplete' => 'off', 'style' => 'text-align: end',
                    ])
                    ->authorize(fn (): bool => static::canAccess())
                    ->rules(['required', 'integer', 'min:0', 'max:'.AdjustStock::MAX_QUANTITY])
                    ->validationAttribute('tồn kho')
                    ->updateStateUsing(fn (StockItem $record, mixed $state): int|array => $this->setQuantity($record, (int) $state)),
                TextColumn::make('status')->label('Tình trạng')->badge()->grow(false)
                    ->state(fn (StockItem $record): string => $record->status($threshold))
                    ->formatStateUsing(fn (string $state): string => StockItem::STATUSES[$state])
                    ->color(fn (string $state): string => match ($state) {
                        'in_stock' => 'success',
                        'low' => 'warning',
                        'out' => 'danger',
                        default => 'gray',
                    }),
                ToggleColumn::make('product.show_stock')->label('Khách thấy')->grow(false)
                    ->tooltip('Cho khách thấy tồn kho. Áp dụng cho cả sản phẩm, gồm mọi biến thể.')
                    ->authorize(fn (): bool => static::canAccess())
                    ->updateStateUsing(function (StockItem $record, bool $state): bool {
                        $record->product->update(['show_stock' => $state]);

                        return $state;
                    }),
            ])
            ->searchPlaceholder('Tìm tên hoặc SKU')
            ->filters([
                SelectFilter::make('category')->label('Danh mục')->searchable()
                    ->options(fn (): array => self::categoryOptions())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('product', fn (Builder $products): Builder => $products->whereIn('category_id', self::categoryWithChildren((int) $data['value'])))
                        : $query),
                SelectFilter::make('status')->label('Tình trạng')->options(StockItem::STATUSES)
                    ->query(fn (Builder $query, array $data): Builder => $query->status((string) ($data['value'] ?? ''), $threshold)),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->deferFilters(false)
            ->recordActions(TableDefaults::rowActions([], [
                $this->movementAction('receive', Heroicon::OutlinedPlus),
                $this->movementAction('issue', Heroicon::OutlinedMinus),
                $this->countAction(),
                $this->viewProductAction(),
            ]))
            ->defaultSort('product_name');

        return TableDefaults::emptyState(
            $table,
            'Chưa có mặt hàng',
            'Sản phẩm và biến thể sẽ xuất hiện ở đây. Nếu đang tìm kiếm hoặc lọc, hãy thử bỏ bớt điều kiện.',
            Heroicon::OutlinedArchiveBox,
        );
    }

    protected function getViewData(): array
    {
        $threshold = NavigationBadgeCounts::lowStockThreshold();
        $counts = StockItem::query()->toBase()->selectRaw('
            COUNT(*) FILTER (WHERE stock_quantity > ?) AS in_stock,
            COUNT(*) FILTER (WHERE stock_quantity > 0 AND stock_quantity <= ?) AS low,
            COUNT(*) FILTER (WHERE stock_quantity = 0) AS "out",
            COUNT(*) FILTER (WHERE stock_quantity IS NULL) AS untracked
        ', [$threshold, $threshold])->first();

        return ['totals' => collect(StockItem::STATUSES)->mapWithKeys(fn (string $label, string $status): array => [
            $status === 'low' ? $label.' (≤ '.$threshold.')' : $label => number_format((int) $counts->{$status}, 0, ',', '.'),
        ])->all()];
    }

    private function viewProductAction(): Action
    {
        return Action::make('viewProduct')->label('Xem sản phẩm')->icon(ActionIcons::VIEW)->color('gray')
            ->modalHeading(fn (StockItem $record): string => self::itemName($record))
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    ImageEntry::make('image')->hiddenLabel()
                        ->state(fn (StockItem $record): string => self::imageUrl($record))
                        ->imageHeight(240)
                        ->extraImgAttributes(fn (StockItem $record): array => [
                            'alt' => $record->product_name,
                            'style' => 'max-width: 100%; border-radius: .5rem; object-fit: contain',
                        ]),
                    Grid::make(2)->schema([
                        TextEntry::make('stock_quantity')->label('Tồn kho')
                            ->state(fn (StockItem $record): string => self::quantity($record->stock_quantity)),
                        TextEntry::make('price')->label('Giá')
                            ->state(fn (StockItem $record): string => $record->variant?->priceLabel() ?? $record->product->priceLabel()),
                        TextEntry::make('sku')->label('SKU')->placeholder('—'),
                        TextEntry::make('published')->label('Trạng thái')
                            ->state(fn (StockItem $record): string => $record->product->is_published ? 'Đang bán' : 'Bản nháp'),
                        TextEntry::make('category')->label('Danh mục')->placeholder('—')
                            ->state(fn (StockItem $record): ?string => $record->product->category?->name),
                        TextEntry::make('brand')->label('Thương hiệu')->placeholder('—')
                            ->state(fn (StockItem $record): ?string => $record->product->brand?->name),
                    ]),
                ]),
                TextEntry::make('summary')->label('Mô tả ngắn')
                    ->state(fn (StockItem $record): ?string => $record->product->summary)
                    ->visible(fn (StockItem $record): bool => filled($record->product->summary)),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Đóng')
            ->extraModalFooterActions([
                Action::make('editProduct')->label('Sửa sản phẩm')->icon(ActionIcons::EDIT)
                    ->url(fn (StockItem $record): string => ProductResource::getUrl('edit', ['record' => $record->product_id])),
            ]);
    }

    private function movementAction(string $direction, Heroicon $icon): Action
    {
        $label = AdjustStock::MOVEMENTS[$direction];

        return Action::make($direction)->label($label)->icon($icon)->color('gray')
            // An unknown quantity has to be counted before it can go up or down.
            ->visible(fn (StockItem $record): bool => $direction === 'receive'
                ? $record->stock_quantity !== null
                : $record->stock_quantity > 0)
            ->modalHeading(fn (StockItem $record): string => $label.': '.self::itemName($record))
            ->modalDescription(fn (StockItem $record): string => 'Tồn kho hiện tại: '.self::quantity($record->stock_quantity))
            ->schema([
                TextInput::make('quantity')->label('Số lượng '.($direction === 'receive' ? 'nhập' : 'xuất'))
                    ->required()->integer()->minValue(1)->maxValue(AdjustStock::MAX_QUANTITY),
                Textarea::make('note')->label('Ghi chú')->maxLength(AdjustStock::MAX_NOTE_LENGTH)->rows(2),
            ])
            ->modalSubmitActionLabel($label)
            ->action(fn (StockItem $record, array $data) => $this->save(
                fn (AdjustStock $stock, User $actor) => $stock->move($record->product, $direction, $data + ['variant_id' => $record->variant_id], $actor),
            ))
            ->successNotificationTitle('Đã '.mb_strtolower($label));
    }

    private function countAction(): Action
    {
        return Action::make('count')->label('Kiểm kê')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
            ->modalHeading(fn (StockItem $record): string => 'Kiểm kê: '.self::itemName($record))
            ->modalDescription(fn (StockItem $record): string => 'Tồn kho hiện tại: '.self::quantity($record->stock_quantity))
            ->schema([
                TextInput::make('quantity')->label('Số lượng thực tế')->required()->integer()
                    ->minValue(0)->maxValue(AdjustStock::MAX_QUANTITY),
                Textarea::make('reason')->label('Lý do')->default('Kiểm kê')->required()->maxLength(500)->rows(2),
            ])
            ->modalSubmitActionLabel('Lưu kiểm kê')
            ->action(fn (StockItem $record, array $data) => $this->save(
                fn (AdjustStock $stock, User $actor) => $stock->adjust($record->product, $data + ['variant_id' => $record->variant_id], $actor),
            ))
            ->successNotificationTitle('Đã lưu kiểm kê');
    }

    private function exportStock(): StreamedResponse
    {
        $items = $this->getFilteredSortedTableQuery()->get();

        return response()->streamDownload(
            fn () => app(StockSheet::class)->write($items, 'php://output'),
            'ton-kho-'.now('Asia/Ho_Chi_Minh')->format('Ymd-His').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function importStock(TemporaryUploadedFile $file): void
    {
        // Excel files are read by path, which a remote upload disk does not have.
        $path = tempnam(sys_get_temp_dir(), 'stock');

        try {
            file_put_contents($path, $file->readStream());
            $changed = 0;
            $this->save(function (AdjustStock $stock, User $actor) use ($path, $file, &$changed): void {
                $changed = app(StockSheet::class)->import($path, 'Nhập từ Excel: '.mb_substr($file->getClientOriginalName(), 0, 200), $actor);
            });
        } finally {
            unlink($path);
        }

        Notification::make()->title($changed > 0 ? "Đã cập nhật tồn kho của {$changed} mặt hàng" : 'Không có tồn kho nào thay đổi')->success()->send();
    }

    /** @return int|array{error: string} */
    private function setQuantity(StockItem $record, int $quantity): int|array
    {
        if ($record->stock_quantity === $quantity) {
            return $quantity;
        }

        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);

        try {
            app(AdjustStock::class)->adjust($record->product, [
                'variant_id' => $record->variant_id, 'quantity' => $quantity, 'reason' => 'Sửa trực tiếp trên bảng tồn kho',
            ], $actor);
        } catch (ValidationException $exception) {
            return ['error' => $exception->getMessage()];
        }

        Notification::make()->title('Đã lưu tồn kho: '.self::quantity($quantity))->body(self::itemName($record))->success()->send();

        return $quantity;
    }

    /** Run a stock change and show its validation messages on the open modal's fields. */
    private function save(Closure $change): void
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);

        try {
            $change(app(AdjustStock::class), $actor);
        } catch (ValidationException $exception) {
            $path = $this->getSchema($this->getMountedActionSchemaName())->getStatePath();
            // The item is fixed by the row, so a variant error belongs to the only shared field.
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(
                fn (array $messages, string $field): array => [$path.'.'.($field === 'variant_id' ? 'quantity' : $field) => $messages],
            )->all());
        }
    }

    /** @return array<int, string> */
    private static function categoryOptions(): array
    {
        return Category::query()->with('parent')->get()->mapWithKeys(fn (Category $category): array => [
            $category->id => $category->parent ? $category->parent->name.' › '.$category->name : $category->name,
        ])->sort()->all();
    }

    /** @return list<int> */
    private static function categoryWithChildren(int $id): array
    {
        return [$id, ...Category::query()->where('parent_id', $id)->pluck('id')->all()];
    }

    private static function imageUrl(StockItem $record): string
    {
        return $record->product->imageUrl() ?? app(Storefront::class)->productFallbackUrl();
    }

    private static function itemName(StockItem $record): string
    {
        return collect([$record->product_name, $record->variant_name])->filter()->implode(' · ');
    }

    private static function quantity(?int $quantity): string
    {
        return $quantity === null ? 'Chưa kiểm kê' : number_format($quantity, 0, ',', '.');
    }
}
