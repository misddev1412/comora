<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ForkliftModelResource\Pages\ManageForkliftModels;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\ForkliftModel;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class ForkliftModelResource extends Resource
{
    protected static ?string $model = ForkliftModel::class;

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?string $modelLabel = 'Dòng xe nâng';

    protected static ?string $pluralModelLabel = 'Dòng xe nâng';

    protected static ?string $navigationLabel = 'Dòng xe nâng';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 4;

    protected static bool $shouldRegisterNavigation = true;

    public static function getGloballySearchableAttributes(): array
    {
        return ['code'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::fields());
    }

    public static function fields(?string $recordField = null): array
    {
        return [
            Select::make('brand_id')->label('Thương hiệu')->relationship('brand', 'name', fn (Builder $query) => $query->where('is_partner', false))->searchable()->required(),
            TextInput::make('code')->label('Model')->required()->maxLength(255)
                ->unique(ForkliftModel::class, ignoreRecord: true, modifyRuleUsing: function (Unique $rule, Get $get) use ($recordField): Unique {
                    $rule->where('brand_id', $get('brand_id'));

                    return $recordField === null ? $rule : $rule->ignore($get($recordField));
                }),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])->columns([
            TruncatedTextColumn::make('code')->label('Model')->searchable()->sortable(),
            TruncatedTextColumn::make('brand.name')->label('Thương hiệu')->searchable()->sortable(),
            TextColumn::make('products_count')->counts('products')->label('Số sản phẩm')->sortable(),
        ])->filters([
            SelectFilter::make('brand')->label('Thương hiệu')->relationship('brand', 'name'),
        ])->recordActions([
            EditAction::make()->label('Chỉnh sửa'),
            DeleteAction::make()->label('Xóa')
                ->before(fn (ForkliftModel $record) => $record->products()->detach()),
        ])->toolbarActions([
            BulkActionGroup::make([
                DeleteBulkAction::make()->label('Xóa đã chọn')
                    ->before(fn (Collection $records) => $records->each(fn (ForkliftModel $record) => $record->products()->detach())),
            ]),
        ])->defaultSort('code');
    }

    public static function getPages(): array
    {
        return ['index' => ManageForkliftModels::route('/')];
    }
}
