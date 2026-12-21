<?php

namespace App\Filament\Pages;

use App\Filament\ActionIcons;
use App\Filament\Forms\MenuIconPicker;
use App\Models\StorefrontMenu;
use App\Storefront\Storefront;
use App\Storefront\StorefrontMenus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use UnitEnum;

class ManageStorefrontMenus extends AdministratorPage
{
    protected static ?string $slug = 'storefront-menus';

    protected static string $permission = 'storefront.manage';

    protected static ?string $title = 'Menu cửa hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected string $view = 'filament.pages.storefront-menus';

    #[Url(keep: true)]
    public string $theme = '';

    #[Url(except: 'directory')]
    public string $location = 'directory';

    #[Locked]
    public array $draft = [];

    #[Locked]
    public array $expanded = [];

    #[Locked]
    public int $nextId = 1;

    #[Locked]
    public string $revision;

    #[Locked]
    public bool $hasChanges = false;

    #[Locked]
    public bool $directoryTracksCategories;

    public function mount(): void
    {
        if ($this->theme === '') {
            $this->theme = app(Storefront::class)->theme;
        }

        $this->loadMenus();
    }

    public function updatedTheme(): void
    {
        $this->loadMenus();
    }

    public function save(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);

        $items = $this->draft;
        $items['header'] = $this->orderedItems($items['header']);
        $items['footer'] = $this->orderedItems($items['footer']);
        if ($this->directoryTracksCategories) {
            unset($items['directory']['children']);
        } else {
            $items['directory']['children'] = $this->orderedItems($items['directory']['children']);
        }
        if ($this->theme === 'forklift') {
            array_unshift($items['header'], ['kind' => StorefrontMenus::DIRECTORY] + $items['directory']);
            unset($items['directory']);
        }

        $this->revision = DB::transaction(function () use ($items): string {
            StorefrontMenu::firstOrCreate(['theme' => $this->theme], ['items' => []]);
            $menu = StorefrontMenu::whereKey($this->theme)->lockForUpdate()->firstOrFail();
            $this->checkRevision($menu);
            $menu->update(['items' => $items]);

            return StorefrontMenus::itemFingerprint($menu->refresh()->items);
        });

