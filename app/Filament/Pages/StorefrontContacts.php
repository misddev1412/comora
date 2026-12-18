<?php

namespace App\Filament\Pages;

use App\Models\StorefrontHomeLayout;
use App\Storefront\HomeLayout;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

class StorefrontContacts extends AdministratorPage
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
        $this->form->fill(['phones' => $home->items('phones'), ...$home->outerPhones()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Đầu trang (Header)')
                ->description('Số đầu tiên hiện cạnh menu. Giao diện MGA mở danh sách khi bấm vào số đó.')
                ->schema([$this->phonesField('header')]),
            Section::make('Nội dung (Body)')
                ->description('Dùng cho khối liên hệ trên trang chủ và nút gọi trong trang sản phẩm, tra cứu đơn.')
                ->schema([$this->phonesField('phones')]),
            Section::make('Chân trang (Footer)')
                ->schema([$this->phonesField('footer')]),
        ])->statePath('data');
    }

    private function phonesField(string $field): Repeater
    {
        return Repeater::make($field)->label('Số điện thoại')->defaultItems(0)->maxItems(HomeLayout::ITEM_LIMIT)
            ->reorderableWithButtons()->addActionLabel('Thêm số điện thoại')->columns(['md' => 2])->schema([
                TextInput::make('name')->label('Tên tư vấn viên hoặc bộ phận')->required()->maxLength(500),
                TextInput::make('number')->label('Số điện thoại')->placeholder('0901 234 567')->tel()
                    ->telRegex(HomeLayout::HOTLINE_PATTERN)->required()->maxLength(21),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $home = new HomeLayout(self::CONTACT_THEME);
        $layout = $home->layout;
        $layout['sections']['phones']['items'] = $state['phones'];
        $layout['contact_phones'] = ['header' => $state['header'], 'footer' => $state['footer']];

        $revision = StorefrontHomeLayout::publishRevision(self::CONTACT_THEME, $this->revision, $layout);
        if ($revision === null) {
            throw ValidationException::withMessages(['data.phones' => 'Thông tin cửa hàng đã được cập nhật ở nơi khác. Tải lại trang để xem bản mới.']);
        }

        $this->revision = $revision;
        Notification::make()->title('Đã lưu thông tin liên hệ')->success()->send();
    }
}
