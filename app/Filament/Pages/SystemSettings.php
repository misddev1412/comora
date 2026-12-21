<?php

namespace App\Filament\Pages;

use App\Admin\Settings\AdminSettings;
use App\Models\User;
use App\Notifications\TestMail;
use App\Providers\AdminSettingsServiceProvider;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Throwable;
use UnitEnum;

class SystemSettings extends AdministratorPage
{
    protected static string $permission = 'settings.manage';

    protected static ?string $title = 'Cài đặt hệ thống';

    protected static ?string $slug = 'system-settings';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected string $view = 'filament.pages.system-settings';

    public array $data = [];

    /** Form field => settings key. Dots in keys would nest the form state, so fields use underscores. */
    private const FIELDS = [
        'low_stock_threshold' => AdminSettings::LOW_STOCK_THRESHOLD,
        'polling_interval' => AdminSettings::POLLING_INTERVAL,
        'prune_read_after_days' => AdminSettings::PRUNE_READ_AFTER_DAYS,
        'default_mail_enabled' => AdminSettings::DEFAULT_MAIL_ENABLED,
        'mail_from_name' => AdminSettings::MAIL_FROM_NAME,
        'mail_from_address' => AdminSettings::MAIL_FROM_ADDRESS,
        'mail_signature' => AdminSettings::MAIL_SIGNATURE,
        'company_name' => AdminSettings::COMPANY_NAME,
        'company_phone' => AdminSettings::COMPANY_PHONE,
        'company_address' => AdminSettings::COMPANY_ADDRESS,
        'company_tax_code' => AdminSettings::COMPANY_TAX_CODE,
    ];

    /** Text overrides: the form shows only what was saved, with the default as placeholder, so saving never copies env defaults into the database. */
    private const OVERRIDE_FIELDS = ['mail_from_name', 'mail_from_address', 'mail_signature', 'company_name', 'company_phone', 'company_address', 'company_tax_code'];

    public function mount(): void
    {
        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông báo')
                ->description('Áp dụng cho mọi tài khoản quản trị.')
                ->columns(2)
                ->schema([
                    TextInput::make('low_stock_threshold')
                        ->label('Mức cảnh báo tồn kho thấp')
                        ->helperText('Báo khi tồn kho của sản phẩm hoặc biến thể giảm xuống bằng hoặc dưới mức này.')
                        ->integer()
                        ->minValue(0)
                        ->maxValue(100000)
                        ->required(),
                    Select::make('polling_interval')
                        ->label('Tự kiểm tra thông báo mới')
                        ->helperText('Chuông thông báo tự tải lại theo chu kỳ này. Khi tắt, thông báo mới hiện sau khi tải lại trang.')
                        ->options(AdminSettings::POLLING_OPTIONS)
                        ->selectablePlaceholder(false)
                        ->required(),
                    TextInput::make('prune_read_after_days')
                        ->label('Giữ thông báo đã đọc')
                        ->suffix('ngày')
                        ->helperText('Thông báo đã đọc cũ hơn số ngày này được xóa tự động mỗi ngày.')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(3650)
                        ->required(),
                    Toggle::make('default_mail_enabled')
                        ->label('Bật email cho tài khoản mới')
                        ->helperText('Tài khoản tạo sau khi bật sẽ nhận mọi loại thông báo qua email. Mỗi người vẫn có thể đổi trong Cài đặt thông báo.'),
                ]),
            Section::make('Email')
                ->description('Để trống để dùng cấu hình gửi email mặc định của máy chủ.')
                ->columns(2)
                ->schema([
                    TextInput::make('mail_from_name')
                        ->placeholder(fn (): ?string => $this->defaultFor('mail_from_name'))
                        ->label('Tên người gửi')
                        ->maxLength(120),
                    TextInput::make('mail_from_address')
                        ->placeholder(fn (): ?string => $this->defaultFor('mail_from_address'))
                        ->label('Địa chỉ người gửi')
                        ->email()
                        ->maxLength(255),
                    Textarea::make('mail_signature')
                        ->label('Chữ ký cuối email')
                        ->helperText('Hiện sau “Trân trọng,”. Để trống để dùng tên công ty.')
                        ->rows(3)
                        ->maxLength(500)
                        ->columnSpanFull(),
                ]),
            Section::make('Thông tin doanh nghiệp')
                ->description('Hiện ở cuối các email gửi từ trang quản trị.')
                ->columns(2)
                ->schema([
                    TextInput::make('company_name')
                        ->placeholder(fn (): ?string => $this->defaultFor('company_name'))
                        ->label('Tên công ty')
                        ->maxLength(255),
                    TextInput::make('company_phone')
                        ->label('Số điện thoại')
                        ->tel()
                        ->maxLength(32),
                    TextInput::make('company_address')
                        ->label('Địa chỉ')
                        ->maxLength(500),
                    TextInput::make('company_tax_code')
                        ->label('Mã số thuế')
                        ->maxLength(32),
                ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $values = [];
        foreach (self::FIELDS as $field => $key) {
            $value = $state[$field] ?? null;
            $values[$key] = is_string($value) ? trim($value) : $value;
        }
        $values[AdminSettings::LOW_STOCK_THRESHOLD] = (int) $values[AdminSettings::LOW_STOCK_THRESHOLD];
        $values[AdminSettings::PRUNE_READ_AFTER_DAYS] = (int) $values[AdminSettings::PRUNE_READ_AFTER_DAYS];
        $values[AdminSettings::DEFAULT_MAIL_ENABLED] = (bool) $values[AdminSettings::DEFAULT_MAIL_ENABLED];

        $settings = app(AdminSettings::class);
        $settings->save($values);
        AdminSettingsServiceProvider::applyToConfig($settings);
        $this->fillForm();

        Notification::make()->title('Đã lưu cài đặt hệ thống')->success()->send();
    }

    public function sendTestMailAction(): Action
    {
        return Action::make('sendTestMail')
            ->label('Gửi email thử')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Gửi email thử')
            ->modalDescription(fn (): string => 'Gửi một email thử tới '.$this->user()->email.' bằng cấu hình đã lưu. Hãy lưu thay đổi trước khi gửi.')
            ->modalSubmitActionLabel('Gửi')
            ->action(function (): void {
                $user = $this->user();

                try {
                    $user->notify(new TestMail($user->name));
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()
                        ->title('Không gửi được email thử')
                        ->body('Kiểm tra cấu hình gửi email của máy chủ rồi thử lại.')
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Đã xếp email thử vào hàng đợi')
                    ->body('Email sẽ được gửi tới '.$user->email.' trong ít phút. Nếu không nhận được, hãy kiểm tra hộp thư rác và tiến trình hàng đợi (queue).')
                    ->success()
                    ->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [$this->sendTestMailAction()];
    }

    private function fillForm(): void
    {
        $settings = app(AdminSettings::class);

        $state = [];
        foreach (self::FIELDS as $field => $key) {
            $state[$field] = in_array($field, self::OVERRIDE_FIELDS, true) ? $settings->storedValue($key) : $settings->get($key);
        }

        $this->form->fill($state);
    }

    private function defaultFor(string $field): ?string
    {
        $default = app(AdminSettings::class)->defaultValue(self::FIELDS[$field]);

        return filled($default) ? (string) $default : null;
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
