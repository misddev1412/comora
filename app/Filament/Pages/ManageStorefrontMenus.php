<?php

namespace App\Filament\Pages;

use App\Models\StorefrontMenu;
use App\Storefront\Storefront;
use App\Storefront\StorefrontMenus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class ManageStorefrontMenus extends Page
{
    protected static ?string $slug = 'storefront-menus';

    protected static ?string $title = 'Menu cửa hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected string $view = 'filament.pages.storefront-menus';

    public string $theme;

    public array $data = [];

    public function mount(): void
    {
        $this->theme = app(Storefront::class)->theme;
        $this->loadMenus();
    }

    public function updatedTheme(): void
    {
        $this->loadMenus();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thanh điều hướng')->schema([
                Section::make('Danh mục phụ tùng')
                    ->id('category-sidebar')->statePath('directory')
                    ->visible(fn (): bool => $this->theme === 'forklift')
                    ->schema([
                        TextInput::make('label')->label('Tên mục gốc')->required()->maxLength(100),
                        $this->menu('children', nested: true)->label('Mục con')->collapsed(),
                    ]),
                $this->menu('header', $this->theme === 'forklift'),
            ]),
            Section::make('Chân trang')->schema([$this->menu('footer')]),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);

        $items = $this->form->getState();
        if ($this->theme === 'forklift') {
            array_unshift($items['header'], ['kind' => StorefrontMenus::DIRECTORY] + $items['directory']);
        }
        unset($items['directory']);

        StorefrontMenu::updateOrCreate(['theme' => $this->theme], ['items' => $items]);
        Notification::make()->title('Đã lưu menu')->success()->send();
    }

    public function resetMenus(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);

        StorefrontMenu::whereKey($this->theme)->delete();
        $this->loadMenus();
        Notification::make()->title('Đã khôi phục menu mặc định')->success()->send();
    }

    private function loadMenus(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);

        $items = StorefrontMenus::forTheme($this->theme);
        if ($this->theme === 'forklift') {
            $directory = array_shift($items['header']);
            $directory['children'] ??= StorefrontMenus::defaultDirectoryItems();
            $directory['children'] = $this->fillLinkTypes($directory['children']);
            $items['directory'] = Arr::only($directory, ['label', 'children']);
        }
        $items['header'] = $this->fillLinkTypes($items['header']);
        $items['footer'] = $this->fillLinkTypes($items['footer']);
        $this->form->fill($items);
    }

    private function fillLinkTypes(array $items): array
    {
        foreach ($items as &$item) {
            $item['link_type'] ??= 'custom';
            if (isset($item['children'])) {
                $item['children'] = $this->fillLinkTypes($item['children']);
            }
        }
        unset($item);

        return $items;
    }

    private function menu(string $key, bool $icons = false, bool $nested = false): Repeater
    {
        $fields = $this->linkFields();
        if ($icons) {
            $fields[] = Select::make('icon')->label('Biểu tượng')->options(StorefrontMenus::ICONS);
        }
        if ($nested) {
            $fields[] = $this->menu('children')->label('Mục con')->columnSpanFull()->collapsed();
        }

        return Repeater::make($key)->hiddenLabel()->schema($fields)
            ->columns($icons ? 3 : 2)->defaultItems(0)
            ->itemLabel(fn (array $state) => $state['label'] ?? null)
            ->reorderableWithButtons()->reorderableWithDragAndDrop()->collapsible()
            ->addActionLabel($key === 'children' ? 'Thêm mục con' : 'Thêm mục');
    }

    public function editSidebarItemAction(): Action
    {
        return Action::make('editSidebarItem')
            ->authorize(fn (): bool => auth()->user()?->is_admin === true)
            ->modalHeading('Sửa mục trong Danh mục phụ tùng')
            ->modalDescription('Lưu sẽ cập nhật mục menu này ngay trên cửa hàng.')
            ->modalSubmitActionLabel('Lưu mục menu')
            ->schema($this->linkFields())
            ->fillForm(function (array $arguments): array {
                $items = StorefrontMenus::forTheme('forklift');
                [, $item] = $this->sidebarItem($items, $arguments);

                return Arr::only($item, ['label', 'link_type', 'target_id', 'url']) + ['link_type' => 'custom'];
            })
            ->action(function (array $data, array $arguments): void {
                DB::transaction(function () use ($data, $arguments): void {
                    $menu = StorefrontMenu::whereKey('forklift')->lockForUpdate()->first();
                    $items = StorefrontMenus::withDirectory($menu?->items ?? []);
                    [$path, $item] = $this->sidebarItem($items, $arguments);
                    Arr::set($items, $path, $data + Arr::except($item, ['label', 'link_type', 'target_id', 'url']));
                    $menu->update(['items' => $items]);
                });

                $this->loadMenus();
                Notification::make()->title('Đã lưu mục menu')->success()->send();
            });
    }

    private function sidebarItem(array $items, array $arguments): array
    {
        $key = $arguments['item'] ?? null;
        abort_unless(is_string($key) && preg_match('/^(header\.0\.children\.\d+(?:\.children\.\d+)?):([a-f0-9]{16})$/D', $key, $parts), 404);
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
                ->default('custom')->live()
                ->afterStateUpdated(fn (Set $set) => $set('target_id', null)),
            Select::make('target_id')
                ->label(fn (Get $get): string => StorefrontMenus::TARGETS[$get('link_type')]['label'] ?? 'Nội dung')
                ->visible(fn (Get $get): bool => isset(StorefrontMenus::TARGETS[$get('link_type')]))
                ->required()->searchable()->live()
                ->getSearchResultsUsing(function (Get $get, string $search): array {
                    $type = $get('link_type');
                    $name = StorefrontMenus::TARGETS[$type]['name'] ?? null;

                    return $name === null ? [] : StorefrontMenus::targetQuery($type)
                        ->where($name, 'ilike', '%'.trim($search).'%')->orderBy($name)->limit(25)->pluck($name, 'id')->all();
                })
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
        ];
    }

    private function targetLabel(?string $type, mixed $id): ?string
    {
        if (! isset(StorefrontMenus::TARGETS[$type]) || ! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }

        return StorefrontMenus::targetQuery($type)->whereKey($id)->value(StorefrontMenus::TARGETS[$type]['name']);
    }
}
