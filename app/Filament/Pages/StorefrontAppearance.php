<?php

namespace App\Filament\Pages;

use App\Filament\Forms\ImageField;
use App\Media\ImageSize;
use App\Models\StorefrontSetting;
use App\Storefront\Storefront;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use UnitEnum;

class StorefrontAppearance extends AdministratorPage
{
    protected static string $permission = 'storefront.manage';

    protected static ?string $title = 'Giao diện cửa hàng';

    protected static ?string $navigationLabel = 'Giao diện cửa hàng';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected string $view = 'filament.pages.storefront-appearance';

    #[Locked]
    public ?string $editingTheme = null;

    public array $data = [];

    public function mount(): void
    {
        $theme = request()->query('theme');
        abort_unless($theme === null || (is_string($theme) && isset(Storefront::THEMES[$theme])), 404);

        $this->editingTheme = $theme;
        if ($theme === null) {
            return;
        }

        $storefront = app(Storefront::class);
        $options = $storefront->optionsForTheme($theme);
        $this->form->fill([
            ...Arr::only($options, ['name', 'logo_url', 'hero_title', 'hero_accent', 'hero_description', 'share_description', 'hero_url', 'hero_mobile_url', 'hero_mode', 'hero_full_width', 'hero_slides']),
            'hero_mode' => $options['hero_mode'] ?? 'single',
            'hero_full_width' => $options['hero_full_width'] ?? $theme === 'classic',
            'admin_theme' => $storefront->option('admin_theme', Storefront::FOLLOW_STOREFRONT),
            'product_placeholder' => $storefront->options['product_placeholders'][$theme] ?? ['mode' => 'theme'],
        ]);
    }

