<?php

namespace App\Filament\Resources;

use App\Filament\ActionIcons;
use App\Filament\Resources\MediaFileResource\Pages\ListMediaFiles;
use App\Filament\Tables\TruncatedTextColumn;
use App\Media\MediaStorage;
use App\Models\MediaFile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class MediaFileResource extends Resource
{
    protected static ?string $model = MediaFile::class;

    protected static ?string $slug = 'media';

    protected static ?string $navigationLabel = 'Tệp của tôi';

    protected static ?string $pluralModelLabel = 'Tệp của tôi';

    protected static string|UnitEnum|null $navigationGroup = 'Nội dung';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(Filament::auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])->columns([
            ViewColumn::make('preview')->label('Xem trước')->view('filament.tables.media-thumbnail')->disabledClick()
                ->state(static function (MediaFile $record): ?array {
                    $url = static::previewUrl($record);

                    return $url ? [
                        'url' => $url,
                        'name' => $record->original_name,
                        'video' => isset(MediaStorage::VIDEO_EXTENSIONS[$record->mime_type]),
                    ] : null;
                }),
            TruncatedTextColumn::make('original_name')->label('Tên tệp')->searchable(),
            TruncatedTextColumn::make('mime_type')->label('Định dạng')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('is_public')->label('Quyền xem')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Công khai' : 'Riêng tư')
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            TextColumn::make('size')->label('Dung lượng')->formatStateUsing(fn (int $state): string => Number::fileSize($state, 1)),
            TextColumn::make('created_at')->label('Đã tải lên')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
        ])->filters([
            TernaryFilter::make('is_public')
                ->label('Quyền xem')
                ->trueLabel('Công khai')
                ->falseLabel('Riêng tư'),
            SelectFilter::make('mime_type')
                ->label('Loại tệp')
                ->options([
                    'image' => 'Hình ảnh',
                    'video' => 'Video',
                    'document' => 'Tài liệu',
                ])
                ->query(function (Builder $query, array $data): Builder {
                    return match ($data['value'] ?? null) {
                        'image' => $query->where('mime_type', 'like', 'image/%'),
                        'video' => $query->where('mime_type', 'like', 'video/%'),
                        'document' => $query->where('mime_type', 'not like', 'image/%')
                            ->where('mime_type', 'not like', 'video/%'),
                        default => $query,
                    };
                }),
        ])->defaultSort('id', 'desc')->recordActions([
            Action::make('copyUrl')
                ->label('Sao chép URL')
                ->icon(Heroicon::OutlinedClipboardDocument)
                ->color('gray')
                ->visible(fn (MediaFile $record): bool => $record->publicUrl() !== null)
                ->action(function (MediaFile $record): void {
                    Notification::make()
                        ->title('Đường dẫn công khai')
                        ->body((string) $record->publicUrl())
                        ->success()
                        ->send();
                }),
            Action::make('download')->label('Tải xuống')->icon(ActionIcons::DOWNLOAD)
                ->authorize('view')
                ->action(function (MediaFile $record): StreamedResponse {
                    Gate::forUser(Filament::auth()->user())->authorize('view', $record);

                    return Storage::disk('s3')->download($record->object_key, $record->original_name, [
                        'Content-Type' => $record->mime_type,
                        'Content-Length' => (string) $record->size,
                        'Cache-Control' => 'private, no-store',
                    ]);
                }),
            DeleteAction::make()
                ->label('Xóa')
                ->authorize('delete')
                ->before(function (MediaFile $record): void {
                    Gate::forUser(Filament::auth()->user())->authorize('delete', $record);

                    if (MediaStorage::enabled()) {
                        Storage::disk('s3')->delete($record->object_key);
                    }
                }),
        ])->toolbarActions([
            BulkActionGroup::make([
                DeleteBulkAction::make()
                    ->label('Xóa đã chọn')
                    ->action(function (Collection $records): void {
                        $user = Filament::auth()->user();
                        $deleted = 0;

                        foreach ($records as $record) {
                            if (! $record instanceof MediaFile || ! Gate::forUser($user)->allows('delete', $record)) {
                                continue;
                            }

                            if (MediaStorage::enabled()) {
                                Storage::disk('s3')->delete($record->object_key);
                            }

                            $record->delete();
                            $deleted++;
                        }

                        if ($deleted > 0) {
                            Notification::make()->title("Đã xóa {$deleted} tệp")->success()->send();
                        }
                    }),
            ]),
        ]);
    }

    private static function previewUrl(MediaFile $record): ?string
    {
        if (isset(MediaStorage::VIDEO_EXTENSIONS[$record->mime_type])) {
            return $record->publicUrl();
        }

        if (! isset(MediaStorage::EXTENSIONS[$record->mime_type])) {
            return null;
        }

        return $record->publicUrl() ?? route('admin.media.preview', $record);
    }

    public static function getPages(): array
    {
        return ['index' => ListMediaFiles::route('/')];
    }
}
