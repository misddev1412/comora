<?php

namespace App\Filament\Resources;

use App\Filament\ActionIcons;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Filament\Resources\ProductResource\Pages\ViewStockHistory;
use App\Filament\Resources\ProductResource\Schemas\ProductForm;
use App\Filament\Resources\Support\NavigationBadgeCounts;
use App\Filament\Support\TableDefaults;
use App\Filament\Tables\TruncatedTextColumn;
use App\Inventory\AdjustStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Storefront\Storefront;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'Sản phẩm';

    protected static ?string $pluralModelLabel = 'Sản phẩm';

    protected static ?string $navigationLabel = 'Sản phẩm';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    protected static int $globalSearchResultsLimit = 8;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->select(['id', 'category_id', 'name', 'slug', 'sku', 'price_vnd', 'stock_quantity', 'variants_enabled', 'is_published'])
            ->with('category:id,name')
            ->orderByDesc('is_published')
            ->orderBy('name');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([
            'SKU' => $record->sku,
            'Danh mục' => $record->category?->name,
            'Giá' => $record->priceLabel(),
            'Tồn kho' => $record->variants_enabled ? null : match (true) {
                $record->stock_quantity === null => 'Chưa cập nhật',
                $record->stock_quantity === 0 => 'Hết hàng',
                default => number_format($record->stock_quantity, 0, ',', '.'),
            },
            'Trạng thái' => $record->is_published ? null : 'Bản nháp',
        ], filled(...));
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $count = NavigationBadgeCounts::get('low_stock_products');

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return static::getNavigationBadge() === null
            ? null
            : 'Sản phẩm sắp hết hàng (tồn kho ≤ '.NavigationBadgeCounts::lowStockThreshold().')';
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'admin-fit-table product-list-table'])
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
                TruncatedTextColumn::make('name')->label('Sản phẩm')->searchable(['name', 'sku'])->sortable()
                    ->description(fn (Product $record) => $record->sku === null ? null : 'SKU · '.$record->sku),
                TruncatedTextColumn::make('category.name')->label('Danh mục')->sortable(),
                TruncatedTextColumn::make('brand.name')->label('Thương hiệu')->placeholder('—')->sortable()->toggleable(),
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
                IconColumn::make('is_featured')->label('Nổi bật')->boolean()->toggleable(),
                TextColumn::make('is_published')->label('Trạng thái')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Đang hiển thị' : 'Bản nháp')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                TableDefaults::dateTime('created_at', 'Ngày đăng')->sortable()->visibleFrom('lg')->toggleable(),
                TextColumn::make('updated_at')->label('Cập nhật')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->label('Danh mục')->relationship('category', 'name'),
                SelectFilter::make('brand')->label('Thương hiệu')->relationship('brand', 'name'),
                TernaryFilter::make('is_published')->label('Hiển thị'),
                TernaryFilter::make('is_featured')->label('Nổi bật'),
                TernaryFilter::make('variants_enabled')->label('Dùng biến thể'),
                SelectFilter::make('stock_status')->label('Tình trạng kho')->options([
                    'in_stock' => 'Còn hàng',
                    'out_of_stock' => 'Hết hàng',
                    'untracked' => 'Chưa cập nhật',
                ])->query(function (Builder $query, array $data): Builder {
                    return match ($data['value'] ?? null) {
                        'in_stock' => $query->inStock(),
                        'out_of_stock' => $query->outOfStock(),
                        'untracked' => $query->stockNeedsConfirmation(),
                        default => $query,
                    };
                }),
                SelectFilter::make('price_type')->label('Loại giá')->options([
                    'priced' => 'Có giá bán',
                    'contact' => 'Giá liên hệ',
                ])->query(function (Builder $query, array $data): Builder {
                    return match ($data['value'] ?? null) {
                        'priced' => $query->whereNotNull('price_vnd')->where('price_vnd', '>', 0),
                        'contact' => $query->where(fn (Builder $q) => $q->whereNull('price_vnd')->orWhere('price_vnd', '<=', 0)),
                        default => $query,
                    };
                }),
            ])
            ->recordActions([
                EditAction::make()->label('Chỉnh sửa'),
                Action::make('quickEdit')
                    ->label('Sửa nhanh')
                    ->icon(ActionIcons::QUICK_EDIT)
                    ->authorize('update')
                    ->modalHeading(fn (Product $record): string => 'Sửa nhanh · '.$record->name)
                    ->modalSubmitActionLabel('Lưu sản phẩm')
                    ->fillForm(fn (Product $record): array => $record->only(['name', 'sku', 'price_vnd']))
                    ->schema([
                        TextInput::make('name')->label('Tên sản phẩm')->required()->maxLength(255),
                        TextInput::make('sku')->label('Mã sản phẩm (SKU)')->maxLength(255)->unique(ignoreRecord: true),
                        TextInput::make('price_vnd')->label('Giá (VND)')->integer()->minValue(0)->maxValue(999999999999)
                            ->visible(fn (Product $record): bool => ! $record->variants_enabled),
                    ])
                    ->action(fn (Product $record, array $data): bool => $record->update($data))
                    ->successNotificationTitle('Đã lưu sản phẩm'),
                static::adjustStockAction(),
                Action::make('storefront')
                    ->label('Xem cửa hàng')
                    ->icon(Heroicon::OutlinedArrowUpRight)
                    ->color('gray')
                    ->url(fn (Product $record): string => rtrim((string) config('app.storefront_url'), '/').'/san-pham/'.$record->slug, shouldOpenInNewTab: true),
                ReplicateAction::make('replicate')
                    ->label('Nhân bản')
                    ->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->color('gray')
                    ->excludeAttributes(['variants_count', 'available_variants_count', 'unconfirmed_variants_count', 'inventory_quantity'])
                    ->beforeReplicaSaved(function (Product $replica, Product $record): void {
                        $replica->name = $record->name.' (Bản sao)';
                        $replica->slug = self::uniqueReplicaSlug($record->slug);
                        $replica->sku = filled($record->sku) ? self::uniqueReplicaSku($record->sku) : null;
                        $replica->is_published = false;
                    })
                    ->afterReplicaSaved(function (Product $replica, Product $record): void {
                        $modelIds = $record->forkliftModels()->pluck('forklift_models.id')->all();
                        if ($modelIds !== []) {
                            $replica->forkliftModels()->sync($modelIds);
                        }

                        foreach ($record->variants()->get() as $variant) {
                            $replica->variants()->create([
                                'name' => $variant->name,
                                'sku' => filled($variant->sku) ? $variant->sku.'-COPY-'.strtoupper(Str::random(4)) : null,
                                'price_vnd' => $variant->price_vnd,
                                'stock_quantity' => $variant->stock_quantity,
                                'sort_order' => $variant->sort_order,
                            ]);
                        }
                    })
                    ->successNotificationTitle('Đã nhân bản sản phẩm ở trạng thái Bản nháp'),
                DeleteAction::make()->label('Xóa'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')
                        ->label('Xuất bản')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('success')
                        ->action(function (Collection $records): void {
                            $records->each->update(['is_published' => true]);
                            Notification::make()->title('Đã xuất bản '.$records->count().' sản phẩm')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('unpublish')
                        ->label('Chuyển về nháp')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('gray')
                        ->action(function (Collection $records): void {
                            $records->each->update(['is_published' => false]);
                            Notification::make()->title('Đã chuyển '.$records->count().' sản phẩm về bản nháp')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('changeCategory')
                        ->label('Đổi danh mục')
                        ->icon(Heroicon::OutlinedRectangleGroup)
                        ->schema([
                            Select::make('category_id')
                                ->label('Danh mục mới')
                                ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $records->each->update(['category_id' => $data['category_id']]);
                            Notification::make()->title('Đã chuyển danh mục cho '.$records->count().' sản phẩm')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label('Xóa đã chọn'),
                ]),
            ])
            ->defaultSort('id', 'desc');
    }

    private static function adjustStockAction(): Action
    {
        return Action::make('adjustStock')
            ->label('Điều chỉnh tồn kho')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->authorize('update')
            ->modalHeading(fn (Product $record): string => 'Điều chỉnh tồn kho · '.$record->name)
            ->schema([
                Select::make('variant_id')->label('Biến thể')->live()
                    ->options(fn (Product $record): array => $record->variants()->get()->mapWithKeys(
                        fn (ProductVariant $variant): array => [$variant->id => filled($variant->sku)
                            ? $variant->name.' · '.$variant->sku
                            : $variant->name],
                    )->all())
                    ->visible(fn (Product $record): bool => $record->variants_enabled)
                    ->required(),
                TextEntry::make('current_stock')->label('Tồn kho hiện tại')
                    ->visible(fn (Product $record, Get $get): bool => ! $record->variants_enabled || filled($get('variant_id')))
                    ->state(function (Product $record, Get $get): string {
                        $id = filter_var($get('variant_id'), FILTER_VALIDATE_INT);
                        $quantity = $record->variants_enabled
                            ? ($id === false ? null : $record->variants()->whereKey($id)->value('stock_quantity'))
                            : $record->stock_quantity;

                        return $quantity === null ? 'Chưa cập nhật' : number_format((int) $quantity, 0, ',', '.');
                    }),
                TextInput::make('quantity')->label('Tồn kho sau điều chỉnh')->required()->integer()
                    ->minValue(0)->maxValue(AdjustStock::MAX_QUANTITY),
                Textarea::make('reason')->label('Lý do điều chỉnh')->required()->maxLength(500)->rows(3),
            ])
            ->modalSubmitActionLabel('Lưu điều chỉnh')
            ->action(function (Product $record, array $data, ManageProducts $livewire, AdjustStock $inventory): void {
                $actor = Filament::auth()->user();
                abort_unless($actor instanceof User, 403);

                try {
                    $inventory->adjust($record, $data, $actor);
                } catch (ValidationException $exception) {
                    $path = $livewire->getSchema($livewire->getMountedActionSchemaName())->getStatePath();
                    $errors = [];
                    foreach ($exception->errors() as $field => $messages) {
                        $errors[$path.'.'.$field] = $messages;
                    }

                    throw ValidationException::withMessages($errors);
                }
            })
            ->successNotificationTitle('Đã điều chỉnh tồn kho');
    }

    public static function uniqueReplicaSlug(string $baseSlug): string
    {
        $base = Str::limit($baseSlug, 220, '');

        do {
            $candidate = $base.'-copy-'.strtolower(Str::random(5));
        } while (Product::where('slug', $candidate)->exists());

        return $candidate;
    }

    public static function uniqueReplicaSku(string $baseSku): string
    {
        $base = Str::limit($baseSku, 80, '');

        do {
            $candidate = $base.'-COPY-'.strtoupper(Str::random(4));
        } while (Product::where('sku', $candidate)->exists());

        return $candidate;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'stock-history' => ViewStockHistory::route('/stock-history'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
