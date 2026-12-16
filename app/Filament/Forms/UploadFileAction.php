<?php

namespace App\Filament\Forms;

use App\Filament\ActionIcons;
use App\Media\ImageSize;
use App\Media\MediaStorage;
use App\Models\MediaFile;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class UploadFileAction
{
    public static function make(?string $directory = null): Action
    {
        $isPublic = $directory !== null;

        return Action::make($isPublic ? 'uploadImage' : 'uploadPrivateFile')
            ->label($isPublic ? 'Tải ảnh lên' : 'Tải tệp riêng tư')
            ->icon(ActionIcons::UPLOAD)
            ->visible(fn (): bool => MediaStorage::enabled())
            ->authorize(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('create', MediaFile::class))
            ->modalDescription($isPublic ? 'Ai có đường dẫn đều có thể xem ảnh.' : 'Chỉ tài khoản tải lên có thể xem và tải xuống tệp này.')
            ->modalSubmitActionLabel('Tải lên')
            ->modalSubmitAction(fn (Action $action): Action => $action->icon(ActionIcons::UPLOAD))
            ->schema([static::field($isPublic)])
            ->action(function (array $data, Action $action) use ($directory): void {
                static::store($data['file'] ?? null, $action, $directory);
            });
    }

    public static function field(bool $isPublic, array $size = ImageSize::PHOTO): FileUpload
    {
        $field = FileUpload::make('file')->label($isPublic ? 'Ảnh' : 'Tệp')
            ->acceptedFileTypes(array_keys($isPublic ? MediaStorage::EXTENSIONS : MediaStorage::PRIVATE_EXTENSIONS))
            ->maxSize(MediaStorage::MAX_KILOBYTES)->storeFiles(false)->required()
            ->helperText('Khi ảnh tải xong, bạn có thể cắt hoặc đóng trình cắt để giữ ảnh gốc.');

        return ImageUpload::configure($field, $size, $isPublic ? 'Kéo thả ảnh hoặc' : 'Kéo thả tệp hoặc');
    }

    public static function store(mixed $upload, Action $action, ?string $directory): MediaFile
    {
        if (! ($upload instanceof TemporaryUploadedFile)) {
            Notification::make()->title('Hãy chọn tệp để tải lên')->danger()->send();
            $action->halt();
        }

        try {
            $file = app(MediaStorage::class)->store($upload, Filament::auth()->user(), $directory);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title('Không tải được tệp')->danger()->send();
            $action->halt();
        }

        Notification::make()->title('Đã lưu vào tệp của tôi')->success()->send();

        return $file;
    }
}
