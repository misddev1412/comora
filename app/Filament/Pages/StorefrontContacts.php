<?php

namespace App\Filament\Pages;

use App\Models\StorefrontHomeLayout;
use App\Storefront\FooterContact;
use App\Storefront\HomeLayout;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use UnitEnum;

class StorefrontContacts extends AdministratorPage
{
    private const CONTACT_THEME = 'forklift';

    private const DETAILS_FIELDS = ['company_name', 'tax_code', 'address', 'office_address', 'email'];

    private const MAP_FIELDS = ['show_map', 'map_url', 'map_embed_url'];

    protected static string $permission = 'storefront.manage';

    protected static ?string $title = 'Liên hệ cửa hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected string $view = 'filament.pages.storefront-contacts';

    #[Locked]
    public ?string $revision = null;

    #[Locked]
    public array $data = [];

    public function mount(): void
    {
        $this->loadContacts();
    }

    private function loadContacts(): void
    {
        $home = new HomeLayout(self::CONTACT_THEME);
        $this->revision = $home->revision;
        $this->data = [
            'footer_details' => FooterContact::settings($home),
            'phones' => $home->items('phones'),
            ...$home->outerPhones(),
        ];
    }

    public function headerPhonesAction(): Action
    {
        return $this->editPhones('headerPhones', 'header', 'Số điện thoại đầu trang', 'Số đầu tiên hiện cạnh menu.');
    }

    public function bodyPhonesAction(): Action
    {
        return $this->editPhones('bodyPhones', 'phones', 'Số điện thoại nội dung', 'Dùng cho khối liên hệ và các nút gọi trong nội dung cửa hàng.');
    }

    public function footerPhonesAction(): Action
    {
        return $this->editPhones('footerPhones', 'footer', 'Số điện thoại chân trang', 'Hiện cùng địa chỉ và email ở chân trang.');
    }

    private function editPhones(string $name, string $location, string $heading, string $description): Action
    {
        return Action::make($name)
            ->modalHeading($heading)
            ->modalDescription($description)
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Lưu số điện thoại')
            ->schema([$this->phonesField()])
            ->fillForm(fn (): array => ['entries' => $this->data[$location]])
            ->action(function (array $data, Action $action) use ($location): void {
                $home = new HomeLayout(self::CONTACT_THEME);
                $layout = $home->layout;
                $layout['contact_phones'] = $home->outerPhones();

                if ($location === 'phones') {
                    $layout['sections']['phones']['items'] = $data['entries'];
                } else {
                    $layout['contact_phones'][$location] = $data['entries'];
                }

                $this->publish($layout, $action);
            });
    }

    public function footerDetailsAction(): Action
    {
        return Action::make('footerDetails')
            ->modalHeading('Thông tin chân trang')
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Lưu thông tin')
            ->schema([
                TextInput::make('company_name')->label('Tên công ty')->maxLength(255),
                TextInput::make('tax_code')->label('Mã số thuế')->maxLength(32),
                Textarea::make('address')->label('Địa chỉ đăng ký')->maxLength(500)->rows(2),
                Textarea::make('office_address')->label('Địa chỉ văn phòng giao dịch')->maxLength(500)->rows(2),
                TextInput::make('email')->label('Email liên hệ')->email()->maxLength(255),
            ])
            ->fillForm(fn (): array => Arr::only($this->data['footer_details'], self::DETAILS_FIELDS))
            ->action(fn (array $data, Action $action) => $this->saveFooter($data, self::DETAILS_FIELDS, $action));
    }

    public function footerMapAction(): Action
    {
        return Action::make('footerMap')
            ->modalHeading('Bản đồ chân trang')
            ->modalDescription('Để trống liên kết để bản đồ tự tìm theo địa chỉ văn phòng.')
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Lưu bản đồ')
            ->schema([
                Toggle::make('show_map')->label('Hiển thị bản đồ và liên kết Google Maps')->live(),
                TextInput::make('map_url')->label('Liên kết mở Google Maps')->url()
                    ->helperText('Dán liên kết từ nút Chia sẻ trong Google Maps.')
                    ->regex(FooterContact::MAP_LINK_PATTERN)->maxLength(2048)->live(onBlur: true),
                TextInput::make('map_embed_url')->label('URL bản đồ nhúng')->url()
                    ->helperText('Trong Google Maps, chọn Chia sẻ → Nhúng bản đồ rồi dán riêng URL trong thuộc tính src.')
                    ->regex(FooterContact::MAP_EMBED_PATTERN)->maxLength(2048)->live(onBlur: true),
                View::make('filament.pages.storefront-contact-map')
                    ->viewData(fn (Get $get): array => ['map' => FooterContact::withMapUrls(array_replace($this->data['footer_details'], [
                        'show_map' => $get('show_map'),
                        'map_url' => $get('map_url'),
                        'map_embed_url' => $get('map_embed_url'),
                    ]))]),
            ])
            ->fillForm(fn (): array => Arr::only($this->data['footer_details'], self::MAP_FIELDS))
            ->action(fn (array $data, Action $action) => $this->saveFooter($data, self::MAP_FIELDS, $action));
    }

    private function phonesField(): Repeater
    {
        return Repeater::make('entries')->label('Số điện thoại')->defaultItems(0)->maxItems(HomeLayout::ITEM_LIMIT)
            ->reorderableWithButtons()->addActionLabel('Thêm số điện thoại')->columns(['md' => 2])->schema([
                TextInput::make('name')->label('Tên tư vấn viên hoặc bộ phận')->required()->maxLength(500),
                TextInput::make('number')->label('Số điện thoại')->placeholder('0901 234 567')->tel()
                    ->telRegex(HomeLayout::HOTLINE_PATTERN)->required()->maxLength(21),
            ]);
    }

    private function saveFooter(array $data, array $fields, Action $action): void
    {
        $home = new HomeLayout(self::CONTACT_THEME);
        $layout = $home->layout;
        $layout['footer_details'] = array_replace(FooterContact::settings($home), Arr::only($data, $fields));

        $this->publish($layout, $action);
    }

    private function publish(array $layout, Action $action): void
    {
        $revision = StorefrontHomeLayout::publishRevision(self::CONTACT_THEME, $this->revision, $layout);
        if ($revision === null) {
            Notification::make()->title('Thông tin đã được cập nhật ở nơi khác')->body('Tải lại trang để xem bản mới.')->danger()->send();
            $action->halt();
        }

        $this->loadContacts();
        Notification::make()->title('Đã lưu thông tin liên hệ')->success()->send();
    }
}
