<?php

namespace App\Filament\Pages;

use App\Models\StorefrontMenu;
use App\Storefront\Storefront;
use App\Storefront\StorefrontMenus;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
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
                $this->menu('header', $this->theme === 'forklift'),
            ]),
            Section::make('Chân trang')->schema([$this->menu('footer')]),
            Section::make('Danh mục bên cạnh')->visible(fn () => $this->theme === 'forklift')->schema([
                Toggle::make('custom_sidebar')->label('Dùng menu danh mục riêng')->live(),
                $this->menu('sidebar', nested: true)->visible(fn ($get) => $get('custom_sidebar')),
            ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(isset(Storefront::THEMES[$this->theme]), 404);

        $items = $this->form->getState();
        if (! ($items['custom_sidebar'] ?? false)) {
            unset($items['sidebar']);
        }
        unset($items['custom_sidebar']);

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
        $this->form->fill($items + ['custom_sidebar' => array_key_exists('sidebar', $items)]);
    }

    private function menu(string $key, bool $icons = false, bool $nested = false): Repeater
    {
        $fields = [
            TextInput::make('label')->label('Tên hiển thị')->required()->maxLength(100),
            TextInput::make('url')->label('Liên kết')->required()->maxLength(2048)
                ->regex(StorefrontMenus::SAFE_URL)->placeholder('/phu-tung hoặc https://…'),
        ];
        if ($icons) {
            $fields[] = Select::make('icon')->label('Biểu tượng')->options(StorefrontMenus::ICONS);
        }
        if ($nested) {
            $fields[] = $this->menu('children')->label('Mục con')->columnSpanFull();
        }

        return Repeater::make($key)->hiddenLabel()->schema($fields)
            ->columns($icons ? 3 : 2)->defaultItems(0)->maxItems(30)
            ->itemLabel(fn (array $state) => $state['label'] ?? null)
            ->reorderableWithButtons()->collapsible()->addActionLabel('Thêm mục');
    }
}