    public function getHeading(): string
    {
        return Storefront::THEMES[$this->editingTheme] ?? 'Giao diện cửa hàng';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('storefrontContacts')->label('Liên hệ cửa hàng')->icon(Heroicon::OutlinedPhone)
                ->color('gray')->outlined()->url(StorefrontContacts::getUrl()),
            Action::make('adminThemeBuilder')
                ->label('Giao diện quản trị')
                ->icon(Heroicon::OutlinedSwatch)
                ->color('gray')
                ->outlined()
                ->url(AdminThemeBuilder::getUrl()),
        ];
    }

    public function confirmActivateAction(): Action
    {
        return Action::make('confirmActivate')
            ->label('Lưu và áp dụng')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->requiresConfirmation()
            ->modalHeading('Áp dụng giao diện cửa hàng')
            ->modalDescription('Lưu các thay đổi và áp dụng giao diện này cho toàn bộ cửa hàng?')
            ->modalSubmitActionLabel('Lưu và áp dụng')
            ->action(fn () => $this->activate());
    }

    public function form(Schema $schema): Schema
    {
        $theme = $this->editingTheme;
        if ($theme === null) {
            return $schema;
        }

        return $schema->components([
            Tabs::make('Cài đặt giao diện')
                ->contained(false)
                ->scrollable()
                ->extraAttributes(['class' => 'storefront-appearance-tabs'])
                ->persistTabInQueryString()
                ->tabs([
                    Tab::make('Nhận diện')->key('identity', isInheritable: false)->icon(Heroicon::OutlinedIdentification)->schema([
                        Section::make('Thương hiệu')->schema([
                            TextInput::make('name')->label('Tên cửa hàng')->maxLength(100)->placeholder('MGA Forklift'),
                            ImageField::make('logo_url', 'storefront', fn (): ?string => $theme === 'forklift'
                                ? asset('themes/forklift/logo.png')
                                : null, preview: 'logo')->label('Logo cửa hàng')->placeholder('https://…')
                                ->url()->regex('~^https://~i'),
                        ])->columns(['lg' => 2]),
                        Section::make('Chia sẻ link')->schema([
                            Textarea::make('share_description')->label('Mô tả khi chia sẻ link')->rows(3)->maxLength(250)
                                ->placeholder($theme === 'forklift' ? Storefront::DEFAULT_SHARE_DESCRIPTION : null)
                                ->helperText('Hiện dưới tên trang khi gửi link trang chủ qua Zalo, Facebook và trên Google. Không đổi chữ trên ảnh bìa.'),
                        ]),
                        Section::make('Giao diện quản trị')->schema([
                            Select::make('admin_theme')->label('Giao diện quản trị mặc định')
                                ->helperText('Dùng khi chưa áp dụng giao diện quản trị tùy chỉnh.')
                                ->options([
                                    'neutral' => 'Trung tính',
                                    Storefront::FOLLOW_STOREFRONT => 'Theo giao diện cửa hàng',
                                ] + Storefront::THEMES)->required(),
                        ])->collapsed()->visible(fn (): bool => $theme === app(Storefront::class)->theme),
                    ]),
                    Tab::make('Ảnh sản phẩm')->key('product-images', isInheritable: false)->icon(Heroicon::OutlinedCube)->schema([
                        Section::make('Ảnh mặc định sản phẩm')
                            ->description('Hiển thị khi sản phẩm chưa có ảnh.')
                            ->schema($this->productPlaceholderFields($theme)),
                    ]),
                    Tab::make('Ảnh bìa')->key('cover', isInheritable: false)->icon(Heroicon::OutlinedPhoto)->schema([
                        Section::make('Ảnh bìa và nội dung')
                            ->description('Dùng cho trang chủ khi phần ảnh bìa chưa được chỉnh riêng trong trình chỉnh sửa trực tiếp.')
                            ->schema([
                                TextInput::make('hero_title')->label('Tiêu đề ảnh bìa')->maxLength(100),
                                TextInput::make('hero_accent')->label('Dòng nhấn trên ảnh bìa')->maxLength(100),
                                Textarea::make('hero_description')->label('Mô tả ngắn trên ảnh bìa')->rows(3)->maxLength(250)->columnSpanFull(),
                            ])->columns(['lg' => 2]),
                        Section::make('Hình ảnh hiển thị')
                            ->description('Nếu đã chỉnh ảnh bìa trong trình chỉnh sửa trực tiếp, ảnh đó sẽ thay ảnh máy tính đầu tiên.')
                            ->schema($this->heroImageFields($theme)),
                    ]),
                ]),
        ])->statePath('data');
    }

    private function heroImageFields(string $theme): array
    {
        $isSlider = fn (Get $get): bool => $get('hero_mode') === 'slides';
        $imageField = fn (string $name, string $label, bool $mobile = false) => ImageField::make(
            $name, 'storefront', preview: $mobile ? 'photo' : 'banner',
            pickerLabel: $mobile ? 'Chọn hoặc tải ảnh điện thoại' : 'Chọn hoặc tải ảnh máy tính',
            size: $mobile ? ImageSize::MOBILE_HERO : ImageSize::HERO,
        )->label($label)->url()->regex('~^https://~i')
            ->helperText($mobile
                ? 'Có thể để trống để dùng ảnh máy tính.'
                : 'Đặt chủ thể gần giữa để tránh bị cắt trên màn hình hẹp.');

        return [
            Select::make('hero_mode')->label('Kiểu ảnh bìa')->options([
                'single' => 'Một ảnh',
                'slides' => 'Trình chiếu',
            ])->in(['single', 'slides'])->default('single')->required()->live(),
            Toggle::make('hero_full_width')->label('Hiển thị toàn chiều ngang')->inline(false)
                ->default($theme === 'classic'),
            $imageField('hero_url', 'Ảnh máy tính')->hidden($isSlider),
            $imageField('hero_mobile_url', 'Ảnh điện thoại', mobile: true)->hidden($isSlider),
            Repeater::make('hero_slides')->label('Ảnh trình chiếu')->visible($isSlider)
                ->defaultItems(2)->minItems(2)->maxItems(6)->reorderableWithButtons()
                ->addActionLabel('Thêm ảnh trình chiếu')->columns(['lg' => 2])->schema([
                    $imageField('desktop', 'Ảnh máy tính')->required(),
                    $imageField('mobile', 'Ảnh điện thoại', mobile: true),
                ]),
        ];
    }

    private function productPlaceholderFields(string $theme): array
    {
        $usesCustomImage = fn (Get $get): bool => $get('product_placeholder.mode') === 'custom';

        return [
            Select::make('product_placeholder.mode')->label('Nguồn ảnh')->options([
                'theme' => 'Ảnh mặc định của giao diện',
                'generic' => 'Ảnh chung',
                'custom' => 'Ảnh tùy chỉnh',
            ])->default('theme')->required()->live()
                ->belowContent(fn (Get $get) => $usesCustomImage($get) ? null : view('components.admin.image-preview', [
                    'src' => Storefront::resolveProductFallbackUrl($theme, ['mode' => $get('product_placeholder.mode')]),
                    'label' => Storefront::THEMES[$theme],
                    'previewKey' => 'product_placeholder',
                ])),
            ImageField::make('product_placeholder.url', 'storefront')->label('Ảnh tùy chỉnh')->placeholder('https://…')->url()
                ->regex('~^https://~i')->visible($usesCustomImage)->required($usesCustomImage),
        ];
    }

    public function save(): void
    {
        $this->persist();
    }

    public function activate(): void
    {
        $this->persist(activate: true);
    }

    private function persist(bool $activate = false): void
    {
        $theme = $this->editingTheme;
        abort_unless($theme !== null, 404);

        $state = $this->form->getState();
        DB::transaction(function () use ($state, $theme, $activate): void {
            StorefrontSetting::firstOrCreate(['id' => 1], ['theme' => Storefront::DEFAULT_THEME]);
            $settings = StorefrontSetting::lockForUpdate()->findOrFail(1);
            $options = $settings->options ?? [];
            $options['themes'][$theme] = array_replace(
                $options['themes'][$theme] ?? [],
                Arr::except($state, ['admin_theme', 'product_placeholder']),
            );
            $options['product_placeholders'][$theme] = $state['product_placeholder'];

            if ($settings->theme === $theme && isset($state['admin_theme'])) {
                $options['admin_theme'] = $state['admin_theme'];
            }

            $settings->update([
                'theme' => $activate ? $theme : $settings->theme,
                'options' => $options,
            ]);
        });

        Notification::make()->title($activate ? 'Đã áp dụng giao diện cửa hàng' : 'Đã lưu giao diện cửa hàng')->success()->send();
        $this->redirect(static::getUrl($activate ? [] : ['theme' => $theme]));
    }
}
