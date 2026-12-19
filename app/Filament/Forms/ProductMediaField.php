<?php

namespace App\Filament\Forms;

use App\Filament\ActionIcons;
use App\Media\ImageSize;
use App\Media\MediaStorage;
use App\Models\MediaFile;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class ProductMediaField
{
    private const IMAGE_URL = '~^(?:https://[^\s]+|/catalog/[a-zA-Z0-9._-]+\.(?:jpg|jpeg|png|webp|avif|gif))$~i';

    private const GALLERY_URL = '~^(?:https://[^\s]+|/catalog/[a-zA-Z0-9._-]+\.(?:jpg|jpeg|png|webp|avif|gif|mp4|webm))$~i';

    public static function fields(): array
    {
        return [
            View::make('filament.forms.product-media-heading'),
            Actions::make([static::uploadAction(), static::libraryAction(), static::linkAction()])
                ->key('productMediaActions')->extraAttributes(['class' => 'product-media-toolbar']),
            Group::make([
                Group::make([
                    ViewField::make('image_path')->label('Ảnh đại diện')
                        ->view('filament.forms.product-media-preview')->viewData(['cover' => true])
                        ->rules(['string', 'max:2048'])->regex(self::IMAGE_URL)->rule(static::imageRule())
                        ->belowContent(Actions::make([
                            ImagePickerAction::make('selectUploadedImage', 'products', function (MediaFile $file, Action $action): void {
                                $action->getSchemaComponent()->makeSetUtility()('image_path', $file->publicUrl());
                            })->label('Chọn ảnh')->color('gray'),
                            static::linkAction(cover: true),
                            Action::make('resetCover')->label('Dùng ảnh mặc định')->icon(ActionIcons::RESET)->button()->color('gray')
                                ->visible(fn (Get $get): bool => filled($get('image_path')))
                                ->action(fn (Set $set) => $set('image_path', null)),
                        ])->extraAttributes(['class' => 'product-media-cover-actions'])),
                ])->extraAttributes(['class' => 'product-media-cover']),
                Group::make([
                    View::make('filament.forms.product-media-empty')->visible(fn (Get $get): bool => empty($get('gallery'))),
                    Repeater::make('gallery')->label('Thư viện sản phẩm')->hiddenLabel()->simple(
                        ViewField::make('url')->label('Ảnh hoặc video')->hiddenLabel()
                            ->view('filament.forms.product-media-preview')
                            ->required()->rules(['string', 'max:2048'])->regex(self::GALLERY_URL),
                    )->defaultItems(0)->addable(false)->reorderableWithButtons()
                        ->extraItemActions([static::coverAction(), static::linkAction(item: true)])
                        ->grid(2)->extraAttributes(['class' => 'product-media-grid']),
                ])->extraAttributes(['class' => 'product-media-gallery']),
            ])->extraAttributes(['class' => 'product-media-workspace']),
        ];
    }

    private static function imageRule(): Closure
    {
        return fn (): Closure => function (string $attribute, string $value, Closure $fail): void {
            if (MediaStorage::isVideoUrl($value)) {
                $fail('Hãy chọn một ảnh làm ảnh đại diện.');
            }
        };
    }

    private static function linkAction(bool $cover = false, bool $item = false): Action
    {
        $label = $item ? 'Sửa đường dẫn' : ($cover ? 'Nhập URL' : 'Thêm bằng URL');
        $action = Action::make($item ? 'editMediaUrl' : ($cover ? 'setCoverUrl' : 'addMediaUrl'))
            ->label($label)->icon($item ? ActionIcons::QUICK_EDIT : ActionIcons::LINK)->color('gray')
            ->modalHeading($cover ? 'Đường dẫn ảnh đại diện' : $label)->modalWidth('md')
            ->modalSubmitActionLabel($cover || $item ? 'Áp dụng' : 'Thêm vào sản phẩm')
            ->schema([
                TextInput::make('url')->label('Đường dẫn')->placeholder('https://…')->required()->maxLength(2048)
                    ->regex($cover ? self::IMAGE_URL : self::GALLERY_URL)
                    ->rule(static::imageRule(), $cover)
                    ->helperText($cover ? 'Dán URL HTTPS của ảnh.' : 'Dán URL HTTPS của ảnh hoặc video MP4/WebM.'),
            ]);

        if ($item) {
            return $action->iconButton()->tooltip($label)
                ->fillForm(fn (array $arguments, Repeater $component): array => [
                    'url' => $component->getState()[$arguments['item'] ?? '']['url'] ?? null,
                ])
                ->action(function (array $arguments, array $data, Repeater $component): void {
                    $gallery = $component->getState();
                    $key = $arguments['item'] ?? '';
                    if (isset($gallery[$key])) {
                        $gallery[$key]['url'] = $data['url'];
                        $component->state($gallery);
                    }
                });
        }

        if ($cover) {
            return $action->fillForm(fn (Get $get): array => ['url' => $get('image_path')])
                ->action(fn (array $data, Set $set) => $set('image_path', $data['url']));
        }

        return $action->action(fn (array $data, Get $get, Set $set) => static::append($get, $set, [$data['url']]));
    }

    private static function coverAction(): Action
    {
        $imageUrl = static function (array $arguments, Repeater $component): ?string {
            $url = $component->getState()[$arguments['item'] ?? '']['url'] ?? null;

            return is_string($url) && preg_match(self::IMAGE_URL, $url) && ! MediaStorage::isVideoUrl($url)
                ? $url
                : null;
        };

        return Action::make('setCover')
            ->label(fn (array $arguments, Repeater $component, Get $get): string => $imageUrl($arguments, $component) === $get('image_path')
                ? 'Ảnh đại diện'
                : 'Đặt làm ảnh đại diện')
            ->icon(ActionIcons::IMAGE)
            ->iconButton()->color('gray')->tooltip(fn (Action $action) => $action->getLabel())
            ->extraAttributes(['class' => 'product-media-set-cover'])
            ->visible(fn (array $arguments, Repeater $component): bool => $imageUrl($arguments, $component) !== null)
            ->disabled(fn (array $arguments, Repeater $component, Get $get): bool => $imageUrl($arguments, $component) === $get('image_path'))
            ->action(function (array $arguments, Repeater $component, Set $set) use ($imageUrl): void {
                if (($url = $imageUrl($arguments, $component)) !== null) {
                    $set('image_path', $url);
                }
            });
    }

    private static function libraryAction(): Action
    {
        return Action::make('attachMedia')
            ->label('Chọn từ thư viện')->icon(ActionIcons::IMAGE)->color('gray')
            ->visible(fn (): bool => filled(config('filesystems.disks.s3.url')))
            ->authorize(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('viewAny', MediaFile::class))
            ->modalHeading('Chọn ảnh và video từ thư viện')
            ->modalWidth('5xl')->stickyModalHeader()->stickyModalFooter()
            ->modalSubmitActionLabel('Thêm vào sản phẩm')
            ->schema([
                ViewField::make('media_ids')->label('Tệp công khai của tôi')->hiddenLabel()
                    ->view('filament.forms.image-picker')->viewData(['multiple' => true, 'includeVideos' => true])
                    ->default([])->required()->rules(['bail', 'array', 'list'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (Validator::make(['ids' => $value], ['ids.*' => 'required|integer|min:1|distinct'])->fails()) {
                            $fail('Danh sách tệp đã chọn không hợp lệ.');
                        }
                    })
                    ->validationMessages(['required' => 'Hãy chọn ít nhất một ảnh hoặc video.']),
            ])
            ->action(function (array $data, Get $get, Set $set, Schema $schema): void {
                $files = MediaFile::publicLibrary(Filament::auth()->user(), includeVideos: true)
                    ->whereKey($data['media_ids'])->get()->keyBy('id');
                $urls = collect($data['media_ids'])->map(fn ($id) => $files->get($id)?->publicUrl());

                if ($urls->contains(null)) {
                    throw ValidationException::withMessages([
                        $schema->getStatePath().'.media_ids' => 'Một số tệp đã chọn không còn khả dụng. Vui lòng bỏ chọn các tệp đó hoặc mở lại thư viện.',
                    ]);
                }

                static::append($get, $set, $urls);
            });
    }

    private static function uploadAction(): Action
    {
        return Action::make('uploadMedia')
            ->label('Tải tệp lên')->icon(ActionIcons::UPLOAD)
            ->visible(fn (): bool => MediaStorage::enabled())
            ->authorize(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('create', MediaFile::class))
            ->modalSubmitActionLabel('Tải lên và thêm')
            ->schema([
                ImageUpload::configure(FileUpload::make('files'), ImageSize::PHOTO, 'Kéo thả tệp hoặc')
                    ->label('Ảnh và video')->multiple()->required()->maxFiles(10)
                    ->maxParallelUploads(1)
                    ->acceptedFileTypes(array_keys(MediaStorage::EXTENSIONS + MediaStorage::VIDEO_EXTENSIONS))
                    ->maxSize(12288)->storeFiles(false)
                    ->helperText('Tối đa 10 tệp mỗi lần. Ảnh tối đa 5 MB, video MP4/WebM tối đa 12 MB. Bước cắt mở lần lượt cho từng ảnh đã tải.'),
            ])
            ->action(function (array $data, Get $get, Set $set, MediaStorage $storage): void {
                $urls = [];
                $failed = 0;

                foreach ($data['files'] as $upload) {
                    if (! $upload instanceof TemporaryUploadedFile
                        || (isset(MediaStorage::EXTENSIONS[$upload->getMimeType()]) && $upload->getSize() > MediaStorage::MAX_KILOBYTES * 1024)) {
                        $failed++;

                        continue;
                    }

                    try {
                        $urls[] = $storage->store($upload, Filament::auth()->user(), 'products')->publicUrl();
                    } catch (Throwable $exception) {
                        report($exception);
                        $failed++;
                    }
                }

                static::append($get, $set, $urls);

                if ($failed > 0) {
                    Notification::make()->title("Không thêm được {$failed} tệp")
                        ->body('Kiểm tra các tệp lỗi rồi thử tải lại. Các tệp đã thêm vẫn nằm trong thư viện sản phẩm.')
                        ->warning()->send();
                }
            });
    }

    private static function append(Get $get, Set $set, iterable $urls): void
    {
        $gallery = $get('gallery') ?? [];
        $existing = array_column($gallery, 'url');

        foreach ($urls as $url) {
            if (filled($url) && ! in_array($url, $existing, true)) {
                $gallery[(string) Str::uuid()] = ['url' => $url];
                $existing[] = $url;
            }
        }

        $set('gallery', $gallery);
    }
}