        $this->hasChanges = false;
        Notification::make()->title('Đã lưu menu')->success()->send();
    }

    public function confirmResetMenusAction(): Action
    {
        return Action::make('confirmResetMenus')
            ->label('Khôi phục mặc định')
            ->icon(ActionIcons::RESET)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Khôi phục menu mặc định')
            ->modalDescription('Khôi phục menu mặc định của giao diện này? Các thay đổi tùy chỉnh sẽ bị xóa.')
            ->modalSubmitActionLabel('Khôi phục mặc định')
            ->action(fn () => $this->resetMenus());
    }

    public function resetMenus(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);
        DB::transaction(function (): void {
            $menu = StorefrontMenu::whereKey($this->theme)->lockForUpdate()->first();
            $this->checkRevision($menu);
            $menu?->delete();
        });

        $this->loadMenus();
        Notification::make()->title('Đã khôi phục menu mặc định')->success()->send();
    }

    private function checkRevision(?StorefrontMenu $menu): void
    {
        if (! hash_equals($this->revision, StorefrontMenus::itemFingerprint($menu?->items ?? []))) {
            throw ValidationException::withMessages(['menu' => 'Menu đã thay đổi ở phiên khác. Tải lại trang để xem bản mới nhất.']);
        }
    }

    private function loadMenus(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);

        $saved = StorefrontMenu::find($this->theme)?->items ?? [];
        $items = StorefrontMenus::fromSavedItems($this->theme, $saved);
        $directory = StorefrontMenus::directory($this->theme, $items);
        if ($this->theme === 'forklift') {
            array_shift($items['header']);
        }

        $this->expanded = [0 => true];
        $this->nextId = 1;
        $this->directoryTracksCategories = ! array_key_exists('children', $directory);
        $this->draft = [
            'directory' => Arr::only($directory, ['label', 'placement', 'icon']) + [
                'children' => $this->indexItems($directory['children'] ?? StorefrontMenus::defaultDirectoryItems()),
            ],
            'header' => $this->indexItems($items['header']),
            'footer' => $this->indexItems($items['footer']),
        ];
        $this->revision = StorefrontMenus::itemFingerprint($saved);
        $this->hasChanges = false;
        $this->resetErrorBag('menu');
    }

    private function indexItems(array $items): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $id = $this->nextId++;
            if (isset($item['children'])) {
                $item['children'] = $this->indexItems($item['children']);
            }
            $indexed[$id] = $item + ['link_type' => 'custom'];
        }

        return $indexed;
    }

    private function orderedItems(array $items): array
    {
        return array_values(array_map(function (array $item): array {
            if (isset($item['children'])) {
                $item['children'] = $this->orderedItems($item['children']);
            }

            return $item;
        }, $items));
    }

    private function itemPath(int $id): string
    {
        foreach (['directory.children', 'header', 'footer'] as $path) {
            $items = Arr::get($this->draft, $path);
            if (isset($items[$id])) {
                return $path.'.'.$id;
            }
            foreach ($items as $parent => $item) {
                if (isset($item['children'][$id])) {
                    return $path.'.'.$parent.'.children.'.$id;
                }
            }
        }

        abort(404);
    }

    #[Exposed]
    public function toggleBranch(int $id): void
    {
        if ($id !== 0) {
            $this->itemPath($id);
        }
        $this->expanded[$id] = ! ($this->expanded[$id] ?? false);
    }

    #[Exposed]
    public function moveItem(int $id, int $target, string $position): void
    {
        abort_unless(in_array($position, ['before', 'after', 'inside'], true), 422);
        if ($id === $target) {
            return;
        }
        $source = $this->itemPath($id);
        $targetPath = $target === 0 ? 'directory' : $this->itemPath($target);
        $item = Arr::get($this->draft, $source);
        $destination = $position === 'inside'
            ? $targetPath.'.children'
            : substr($targetPath, 0, (int) strrpos($targetPath, '.'));

        $isDirectory = str_starts_with($source, 'directory.');
        $validDirectoryDrop = $isDirectory && (
            $destination === 'directory.children'
            || (preg_match('/^directory\.children\.\d+\.children$/D', $destination) && empty($item['children']))
        );
        $validFlatDrop = ! $isDirectory && $position !== 'inside' && str_starts_with($source, $destination.'.');

        if ((! $validDirectoryDrop && ! $validFlatDrop)
            || ($target === 0 && $position !== 'inside') || str_starts_with($destination, $source.'.')) {
            $this->addError('menu', 'Không thể chuyển mục vào vị trí này.');

            return;
        }

        Arr::forget($this->draft, $source);
        $siblings = Arr::get($this->draft, $destination, []);
        $index = $position === 'inside' ? count($siblings) : array_search($target, array_keys($siblings), true) + (int) ($position === 'after');
        Arr::set($this->draft, $destination, array_slice($siblings, 0, $index, true) + [$id => $item] + array_slice($siblings, $index, null, true));
        if ($position === 'inside') {
            $this->expanded[$target] = true;
        }
        if ($isDirectory) {
            $this->directoryTracksCategories = false;
        }
        $this->hasChanges = true;
        $this->resetErrorBag('menu');
    }

    public function directorySettingsAction(): Action
    {
        return Action::make('directorySettings')
            ->modalHeading('Bố trí danh mục phụ tùng')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Áp dụng')
            ->schema([
                TextInput::make('label')->label('Tên mục gốc')->required()->maxLength(100),
                Select::make('placement')->label('Hiển thị trên cửa hàng')->options(StorefrontMenus::PLACEMENTS)->required(),
                MenuIconPicker::make(),
            ])
            ->fillForm(fn (): array => Arr::only($this->draft['directory'], ['label', 'placement', 'icon']))
            ->action(function (array $data): void {
                $this->draft['directory'] = $data + ['icon' => null] + $this->draft['directory'];
                $this->hasChanges = true;
            });
    }

    public function menuItemAction(): Action
    {
        return Action::make('menuItem')
            ->modalHeading(fn (array $arguments): string => isset($arguments['id']) ? 'Chỉnh sửa mục menu' : 'Thêm mục menu')
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Áp dụng')
            ->schema($this->linkFields())
            ->fillForm(fn (array $arguments): array => isset($arguments['id'])
                ? Arr::get($this->draft, $this->itemPath((int) $arguments['id']))
                : ['link_type' => 'custom'])
            ->action(function (array $data, array $arguments): void {
                if (isset($arguments['id'])) {
                    $path = $this->itemPath((int) $arguments['id']);
                    $item = Arr::get($this->draft, $path);
                    Arr::set($this->draft, $path, $data + Arr::except($item, ['label', 'link_type', 'target_id', 'url', 'icon']));
                } else {
                    $location = $arguments['location'] ?? '';
                    $parent = (int) ($arguments['parent'] ?? 0);
                    abort_unless(in_array($location, ['directory', 'header', 'footer'], true), 422);
                    $path = $location === 'directory' ? 'directory.children' : $location;
                    if ($parent !== 0) {
                        $path = $this->itemPath($parent);
                        abort_unless($location === 'directory' && preg_match('/^directory\.children\.\d+$/D', $path), 422);
                        $path .= '.children';
                    }
                    Arr::set($this->draft, $path.'.'.$this->nextId++, $data);
                    $this->expanded[$parent] = true;
                }
                if (str_starts_with($path, 'directory.')) {
                    $this->directoryTracksCategories = false;
                }
                $this->hasChanges = true;
            });
    }

    public function removeItemAction(): Action
    {
        return Action::make('removeItem')->color('danger')->requiresConfirmation()
            ->modalHeading('Xóa mục menu?')
            ->modalDescription('Các mục con của mục này cũng sẽ bị xóa khỏi bản đang chỉnh sửa.')
            ->modalSubmitActionLabel('Xóa mục')
            ->modalSubmitAction(fn (Action $action): Action => $action->icon(ActionIcons::DELETE))
            ->action(function (array $arguments): void {
                $path = $this->itemPath((int) $arguments['id']);
                Arr::forget($this->draft, $path);
                if (str_starts_with($path, 'directory.')) {
                    $this->directoryTracksCategories = false;
                }
                $this->hasChanges = true;
            });
    }

    public function moveToGroupAction(): Action
    {
        return Action::make('moveToGroup')
            ->modalHeading('Chuyển sang nhóm khác')
            ->modalWidth('sm')
            ->modalSubmitActionLabel('Di chuyển')
            ->modalSubmitAction(fn (Action $action): Action => $action->icon(ActionIcons::MOVE))
            ->schema([
                Select::make('parent')->label('Nhóm đích')->required()->options(function (array $arguments): array {
                    $id = (int) $arguments['id'];
                    $item = Arr::get($this->draft, $this->itemPath($id));
                    $options = [0 => $this->draft['directory']['label']];
                    if (empty($item['children'])) {
                        foreach ($this->draft['directory']['children'] as $parent => $group) {
                            if ($parent !== $id) {
                                $options[$parent] = $group['label'];
                            }
                        }
                    }

                    return $options;
                }),
            ])
            ->action(fn (array $data, array $arguments) => $this->moveItem((int) $arguments['id'], (int) $data['parent'], 'inside'));
    }

    public function editSidebarItemAction(): Action
    {
        return Action::make('editSidebarItem')
            ->authorize('storefront.manage')
            ->modalHeading('Sửa mục trong Danh mục phụ tùng')
            ->modalWidth('xl')
            ->modalDescription('Lưu sẽ cập nhật mục menu này ngay trên cửa hàng.')
            ->modalSubmitActionLabel('Lưu mục menu')
            ->schema($this->linkFields())
            ->fillForm(function (array $arguments): array {
                $theme = $this->sidebarItemTheme($arguments);
                $items = StorefrontMenus::forTheme($theme);
                [, $item] = $this->sidebarItem($items, $arguments);

                return Arr::only($item, ['label', 'link_type', 'target_id', 'url', 'icon']) + ['link_type' => 'custom'];
            })
            ->action(function (array $data, array $arguments): void {
                DB::transaction(function () use ($data, $arguments): void {
                    $theme = $this->sidebarItemTheme($arguments);
                    $menu = StorefrontMenu::whereKey($theme)->lockForUpdate()->first();
                    $items = StorefrontMenus::fromSavedItems($theme, $menu?->items ?? []);
                    [$path, $item] = $this->sidebarItem($items, $arguments);
                    Arr::set($items, $path, $data + Arr::except($item, ['label', 'link_type', 'target_id', 'url', 'icon']));
                    $menu->update(['items' => $items]);
                });

                $this->loadMenus();
                Notification::make()->title('Đã lưu mục menu')->success()->send();
            });
    }

    private function sidebarItemTheme(array $arguments): string
    {
        $key = $arguments['item'] ?? '';

        return is_string($key) && str_starts_with($key, 'directory.') ? 'classic' : 'forklift';
    }

    private function sidebarItem(array $items, array $arguments): array
    {
        $key = $arguments['item'] ?? null;
        abort_unless(is_string($key) && preg_match('/^((?:header\.0|directory)\.children\.\d+(?:\.children\.\d+)?):([a-f0-9]{16})$/D', $key, $parts), 404);
        [, $path, $fingerprint] = $parts;
        $item = Arr::get($items, $path);
        if (! is_array($item) || ! hash_equals(StorefrontMenus::itemFingerprint($item), $fingerprint)) {
            throw ValidationException::withMessages(['label' => 'Mục menu đã thay đổi. Đóng cửa sổ và mở lại từ bản xem trước.']);
        }

        return [$path, $item];
    }

    private function linkFields(): array
    {
        return [
            TextInput::make('label')->label('Tên hiển thị')->required()->maxLength(100),
            Select::make('link_type')->label('Loại liên kết')
                ->options(array_map(fn (array $target): string => $target['label'], StorefrontMenus::TARGETS)
                    + ['external' => 'Liên kết ngoài', 'custom' => 'Đường dẫn tùy chỉnh'])
                ->default('custom')->required()->live()
                ->afterStateUpdated(fn (Set $set) => $set('target_id', null)),
            Select::make('target_id')
                ->label(fn (Get $get): string => StorefrontMenus::TARGETS[$get('link_type')]['label'] ?? 'Nội dung')
                ->visible(fn (Get $get): bool => isset(StorefrontMenus::TARGETS[$get('link_type')]))
                ->required()->searchable()->live()
                ->options(fn (Get $get, mixed $state): array => $this->targetOptions($get('link_type'), selected: $state))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => $this->targetOptions($get('link_type'), trim($search)))
                ->getOptionLabelUsing(fn (Get $get, mixed $value): ?string => $this->targetLabel($get('link_type'), $value))
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    if (blank($get('label'))) {
                        $set('label', mb_substr($this->targetLabel($get('link_type'), $state) ?? '', 0, 100));
                    }
                }),
            TextInput::make('url')->label('Đường dẫn')->required()->maxLength(2048)
                ->hidden(fn (Get $get): bool => isset(StorefrontMenus::TARGETS[$get('link_type')]))
                ->url(fn (Get $get): bool => $get('link_type') === 'external')
                ->regex(fn (Get $get): string => $get('link_type') === 'external'
                    ? '~^https://[^/\x00-\x20\x5c]+[^\x00-\x20\x5c]*$~D'
                    : StorefrontMenus::SAFE_URL)
                ->placeholder(fn (Get $get): string => $get('link_type') === 'external' ? 'https://…' : '/phu-tung'),
            MenuIconPicker::make(),
        ];
    }

    private function targetOptions(?string $type, string $search = '', mixed $selected = null): array
    {
        $name = StorefrontMenus::TARGETS[$type]['name'] ?? null;
        if ($name === null) {
            return [];
        }

        $options = StorefrontMenus::targetQuery($type)
            ->when($search !== '', fn ($query) => $query->where($name, 'ilike', '%'.$search.'%'))
            ->orderBy($name)->orderBy('id')->limit(25)->pluck($name, 'id')->all();

        if (! is_int($selected) && ! is_string($selected)) {
            return $options;
        }

        $selectedLabel = $options[$selected] ?? $this->targetLabel($type, $selected);

        return $selectedLabel === null ? $options : [$selected => $selectedLabel] + $options;
    }

    private function targetLabel(?string $type, mixed $id): ?string
    {
        if (! isset(StorefrontMenus::TARGETS[$type]) || ! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }

        return StorefrontMenus::targetQuery($type)->whereKey($id)->value(StorefrontMenus::TARGETS[$type]['name']);
    }
}
