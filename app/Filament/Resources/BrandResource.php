<?php

namespace App\Filament\Resources;

use App\Filament\Forms\EditorialField;
use App\Filament\Forms\ImageField;
use App\Filament\Resources\BrandResource\Pages\CreateBrand;
use App\Filament\Resources\BrandResource\Pages\EditBrand;
use App\Filament\Resources\BrandResource\Pages\ManageBrands;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\Brand;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'Thương hiệu';

    protected static ?string $pluralModelLabel = 'Thương hiệu';

    protected static ?string $navigationLabel = 'Thương hiệu & đối tác';

    protected static string|UnitEnum|null $navigationGroup = 'Danh mục';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 3;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    public static function deleteBlockedReason(Brand $brand): ?string
    {
        if ($brand->forkliftModels()->exists()) {
            return 'Không thể xóa thương hiệu đang có dòng xe nâng liên kết. Hãy xóa các dòng xe nâng trước.';
        }

        return null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Biên tập thương hiệu')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Thông tin chung')->key('general', isInheritable: false)->icon(Heroicon::OutlinedTag)->columns(['sm' => 2])->schema([
                    TextInput::make('name')->label('Tên thương hiệu')->required()->maxLength(255)->unique(ignoreRecord: true)->columnSpanFull(),
                    TextInput::make('website')->label('Website')->url()->maxLength(2048),
                    Toggle::make('is_partner')->label('Đối tác')->inline(false)
                        ->helperText('Bật cho đối tác, tắt cho nhà sản xuất.'),
                ]),
                Tab::make('Logo')->key('logo', isInheritable: false)->icon(Heroicon::OutlinedPhoto)->schema([
                    ImageField::make('logo_url', 'brands', preview: 'logo', pickerLabel: 'Chọn hoặc tải logo')
                        ->label('Logo thương hiệu')->placeholder('Hoặc dán URL logo')
                        ->regex('~^(?:https://[^\s]+|/themes/forklift/a[0-9]+\.webp)$~i'),
                ]),
                Tab::make('Giới thiệu')->key('description', isInheritable: false)->icon(Heroicon::OutlinedDocumentText)->schema([
                    EditorialField::make('description', supportsPlainText: true, mediaDirectory: 'brands')->label('Giới thiệu thương hiệu'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])->columns([
            ViewColumn::make('logo_url')->label('Logo')->view('filament.tables.media-thumbnail')->disabledClick()
                ->state(fn (Brand $record): ?array => filled($record->logo_url) ? [
                    'url' => $record->logo_url,
                    'name' => $record->name,
                    'video' => false,
                ] : null),
            TruncatedTextColumn::make('name')->label('Tên')->searchable()->sortable(),
            TextColumn::make('is_partner')->label('Loại')->badge()
                ->formatStateUsing(fn (bool $state) => $state ? 'Đối tác' : 'Nhà sản xuất')
                ->color(fn (bool $state) => $state ? 'info' : 'primary'),
            TextColumn::make('products_count')->counts('products')->label('Sản phẩm')->sortable()->toggleable(),
            TextColumn::make('forklift_models_count')->counts('forkliftModels')->label('Dòng xe')->sortable()->toggleable(),
            TruncatedTextColumn::make('website')->label('Website')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            TernaryFilter::make('is_partner')
                ->label('Loại thương hiệu')
                ->trueLabel('Đối tác')
                ->falseLabel('Nhà sản xuất'),
        ])->recordActions([
            EditAction::make()->label('Chỉnh sửa'),
            DeleteAction::make()->label('Xóa')
                ->before(function (DeleteAction $action, Brand $record): void {
                    if ($reason = self::deleteBlockedReason($record)) {
                        Notification::make()
                            ->title('Không thể xóa thương hiệu')
                            ->body($reason)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ])->toolbarActions([
            BulkActionGroup::make([
                DeleteBulkAction::make()->label('Xóa đã chọn')
                    ->action(function (Collection $records): void {
                        $deleted = 0;
                        $blocked = 0;

                        foreach ($records as $brand) {
                            if (self::deleteBlockedReason($brand) !== null) {
                                $blocked++;

                                continue;
                            }

                            $brand->delete();
                            $deleted++;
                        }

                        if ($deleted > 0) {
                            Notification::make()->title("Đã xóa {$deleted} thương hiệu")->success()->send();
                        }

                        if ($blocked > 0) {
                            Notification::make()
                                ->title("Không thể xóa {$blocked} thương hiệu đang có dòng xe nâng liên kết")
                                ->warning()
                                ->send();
                        }
                    }),
            ]),
        ])->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBrands::route('/'),
            'create' => CreateBrand::route('/create'),
            'edit' => EditBrand::route('/{record}/edit'),
        ];
    }
}
