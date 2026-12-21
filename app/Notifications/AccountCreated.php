<?php

namespace App\Notifications;

class AccountCreated extends AdminNotification
{
    public function __construct(
        public int $userId,
        public string $name,
        public string $email,
        public string $role,
        public ?string $actorName,
    ) {}

    public static function type(): string
    {
        return 'account_created';
    }

    protected function title(): string
    {
        return 'Tài khoản mới: '.$this->name;
    }

    protected function body(): ?string
    {
        return implode(' · ', array_filter([
            $this->email,
            $this->role,
            'Tạo bởi '.($this->actorName ?? 'hệ thống'),
        ]));
    }

    protected function url(): ?string
    {
        return AdminUrl::user($this->userId);
    }

    protected function actionLabel(): string
    {
        return 'Mở tài khoản';
    }

    protected function icon(): string
    {
        return 'heroicon-o-user-plus';
    }
}
