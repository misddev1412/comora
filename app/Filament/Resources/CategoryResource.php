<?php

namespace App\Filament\Resources;

use App\Filament\Forms\EditorialField;
use App\Filament\Forms\ImageField;
use App\Filament\Forms\MenuIconPicker;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Media\ImageSize;
use App\Models\Category;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Component;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'Danh mục';

    protected static ?string $pluralModelLabel = 'Danh mục';

    protected static ?string $navigationLabel = 'Danh mục';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?int $navigationSort = 2;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'slug'];
    }

    public static function deleteBlockedReason(Category $category): ?string
    {
        if ($category->children()->exists()) {
            return 'Không thể xóa danh mục đang có danh mục con. Hãy chuyển hoặc xóa các danh mục con trước.';
        }

        if ($category->products()->exists()) {
            return 'Không thể xóa danh mục đang có sản phẩm liên kết. Hãy chuyển sản phẩm sang danh mục khác trước.';
        }

        return null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            ...static::identityFields(),
            Select::make('parent_id')->label('Danh mục cha')
                ->relationship('parent', 'name', fn (Builder $query, ?Category $record) => $query
                    ->whereNull('parent_id')->when($record, fn (Builder $query) => $query->whereKeyNot($record->id)))
                ->rule(fn (?Category $record) => Rule::exists('categories', 'id')->whereNull('parent_id')->whereNot('id', $record?->id ?? 0))
                ->disabled(fn (?Category $record): bool => $record?->children()->exists() ?? false),
            EditorialField::make('description', supportsPlainText: true, mediaDirectory: 'storefront')->label('Giới thiệu danh mục'),
            static::visualSection(),
            static::placementSection(),
        ]);
    }

    public static function visualSection(): Section
    {
        return Section::make('Ảnh và biểu tượng')->columns(['sm' => 2])->schema([
            ImageField::make('image_url', 'categories', pickerLabel: 'Chọn hoặc tải ảnh', size: ImageSize::SQUARE)
                ->label('Ảnh đại diện')->url()->regex('~^https://~')->placeholder('https://…'),
            MenuIconPicker::make()->helperText('Dùng biểu tượng khi danh mục chưa có ảnh đại diện.'),
        ]);
    }

    public static function placementSection(): Section
    {
        return Section::make('Hiển thị trên cửa hàng')->columns(['sm' => 2])->schema([
            Toggle::make('show_on_home')->label('Nhóm sản phẩm trên trang chủ')->inline(false)->default(false)
                ->helperText('Lấy tối đa 4 sản phẩm đã xuất bản từ danh mục này và các danh mục con.'),
            Toggle::make('show_in_sidebar')->label('Danh mục ở sidebar')->inline(false)->default(true)
                ->helperText('Sidebar tự động hiện cả danh mục chưa có sản phẩm. Tắt danh mục cha sẽ ẩn cả nhánh.'),
        ]);
    }

    public static function identityFields(): array
    {
        return [
            TextInput::make('name')->label('Tên danh mục')->required()->maxLength(255)->columnSpanFull()
                ->live(onBlur: true, condition: fn (string $operation): bool => $operation === 'create')
                ->afterStateUpdated(function (Component $livewire, Get $get, Set $set, ?string $state): void {
                    if ($livewire instanceof CreateCategory && $livewire->usesGeneratedSlug($get('slug'))) {
                        $set('slug', $livewire->generateSlug($state));
                    }
                }),
            TextInput::make('slug')->label('Đường dẫn')->required()->maxLength(255)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(Category::class, ignoreRecord: true)
                ->helperText(fn (string $operation): string => $operation === 'create'
                    ? 'Tự tạo từ tên danh mục. Bạn có thể chỉnh lại trước khi lưu.'
                    : 'Đường dẫn giữ nguyên khi bạn đổi tên danh mục.'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
