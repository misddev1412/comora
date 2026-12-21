<?php

namespace App\Filament\Pages;

use App\Admin\AdminAppearance;
use App\Filament\ActionIcons;
use App\Filament\Forms\ImageField;
use App\Models\AdminTheme;
use App\Models\StorefrontSetting;
use App\Storefront\Storefront;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use UnitEnum;

class AdminThemeBuilder extends AdministratorPage
{
    protected static string $permission = 'settings.manage';

    protected static ?string $title = 'Giao diện quản trị';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected string $view = 'filament.pages.admin-theme-builder';

    #[Url(as: 'theme', keep: true)]
    public ?int $themeId = null;

    public array $data = [];

    #[Locked]
    public array $savedSnapshot = [];

    #[Locked]
    public bool $hasChanges = false;

    public function mount(): void
    {
        if (! request()->query->has('theme')) {
            $this->themeId = app(AdminAppearance::class)->activeTheme?->id;
        }

        $this->loadSelectedTheme();
    }

    public function updatedThemeId(): void
    {
        $this->loadSelectedTheme();
    }

    public function updatedData(): void
    {
        $this->hasChanges = $this->hasUnsavedChanges();
    }

    public function hasUnsavedChanges(): bool
    {
        return $this->normalizedState($this->data) !== $this->savedSnapshot;
    }

    public function switchTheme(?int $themeId): void
    {
        if ($themeId === $this->themeId) {
            return;
        }

        if ($this->hasUnsavedChanges()) {
            $this->mountAction('confirmSwitchTheme', ['themeId' => $themeId]);

            return;
        }

        $this->themeId = $themeId;
        $this->loadSelectedTheme();
    }

    public function confirmSwitchThemeAction(): Action
    {
        return Action::make('confirmSwitchTheme')
            ->requiresConfirmation()
            ->color('warning')
            ->modalHeading('Bỏ các thay đổi chưa lưu?')
            ->modalDescription('Các thay đổi hiện tại chưa được lưu sẽ bị mất khi chuyển sang giao diện khác.')
            ->modalSubmitActionLabel('Bỏ thay đổi và chuyển')
            ->action(function (array $arguments): void {
                $nextId = $arguments['themeId'] ?? null;
                $this->themeId = $nextId === null ? null : (int) $nextId;
                $this->loadSelectedTheme();
            });
    }

    public function deleteThemeAction(): Action
    {
        return Action::make('deleteTheme')
            ->label('Xóa giao diện')
            ->icon(ActionIcons::DELETE)
            ->color('danger')
            ->outlined()
            ->requiresConfirmation()
            ->modalHeading('Xóa giao diện quản trị?')
            ->modalDescription(function (): string {
                $name = $this->themeId !== null ? AdminTheme::whereKey($this->themeId)->value('name') : null;

                return $name !== null
                    ? "Giao diện \"{$name}\" sẽ bị xóa vĩnh viễn và không thể khôi phục."
                    : 'Giao diện này sẽ bị xóa vĩnh viễn và không thể khôi phục.';
            })
            ->modalSubmitActionLabel('Xóa giao diện')
            ->modalSubmitAction(fn (Action $action): Action => $action->icon(ActionIcons::DELETE))
            ->visible(fn (): bool => $this->themeId !== null)
            ->action(fn () => $this->deleteTheme());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Nhận diện')->schema([
                TextInput::make('name')->label('Tên giao diện')->required()->maxLength(100)
                    ->unique('admin_themes', 'name', ignorable: fn () => AdminTheme::find($this->themeId))
                    ->live(debounce: 250),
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
            'hasUnsavedChanges' => $this->hasUnsavedChanges(),
            'preview' => [
                'brand' => $settings['brand'],
                'logo' => $settings['logo'],
                'variables' => AdminAppearance::cssVariables($settings),
                'primary' => AdminAppearance::primaryPalette($settings['accent']),
            ],
        ];
    }

    private function loadSelectedTheme(): void
    {
        $theme = $this->themeId === null ? null : AdminTheme::findOrFail($this->themeId);
        $this->form->fill(['name' => $theme?->name] + ($theme
            ? AdminAppearance::normalize($theme->settings)
            : app(AdminAppearance::class)->settings));
        $this->savedSnapshot = $this->normalizedState($this->data);
        $this->hasChanges = false;
    }

    private function normalizedState(array $state): array
    {
        return ['name' => trim((string) ($state['name'] ?? ''))] + AdminAppearance::normalize($state);
    }

    private function deleteTheme(): void
    {
        if ($this->themeId === null) {
            Notification::make()
                ->title('Chưa chọn giao diện để xóa')
                ->warning()
                ->send();

            return;
        }

        $result = DB::transaction(function (): array {
            DB::select('SELECT pg_advisory_xact_lock(?)', [79191201]);

            $theme = AdminTheme::find($this->themeId);

            if ($theme === null) {
                return ['status' => 'missing'];
            }

            if ($theme->is_active) {
                return ['status' => 'active', 'name' => $theme->name];
            }

            $name = $theme->name;
            $theme->delete();

            return ['status' => 'deleted', 'name' => $name];
        });

        if ($result['status'] === 'active') {
            Notification::make()
                ->title('Không thể xóa giao diện đang được áp dụng')
                ->body('Hãy chuyển sang giao diện khác hoặc dùng giao diện cửa hàng trước khi xóa.')
                ->danger()
                ->send();

            return;
        }

        if ($result['status'] === 'missing') {
            Notification::make()
                ->title('Giao diện không còn tồn tại')
                ->warning()
                ->send();
        } else {
            Notification::make()
                ->title("Đã xóa giao diện \"{$result['name']}\"")
                ->success()
                ->send();
        }

        $this->themeId = AdminTheme::where('is_active', true)->value('id');
        $this->loadSelectedTheme();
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
        $this->savedSnapshot = $this->normalizedState($this->data);
        $this->hasChanges = false;
        Notification::make()->title($apply ? 'Đã áp dụng giao diện quản trị' : 'Đã lưu bản nháp')->success()->send();

        if ($apply) {
            $this->redirect(static::getUrl());
        }
    }
}
