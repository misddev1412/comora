<?php

namespace App\Filament\Forms;

use App\Media\MediaStorage;
use App\Models\MediaFile;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ImagePickerAction
{
    public static function make(string $name, string $directory, Closure $onSelect): Action
    {
        $canUpload = static fn (): bool => MediaStorage::enabled()
            && Gate::forUser(Filament::auth()->user())->allows('create', MediaFile::class);

        return Action::make($name)
            ->label('Chọn ảnh')
            ->icon(Heroicon::OutlinedPhoto)
            ->authorize(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('viewAny', MediaFile::class))
            ->modalHeading('Ảnh của tôi')
            ->modalWidth('5xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel('Dùng ảnh này')
            ->schema([
                ToggleButtons::make('source')->label('Nguồn ảnh')->hiddenLabel()
                    ->options(['library' => 'Ảnh của tôi', 'upload' => 'Tải ảnh lên'])
                    ->icons(['library' => Heroicon::OutlinedPhoto, 'upload' => Heroicon::OutlinedArrowUpTray])
                    ->default('library')->grouped()->live()->required()->in(['library', 'upload'])
                    ->visible($canUpload),
                ViewField::make('image_id')
                    ->hiddenLabel()
                    ->view('filament.forms.image-picker')
                    ->hidden(fn (Get $get): bool => $canUpload() && $get('source') === 'upload')
                    ->required()->rules(['integer', 'min:1'])
                    ->validationMessages(['required' => 'Hãy chọn một ảnh.']),
                UploadFileAction::field(isPublic: true)
                    ->helperText('Ảnh tối đa 5 MB. Khi bấm Dùng ảnh này, ảnh sẽ được tải lên và lưu vào thư viện của bạn.')
                    ->visible(fn (Get $get): bool => $canUpload() && $get('source') === 'upload'),
            ])
            ->action(function (array $data, Action $action) use ($directory, $canUpload, $onSelect): void {
                if (($data['source'] ?? 'library') === 'upload') {
                    abort_unless($canUpload(), 403);
                    $file = UploadFileAction::store($data['file'] ?? null, $action, $directory);
                } else {
                    $file = MediaFile::publicLibrary(Filament::auth()->user())->find($data['image_id']);
                    if (! $file?->publicUrl()) {
                        Notification::make()->title('Ảnh này không còn khả dụng')->warning()->send();
                        $action->halt();
                    }
                    Gate::forUser(Filament::auth()->user())->authorize('view', $file);
                }

                $action->evaluate($onSelect, ['file' => $file, 'action' => $action, 'arguments' => $action->getArguments()]);
            });
    }
}
