<?php

namespace App\Filament\Pages;

use App\Models\StorefrontHomeLayout;
use App\Storefront\FooterContact;
use App\Storefront\HomeLayout;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
        $this->form->fill([
            'footer_details' => FooterContact::settings($home),
            'phones' => $home->items('phones'),
            ...$home->outerPhones(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin chân trang')
                ->columns(2)
                ->schema([
                    TextInput::make('footer_details.company_name')->label('Tên công ty')->maxLength(255),
                    TextInput::make('footer_details.tax_code')->label('Mã số thuế')->maxLength(32),
                    Textarea::make('footer_details.address')->label('Địa chỉ đăng ký')->maxLength(500)->rows(2),
                    Textarea::make('footer_details.office_address')->label('Địa chỉ văn phòng giao dịch')->maxLength(500)->rows(2),
                    TextInput::make('footer_details.email')->label('Email liên hệ')->email()->maxLength(255),
                ]),
            Section::make('Bản đồ chân trang')
                ->description('Để trống liên kết để bản đồ tự tìm theo địa chỉ văn phòng.')
                ->schema([
                    Toggle::make('footer_details.show_map')->label('Hiển thị bản đồ và liên kết Google Maps'),
                    TextInput::make('footer_details.map_url')->label('Liên kết mở Google Maps')->url()
                        ->helperText('Dán liên kết từ nút Chia sẻ trong Google Maps.')
                        ->regex(FooterContact::MAP_LINK_PATTERN)->maxLength(2048),
                    TextInput::make('footer_details.map_embed_url')->label('URL bản đồ nhúng')->url()
                        ->helperText('Trong Google Maps, chọn Chia sẻ → Nhúng bản đồ rồi dán riêng URL trong thuộc tính src.')
                        ->regex(FooterContact::MAP_EMBED_PATTERN)->maxLength(2048),
                ]),
            Section::make('Chân trang (Footer)')
                ->schema([$this->phonesField('footer')]),
            Section::make('Đầu trang (Header)')
                ->description('Số đầu tiên hiện cạnh menu. Giao diện MGA mở danh sách khi bấm vào số đó.')
                ->schema([$this->phonesField('header')]),
            Section::make('Nội dung (Body)')
                ->description('Dùng cho khối liên hệ trên trang chủ và nút gọi trong trang sản phẩm, tra cứu đơn.')
                ->schema([$this->phonesField('phones')]),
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
        $layout['footer_details'] = $state['footer_details'];
        $layout['contact_phones'] = ['header' => $state['header'], 'footer' => $state['footer']];

        $revision = StorefrontHomeLayout::publishRevision(self::CONTACT_THEME, $this->revision, $layout);
        if ($revision === null) {
            throw ValidationException::withMessages(['data.phones' => 'Thông tin cửa hàng đã được cập nhật ở nơi khác. Tải lại trang để xem bản mới.']);
        }

        $this->revision = $revision;
        Notification::make()->title('Đã lưu thông tin liên hệ')->success()->send();
    }
}
