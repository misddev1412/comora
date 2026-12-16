<?php

namespace App\Filament\Resources;

use App\Filament\Forms\EditorialField;
use App\Filament\Forms\ImageField;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Filament\Resources\ArticleResource\Pages\ManageArticles;
use App\Models\Article;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Component;
use UnitEnum;

class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $modelLabel = 'Bài viết';

    protected static ?string $pluralModelLabel = 'Bài viết';

    protected static ?string $navigationLabel = 'Bài viết';

    protected static string|UnitEnum|null $navigationGroup = 'Nội dung';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Biên tập bài viết')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Nội dung')->key('content', isInheritable: false)->icon(Heroicon::OutlinedDocumentText)->schema([
                    TextInput::make('title')->label('Tiêu đề')->required()->maxLength(255)
                        ->live(onBlur: true, condition: fn (string $operation): bool => $operation === 'create')
                        ->afterStateUpdated(function (Component $livewire, Get $get, Set $set, ?string $state): void {
                            if ($livewire instanceof CreateArticle && $livewire->usesGeneratedSlug($get('slug'))) {
                                $set('slug', $livewire->generateSlug($state));
                            }
                        }),
                    Textarea::make('summary')->label('Tóm tắt bài viết')->rows(3)->maxLength(1000),
                    EditorialField::make('body')->label('Nội dung bài viết')->required(),
                ]),
                Tab::make('Ảnh và SEO')->key('image-seo', isInheritable: false)->icon(Heroicon::OutlinedPhoto)->schema([
                    ImageField::make('image_path', 'articles', preview: 'banner')->label('Ảnh đại diện')
                        ->regex('~^(?:https://[^\s]+|/themes/forklift/[a-zA-Z0-9._-]+\.(?:jpg|jpeg|png|webp|avif))$~i'),
                    TextInput::make('slug')->label('Đường dẫn')->required()->maxLength(255)
                        ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)
                        ->helperText('Đường dẫn tự sinh khi tạo bài và có thể chỉnh tay.'),
                    TextInput::make('seo_title')->label('Tiêu đề SEO')->maxLength(255),
                    Textarea::make('seo_description')->label('Mô tả SEO')->rows(3)->maxLength(500),
                ]),
                Tab::make('Xuất bản')->key('publishing', isInheritable: false)->icon(Heroicon::OutlinedCalendarDays)->schema([
                    DateTimePicker::make('published_at')->label('Ngày xuất bản')->timezone('Asia/Ho_Chi_Minh')
                        ->helperText('Để trống để lưu bản nháp. Chọn thời điểm trong tương lai để lên lịch.'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Tiêu đề')->searchable()->wrap(),
            TextColumn::make('publication_status')->label('Trạng thái')->badge()
                ->state(fn (Article $record): string => $record->publicationStatus())
                ->color(fn (string $state): string => match ($state) {
                    'Đã xuất bản' => 'success',
                    'Đã lên lịch' => 'warning',
                    default => 'gray',
                }),
            TextColumn::make('published_at')->label('Xuất bản')
                ->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->placeholder('Bản nháp')->sortable(),
        ])->recordActions([EditAction::make()->label('Chỉnh sửa')])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageArticles::route('/'),
            'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit'),
        ];
    }
}
