<?php

namespace App\Filament\Pages;

use App\Filament\Forms\ImageField;
use App\Models\StorefrontSetting;
use App\Storefront\Storefront;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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

class StorefrontAppearance extends Page
{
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
            ...Arr::only($options, ['name', 'logo_url', 'hero_title', 'hero_accent', 'hero_description', 'hero_url']),
            'admin_theme' => $storefront->option('admin_theme', Storefront::FOLLOW_STOREFRONT),
            'product_placeholder' => $storefront->options['product_placeholders'][$theme] ?? ['mode' => 'theme'],
        ]);
    }

    public function getHeading(): string
    {
        return Storefront::THEMES[$this->editingTheme] ?? 'Giao diện cửa hàng';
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
                ->tabs([
                    Tab::make('Nhận diện')->icon(Heroicon::OutlinedIdentification)->schema([
                        Section::make('Thương hiệu')->schema([
                            TextInput::make('name')->label('Tên cửa hàng')->maxLength(100)->placeholder('MGA Forklift'),
                            ImageField::make('logo_url', 'storefront', fn (): ?string => $theme === 'forklift'
                                ? asset('themes/forklift/logo.png')
                                : null, preview: 'logo')->label('Logo cửa hàng')->placeholder('https://…')
                                ->url()->regex('~^https://~i'),
                        ])->columns(['lg' => 2]),
                        Section::make('Giao diện quản trị')->schema([
                            Select::make('admin_theme')->label('Giao diện quản trị mặc định')
                                ->helperText('Dùng khi chưa áp dụng giao diện quản trị tùy chỉnh.')
                                ->options([
                                    'neutral' => 'Trung tính',
                                    Storefront::FOLLOW_STOREFRONT => 'Theo giao diện cửa hàng',
                                ] + Storefront::THEMES)->required(),
                        ])->collapsed()->visible(fn (): bool => $theme === app(Storefront::class)->theme),
                    ]),
                    Tab::make('Ảnh sản phẩm')->icon(Heroicon::OutlinedCube)->schema([
                        Section::make('Ảnh mặc định sản phẩm')
                            ->description('Hiển thị khi sản phẩm chưa có ảnh.')
                            ->schema($this->productPlaceholderFields($theme)),
                    ]),
                    Tab::make('Ảnh bìa')->icon(Heroicon::OutlinedPhoto)->schema([
                        Section::make('Ảnh bìa và nội dung')
                            ->description('Dùng cho trang chủ khi phần ảnh bìa chưa được chỉnh riêng trong trình chỉnh sửa trực tiếp.')
                            ->schema([
                                TextInput::make('hero_title')->label('Tiêu đề ảnh bìa')->maxLength(100),
                                TextInput::make('hero_accent')->label('Dòng nhấn trên ảnh bìa')->maxLength(100),
                                Textarea::make('hero_description')->label('Mô tả ngắn trên ảnh bìa')->rows(3)->maxLength(250)->columnSpanFull(),
                                ImageField::make('hero_url', 'storefront', fn (): string => asset($theme === 'forklift'
                                    ? 'themes/forklift/fleet.jpg'
                                    : 'catalog/workshop.webp'), preview: 'banner')->label('Ảnh bìa')->placeholder('https://…')
                                    ->url()->regex('~^https://~i')->columnSpanFull(),
                            ])->columns(['lg' => 2]),
                    ]),
                ]),
        ])->statePath('data');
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
            $options['themes'][$theme] = Arr::except($state, ['admin_theme', 'product_placeholder']);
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
