<?php

namespace App\Filament\Resources;

use App\Filament\ActionIcons;
use App\Filament\Resources\MediaFileResource\Pages\ListMediaFiles;
use App\Media\MediaStorage;
use App\Models\MediaFile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
        return $table->columns([
            ViewColumn::make('preview')->label('Xem trước')->view('filament.tables.media-thumbnail')->disabledClick()
                ->state(static function (MediaFile $record): ?array {
                    $url = static::previewUrl($record);

                    return $url ? [
                        'url' => $url,
                        'name' => $record->original_name,
                        'video' => isset(MediaStorage::VIDEO_EXTENSIONS[$record->mime_type]),
                    ] : null;
                }),
            TextColumn::make('original_name')->label('Tên tệp')->searchable()->wrap(),
            TextColumn::make('is_public')->label('Quyền xem')->badge()
                ->formatStateUsing(fn (bool $state): string => $state ? 'Công khai' : 'Riêng tư'),
            TextColumn::make('size')->label('Dung lượng')->formatStateUsing(fn (int $state): string => Number::fileSize($state, 1)),
            TextColumn::make('created_at')->label('Đã tải lên')->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')->sortable(),
        ])->defaultSort('id', 'desc')->recordActions([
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
