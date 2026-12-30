<?php

namespace App\Filament\Resources;

use App\Filament\Forms\EditorialField;
use App\Filament\Forms\ImageField;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Filament\Resources\ArticleResource\Pages\ManageArticles;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\Article;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Component;
use UnitEnum;

class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'Bài viết';

    protected static ?string $pluralModelLabel = 'Bài viết';

    protected static ?string $navigationLabel = 'Bài viết';

    protected static string|UnitEnum|null $navigationGroup = 'Nội dung';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'slug'];
    }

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
                    ColorPicker::make('title_color')->label('Màu tiêu đề')->hex()->regex('/^#[0-9a-f]{6}$/i')
                        ->placeholder('Mặc định')
                        ->helperText('Áp dụng cho tiêu đề lớn trên trang bài viết. Để trống để dùng màu mặc định.'),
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
        return $table->extraAttributes(['class' => 'admin-fit-table'])->columns([
            ViewColumn::make('image_path')->label('Ảnh')->view('filament.tables.media-thumbnail')->disabledClick()
                ->state(fn (Article $record): ?array => filled($record->image_path) ? [
                    'url' => str_starts_with($record->image_path, 'https://') ? $record->image_path : asset($record->image_path),
                    'name' => $record->title,
                    'video' => false,
                ] : null),
            TruncatedTextColumn::make('title')->label('Tiêu đề')->searchable(['title', 'slug'])->sortable(),
            TextColumn::make('publication_status')->label('Trạng thái')->badge()
                ->state(fn (Article $record): string => $record->publicationStatus())
                ->color(fn (string $state): string => match ($state) {
                    'Đã xuất bản' => 'success',
                    'Đã lên lịch' => 'warning',
                    default => 'gray',
                }),
            TextColumn::make('published_at')->label('Xuất bản')
                ->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->placeholder('Bản nháp')->sortable(),
            TextColumn::make('updated_at')->label('Cập nhật')
                ->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('publication_status')->label('Trạng thái')->options([
                'published' => 'Đã xuất bản',
                'scheduled' => 'Đã lên lịch',
                'draft' => 'Bản nháp',
            ])->query(function (Builder $query, array $data): Builder {
                return match ($data['value'] ?? null) {
                    'published' => $query->whereNotNull('published_at')->where('published_at', '<=', now()),
                    'scheduled' => $query->whereNotNull('published_at')->where('published_at', '>', now()),
                    'draft' => $query->whereNull('published_at'),
                    default => $query,
                };
            }),
        ])->recordActions([
            EditAction::make()->label('Chỉnh sửa'),
            Action::make('publish')
                ->label('Xuất bản ngay')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Article $record): bool => $record->published_at === null || $record->published_at->isFuture())
                ->action(function (Article $record): void {
                    $record->update(['published_at' => now()]);
                    Notification::make()->title('Đã xuất bản bài viết')->success()->send();
                }),
            Action::make('unpublish')
                ->label('Chuyển về nháp')
                ->icon(Heroicon::OutlinedEyeSlash)
                ->color('gray')
                ->visible(fn (Article $record): bool => $record->published_at !== null)
                ->action(function (Article $record): void {
                    $record->update(['published_at' => null]);
                    Notification::make()->title('Đã chuyển bài viết về bản nháp')->success()->send();
                }),
            Action::make('storefront')
                ->label('Xem cửa hàng')
                ->icon(Heroicon::OutlinedArrowUpRight)
                ->color('gray')
                ->url(fn (Article $record): string => rtrim((string) config('app.storefront_url'), '/').'/tin-tuc/'.$record->slug, shouldOpenInNewTab: true),
            ReplicateAction::make('replicate')
                ->label('Nhân bản')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->beforeReplicaSaved(function (Article $replica, Article $record): void {
                    $replica->title = $record->title.' (Bản sao)';
                    $replica->slug = self::uniqueReplicaSlug($record->slug);
                    $replica->published_at = null;
                })
                ->successNotificationTitle('Đã nhân bản bài viết ở trạng thái Bản nháp'),
            DeleteAction::make()->label('Xóa'),
        ])->toolbarActions([
            BulkActionGroup::make([
                BulkAction::make('publish')
                    ->label('Xuất bản ngay')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->action(function (Collection $records): void {
                        $records->each->update(['published_at' => now()]);
                        Notification::make()->title('Đã xuất bản '.$records->count().' bài viết')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('unpublish')
                    ->label('Chuyển về nháp')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('gray')
                    ->action(function (Collection $records): void {
                        $records->each->update(['published_at' => null]);
                        Notification::make()->title('Đã chuyển '.$records->count().' bài viết về bản nháp')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->label('Xóa đã chọn'),
            ]),
        ])->defaultSort('id', 'desc');
    }

    public static function uniqueReplicaSlug(string $baseSlug): string
    {
        $base = Str::limit($baseSlug, 220, '');

        do {
            $candidate = $base.'-copy-'.strtolower(Str::random(5));
        } while (Article::where('slug', $candidate)->exists());

        return $candidate;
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
