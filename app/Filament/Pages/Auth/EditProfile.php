<?php

namespace App\Filament\Pages\Auth;

use App\Admin\Security\UserSessions;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;

class EditProfile extends BaseEditProfile
{
    public const PASSWORD_HINT = 'Tối thiểu 12 ký tự, gồm chữ hoa, chữ thường và chữ số.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('logoutOtherDevices')
                ->label('Đăng xuất khỏi các thiết bị khác')
                ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                ->color('gray')
                ->modalHeading('Đăng xuất khỏi các thiết bị khác?')
                ->modalDescription('Mọi phiên đăng nhập của bạn trên trình duyệt và thiết bị khác sẽ kết thúc. Phiên hiện tại vẫn được giữ.')
                ->modalSubmitActionLabel('Đăng xuất thiết bị khác')
                ->schema([
                    TextInput::make('password')
                        ->label('Mật khẩu hiện tại')
                        ->password()
                        ->revealable()
                        ->autocomplete('current-password')
                        ->required()
                        ->currentPassword(guard: Filament::getAuthGuard()),
                ])
                ->action(function (array $data): void {
                    /** @var User $user */
                    $user = $this->getUser();
                    UserSessions::revokeOthers($user, $data['password']);

                    Notification::make()->title('Đã đăng xuất khỏi các thiết bị khác.')->success()->send();
                }),
        ];
    }

    protected function getPasswordFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getPasswordFormComponent();

        return $component->helperText(self::PASSWORD_HINT);
    }
}
