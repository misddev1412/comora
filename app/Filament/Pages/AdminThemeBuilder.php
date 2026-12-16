<?php

namespace App\Filament\Pages;

use App\Admin\AdminAppearance;
use App\Filament\Forms\ImageField;
use App\Models\AdminTheme;
use App\Models\StorefrontSetting;
use App\Storefront\Storefront;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Attributes\Url;
use UnitEnum;

class AdminThemeBuilder extends Page
{
    protected static ?string $title = 'Giao diện quản trị';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected string $view = 'filament.pages.admin-theme-builder';

    #[Url(as: 'theme', keep: true)]
    public ?int $themeId = null;

    public array $data = [];

    public function mount(): void
    {
        if (! request()->query->has('theme')) {
            $this->themeId = app(AdminAppearance::class)->activeTheme?->id;
        }

        $this->updatedThemeId();
    }

    public function updatedThemeId(): void
    {
        $theme = $this->themeId === null ? null : AdminTheme::findOrFail($this->themeId);
        $this->form->fill(['name' => $theme?->name] + ($theme
            ? AdminAppearance::normalize($theme->settings)
            : app(AdminAppearance::class)->settings));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Nhận diện')->schema([
                TextInput::make('name')->label('Tên giao diện')->required()->maxLength(100)
                    ->unique('admin_themes', 'name', ignorable: fn () => AdminTheme::find($this->themeId)),
                TextInput::make('brand')->label('Tên hiển thị')->required()->maxLength(100)->live(debounce: 250),
                ImageField::make('logo', 'admin', preview: 'logo')->label('URL logo')->url()->regex('~^https://~')->live(debounce: 350),
            ]),
            Section::make('Màu và hình dạng')->columns(2)->schema([
                $this->colorField('accent', 'Màu nhấn'),
                $this->colorField('sidebar', 'Màu thanh bên'),
                $this->colorField('canvas', 'Màu nền sáng'),
                Select::make('radius')->label('Bo góc')->options([
                    'square' => 'Nhẹ', 'soft' => 'Vừa', 'round' => 'Tròn',
                ])->required()->live(),
            ]),
        ])->statePath('data');
    }

    private function colorField(string $name, string $label): ColorPicker
    {
        return ColorPicker::make($name)->label($label)->regex(AdminAppearance::HEX)->required()
            ->live(debounce: 300)
            ->extraInputAttributes(fn (ColorPicker $component): array => [
                'x-on:input.debounce.300ms' => 'if (/^#[0-9a-fA-F]{6}$/.test($el.value)) $wire.$set('
                    .Js::from($component->getStatePath()).', $el.value)',
            ]);
    }

    public function save(): void
    {
        $this->persist(false);
    }

    public function applyTheme(): void
    {
        $this->persist(true);
    }

    public function followStorefront(): void
    {
        DB::transaction(function () {
            DB::select('SELECT pg_advisory_xact_lock(?)', [79191201]);
            AdminTheme::where('is_active', true)->update(['is_active' => false]);
            StorefrontSetting::firstOrCreate(['id' => 1], ['theme' => Storefront::DEFAULT_THEME]);
            $storefront = StorefrontSetting::lockForUpdate()->findOrFail(1);
            $options = $storefront->options ?? [];
            $options['admin_theme'] = Storefront::FOLLOW_STOREFRONT;
            $storefront->update(['options' => $options]);
        });

        Notification::make()->title('Quản trị đang dùng giao diện cửa hàng')->success()->send();
        $this->redirect(static::getUrl());
    }

    protected function getViewData(): array
    {
        $settings = AdminAppearance::normalize($this->data);

        return [
            'themes' => AdminTheme::orderBy('name')->pluck('name', 'id'),
            'appearance' => app(AdminAppearance::class),
            'preview' => [
                'brand' => $settings['brand'],
                'logo' => $settings['logo'],
                'variables' => AdminAppearance::cssVariables($settings),
                'primary' => AdminAppearance::primaryPalette($settings['accent']),
            ],
        ];
    }

    private function persist(bool $apply): void
    {
        $data = $this->form->getState();
        $theme = DB::transaction(function () use ($apply, $data): AdminTheme {
            DB::select('SELECT pg_advisory_xact_lock(?)', [79191201]);
            $theme = $this->themeId === null ? new AdminTheme : AdminTheme::findOrFail($this->themeId);
            $settings = AdminAppearance::normalize($data);
            if ($apply) {
                AdminTheme::where('is_active', true)->whereKeyNot($theme->id ?? 0)->update(['is_active' => false]);
                $theme->is_active = true;
                $theme->published_settings = $settings + ['name' => $data['name']];
            } elseif ($theme->is_active && $theme->published_settings === null) {
                $theme->published_settings = $theme->settings + ['name' => $theme->name];
            }

            $theme->fill(['name' => $data['name'], 'settings' => $settings])->save();

            return $theme;
        });

        $this->themeId = $theme->id;
        Notification::make()->title($apply ? 'Đã áp dụng giao diện quản trị' : 'Đã lưu bản nháp')->success()->send();

        if ($apply) {
            $this->redirect(static::getUrl());
        }
    }
}
