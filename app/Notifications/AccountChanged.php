<?php

namespace App\Notifications;

class AccountChanged extends AdminNotification
{
    public const ROLE_CHANGED = 'role_changed';

    public const DEACTIVATED = 'deactivated';

    public const REACTIVATED = 'reactivated';

    public const PASSWORD_CHANGED = 'password_changed';

    public function __construct(
        public string $change,
        public ?string $actorName,
        public ?string $roleBefore = null,
        public ?string $roleAfter = null,
    ) {}

    public static function type(): string
    {
        return 'account_changed';
    }

    protected function title(): string
    {
        return match ($this->change) {
            self::ROLE_CHANGED => 'Vai trò của bạn đã thay đổi',
            self::DEACTIVATED => 'Tài khoản của bạn đã bị khóa',
            self::REACTIVATED => 'Tài khoản của bạn đã được mở lại',
            self::PASSWORD_CHANGED => 'Mật khẩu của bạn đã được đổi',
            default => 'Tài khoản của bạn đã thay đổi',
        };
    }

    protected function body(): ?string
    {
        $by = 'Thực hiện bởi '.($this->actorName ?? 'hệ thống');

        return match ($this->change) {
            self::ROLE_CHANGED => $this->roleBefore.' → '.$this->roleAfter.' · '.$by,
            self::PASSWORD_CHANGED => $by.'. Nếu bạn không yêu cầu thay đổi này, hãy liên hệ quản trị viên.',
            default => $by,
        };
    }

    protected function url(): ?string
    {
        return $this->change === self::DEACTIVATED ? null : AdminUrl::profile();
    }

    protected function actionLabel(): string
    {
        return 'Mở hồ sơ';
    }

    protected function icon(): string
    {
        return match ($this->change) {
            self::PASSWORD_CHANGED => 'heroicon-o-key',
            self::DEACTIVATED => 'heroicon-o-lock-closed',
            self::REACTIVATED => 'heroicon-o-lock-open',
            default => 'heroicon-o-user-circle',
        };
    }

    protected function color(): string
    {
        return in_array($this->change, [self::DEACTIVATED, self::PASSWORD_CHANGED], true) ? 'warning' : 'info';
    }
}
