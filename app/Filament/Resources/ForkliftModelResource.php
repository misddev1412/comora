<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ForkliftModelResource\Pages\ManageForkliftModels;
use App\Models\ForkliftModel;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class ForkliftModelResource extends Resource
{
    protected static ?string $model = ForkliftModel::class;

    protected static ?string $modelLabel = 'Model tương thích';

    protected static ?string $pluralModelLabel = 'Model tương thích';

    protected static bool $shouldRegisterNavigation = false;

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
        return $table->columns([
            TextColumn::make('code')->label('Model')->searchable()->sortable(),
            TextColumn::make('brand.name')->label('Thương hiệu')->searchable()->sortable(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageForkliftModels::route('/')];
    }
}
