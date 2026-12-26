<?php

namespace App\Filament\Resources\ProductResource\Schemas;

use App\Filament\ActionIcons;
use App\Filament\Forms\EditorialField;
use App\Filament\Forms\ProductCompatibilityField;
use App\Filament\Forms\ProductMediaField;
use App\Filament\Forms\ProductVariants;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Các mục của sản phẩm')
                ->vertical()
                ->scrollable()
                ->contained(false)
                ->columnSpanFull()
                ->extraAttributes(['class' => 'product-editor-tabs'])
                ->persistTabInQueryString()
                ->tabs([
                    Tab::make('Thông tin chung')->key('general', isInheritable: false)->icon(Heroicon::OutlinedCube)->schema([
                        Section::make('Thông tin sản phẩm')->columns(['sm' => 2])->schema([
                            TextInput::make('name')->label('Tên sản phẩm')->required()->maxLength(255)->columnSpanFull()
                                ->live(onBlur: true, condition: fn (string $operation): bool => $operation === 'create')
                                ->afterStateUpdated(function (Component $livewire, Get $get, Set $set, ?string $state): void {
                                    if ($livewire instanceof CreateProduct && $livewire->usesGeneratedSlug($get('slug'))) {
                                        $set('slug', $livewire->generateSlug($state));
                                    }
                                }),
                            TextInput::make('sku')->label('Mã sản phẩm (SKU)')->maxLength(255)->unique(ignoreRecord: true),
                            TextInput::make('slug')->label('Đường dẫn')->required()->maxLength(255)
                                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)
                                ->helperText(fn (string $operation): ?string => $operation === 'create'
                                    ? 'Tự tạo từ tên sản phẩm. Bạn có thể chỉnh lại trước khi lưu.'
                                    : null),
                            Select::make('category_id')->label('Danh mục chính')
                                ->relationship('category', 'name', fn (Builder $query, ?string $search = null) => $query
                                    ->withCount('products')
                                    ->when($search === null, fn (Builder $query) => $query->orderByDesc('products_count'))
                                    ->orderBy('name')->orderBy('id'))
                                ->getOptionLabelFromRecordUsing(fn (Category $record): string => sprintf(
                                    '<span class="category-option-name">%s</span> <span class="category-option-count">%d<span class="sr-only"> sản phẩm</span></span>',
                                    e($record->name),
                                    $record->products_count,
                                ))
                                ->allowHtml()
                                ->searchable(['name'])->preload()->optionsLimit(5)->required(),
                            Select::make('brand_id')->label('Thương hiệu')->relationship('brand', 'name', fn (Builder $query) => $query->where('is_partner', false))->searchable(),
                        ]),
                        Section::make('Hiển thị trên cửa hàng')->columns(['sm' => 2])->schema([
                            Toggle::make('is_published')->label('Hiển thị trên website')->inline(false)
                                ->helperText('Tắt để lưu sản phẩm dưới dạng bản nháp.'),
                            Toggle::make('is_featured')->label('Nổi bật ở trang chủ')->inline(false),
                            Toggle::make('show_stock')->label('Hiển thị tồn kho trên cửa hàng')->inline(false)
                                ->helperText('Tắt để khách không thấy số lượng hoặc tình trạng tồn kho của sản phẩm.'),
                        ]),
                    ]),
                    Tab::make('Giá và biến thể')->key('pricing-variants', isInheritable: false)->icon(Heroicon::OutlinedTag)->schema([
                        Textarea::make('stock_reason')->label('Lý do điều chỉnh tồn kho')
                            ->helperText('Bắt buộc khi thay đổi tồn kho sản phẩm hoặc biến thể.')
                            ->visibleOn('edit')->dehydrated(false)->maxLength(500)->rows(2),
                        Section::make('Biến thể')->schema(ProductVariants::fields()),
                        Section::make('Giá và tồn kho sản phẩm đơn')
                            ->description(fn (Get $get): ?string => $get('variants_enabled') ? 'Đang sử dụng giá và tồn kho của từng biến thể.' : null)
                            ->disabled(fn (Get $get): bool => (bool) $get('variants_enabled'))
                            ->columns(['sm' => 3])->schema([
                                TextInput::make('price_vnd')->label('Giá (VND)')->integer()->minValue(0)->maxValue(999999999999)
                                    ->helperText('Để trống để hiển thị “Liên hệ báo giá”.'),
                                TextInput::make('compare_at_price_vnd')->label('Giá niêm yết (VND)')->integer()->minValue(0)->maxValue(999999999999),
                                TextInput::make('stock_quantity')->label('Tồn kho')->integer()->minValue(0)->maxValue(2147483647),
                            ]),
                    ]),
                    Tab::make('Hình ảnh và video')->key('media', isInheritable: false)->icon(Heroicon::OutlinedPhoto)->schema([
                        Section::make('Hình ảnh và video')->schema(ProductMediaField::fields()),
                    ]),
                    Tab::make('Nội dung và SEO')->key('content-seo', isInheritable: false)->icon(Heroicon::OutlinedDocumentText)->schema([
                        Section::make('Nội dung sản phẩm')->schema([
                            Textarea::make('summary')->label('Tóm tắt sản phẩm')->rows(3)->maxLength(500),
                            EditorialField::make('description_html', mediaDirectory: 'products')->label('Nội dung chi tiết'),
                        ]),
                        Section::make('Thông số kỹ thuật')->schema([
                            KeyValue::make('specifications')
                                ->label('Thông số kỹ thuật')->hiddenLabel()
                                ->keyLabel('Thông số')->keyPlaceholder('VD: Chất liệu')
                                ->valueLabel('Giá trị')->valuePlaceholder('VD: Thép')
                                ->addActionLabel('Thêm dòng')
                                ->addAction(fn (Action $action): Action => $action->button()->outlined()->icon(ActionIcons::ADD))
                                ->deleteActionLabel('Xóa dòng')
                                ->extraAlpineAttributes([
                                    'x-on:click' => <<<'JS'
                                        if ($event.target.closest('.fi-fo-key-value-add-action-ctn button')) {
                                            $nextTick(() => $el.querySelector('tbody tr:last-child input')?.focus())
                                        }
                                        JS,
                                    'x-on:focusout' => 'if ($event.target.matches(\'input\')) updateState()',
                                ])
                                ->extraAttributes(['class' => 'product-specifications']),
                        ]),
                        Section::make('Thông tin tìm kiếm (SEO)')->schema([
                            TextInput::make('seo_title')->label('Tiêu đề SEO')->maxLength(255),
                            Textarea::make('seo_description')->label('Mô tả SEO')->rows(3)->maxLength(500),
                        ]),
                    ]),
                    Tab::make('Model tương thích')->key('compatibility', isInheritable: false)->icon(Heroicon::OutlinedRectangleGroup)->schema([
                        Section::make('Model tương thích')->schema([
                            ProductCompatibilityField::make(),
                        ]),
                    ]),
                ]),
        ]);
    }
}
