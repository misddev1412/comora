<?php

namespace App\Filament\Pages;

use App\Models\StorefrontHomeLayout;
use App\Storefront\HomeLayout;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

class StorefrontContacts extends Page
{
    private const CONTACT_THEME = 'forklift';

    protected static ?string $title = 'Liên hệ cửa hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected string $view = 'filament.pages.storefront-contacts';

    #[Locked]
    public ?string $revision = null;

    public array $data = [];

    public function mount(): void
    {
        $home = new HomeLayout(self::CONTACT_THEME);
        $this->revision = $home->revision;
        $this->form->fill(['phones' => $home->items('phones')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Số điện thoại tư vấn')
                ->description('Số đứng đầu dùng cho các nút gọi chính trên cửa hàng. Giao diện MGA hiển thị cả danh sách tư vấn viên.')
                ->schema([
                    Repeater::make('phones')->label('Tư vấn viên')->defaultItems(0)->maxItems(HomeLayout::ITEM_LIMIT)
                        ->reorderableWithButtons()->addActionLabel('Thêm số điện thoại')->columns(['md' => 2])->schema([
                            TextInput::make('name')->label('Tên tư vấn viên')->required()->maxLength(500),
                            TextInput::make('number')->label('Số điện thoại')->placeholder('0901 234 567')->tel()
                                ->telRegex(HomeLayout::HOTLINE_PATTERN)->required()->maxLength(21),
                        ]),
                ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $home = new HomeLayout(self::CONTACT_THEME);
        $layout = $home->layout;
        $layout['sections']['phones']['items'] = $state['phones'];

        $revision = StorefrontHomeLayout::publishRevision(self::CONTACT_THEME, $this->revision, $layout);
        if ($revision === null) {
            throw ValidationException::withMessages(['data.phones' => 'Thông tin cửa hàng đã được cập nhật ở nơi khác. Tải lại trang để xem bản mới.']);
        }

        $this->revision = $revision;
        Notification::make()->title('Đã lưu thông tin liên hệ')->success()->send();
    }
}
