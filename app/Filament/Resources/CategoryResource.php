<?php

namespace App\Filament\Resources;

use App\Filament\Forms\EditorialField;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Models\Category;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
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

    protected static ?string $modelLabel = 'Danh mục';

    protected static ?string $pluralModelLabel = 'Danh mục';

    protected static ?string $navigationLabel = 'Danh mục';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tên danh mục')->required()->maxLength(255)->columnSpanFull()
                ->live(onBlur: true, condition: fn (string $operation): bool => $operation === 'create')
                ->afterStateUpdated(function (Component $livewire, Get $get, Set $set, ?string $state): void {
                    if ($livewire instanceof CreateCategory && $livewire->usesGeneratedSlug($get('slug'))) {
                        $set('slug', $livewire->generateSlug($state));
                    }
                }),
            TextInput::make('slug')->label('Đường dẫn')->required()->maxLength(255)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)
                ->helperText(fn (string $operation): string => $operation === 'create'
                    ? 'Tự tạo từ tên danh mục. Bạn có thể chỉnh lại trước khi lưu.'
                    : 'Đường dẫn giữ nguyên khi bạn đổi tên danh mục.'),
            Select::make('parent_id')->label('Danh mục cha')
                ->relationship('parent', 'name', fn (Builder $query, ?Category $record) => $query
                    ->whereNull('parent_id')->when($record, fn (Builder $query) => $query->whereKeyNot($record->id)))
                ->rule(fn (?Category $record) => Rule::exists('categories', 'id')->whereNull('parent_id')->whereNot('id', $record?->id ?? 0))
                ->disabled(fn (?Category $record): bool => $record?->children()->exists() ?? false),
            EditorialField::make('description', supportsPlainText: true, mediaDirectory: 'storefront')->label('Giới thiệu danh mục'),
        ]);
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
