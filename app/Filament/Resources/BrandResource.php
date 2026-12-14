<?php

namespace App\Filament\Resources;

use App\Filament\Forms\EditorialField;
use App\Filament\Forms\ImageField;
use App\Filament\Resources\BrandResource\Pages\ManageBrands;
use App\Models\Brand;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static ?string $modelLabel = 'Thương hiệu';

    protected static ?string $pluralModelLabel = 'Thương hiệu';

    protected static ?string $navigationLabel = 'Thương hiệu & đối tác';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tên thương hiệu')->required()->maxLength(255)->unique(ignoreRecord: true)->columnSpanFull(),
            Toggle::make('is_partner')->label('Đối tác'),
            TextInput::make('website')->label('Website')->url()->maxLength(2048),
            ImageField::make('logo_url', 'brands', preview: 'logo')->label('Đường dẫn logo')
                ->regex('~^(?:https://[^\s]+|/themes/forklift/a[0-9]+\.webp)$~i')->columnSpanFull(),
            EditorialField::make('description', supportsPlainText: true, mediaDirectory: 'brands')->label('Giới thiệu thương hiệu'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Tên')->searchable()->sortable(),
            TextColumn::make('is_partner')->label('Loại')->badge()
                ->formatStateUsing(fn (bool $state) => $state ? 'Đối tác' : 'Nhà sản xuất'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBrands::route('/')];
    }
}
