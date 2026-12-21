<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent from Cài đặt hệ thống to check the mail setup; always by email, ignoring notification preferences. */
class TestMail extends Notification implements ShouldQueue
{
    use Queueable;

    /** Admin emails are written for Vietnamese staff on both surfaces. */
    public $locale = 'vi';

    public function __construct(public ?string $requestedBy = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return AdminMail::message()
            ->subject('Email thử từ trang quản trị')
            ->greeting('Xin chào '.($notifiable->name ?? '').',')
            ->line('Đây là email thử được gửi từ Cài đặt → Cài đặt hệ thống.')
            ->line('Nếu bạn nhận được email này, cấu hình gửi email đang hoạt động.')
            ->line('Thời điểm gửi: '.now()->timezone(config('app.timezone'))->format('H:i d/m/Y').'.');
    }
}
