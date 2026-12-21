<?php

namespace App\Notifications;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for admin notifications. Panel (database) notifications are written
 * synchronously so the bell updates at once; emails go through the default
 * queue. Subclasses hold only scalar data so queued copies need no models.
 */
abstract class AdminNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Admin emails are written for Vietnamese staff, also when sent from the storefront surface. */
    public $locale = 'vi';

    /** Key in NotificationPreferences::TYPES. */
    abstract public static function type(): string;

    abstract protected function title(): string;

    abstract protected function body(): ?string;

    /** Path relative to the admin host, or null when there is nothing to open. */
    protected function url(): ?string
    {
        return null;
    }

    protected function actionLabel(): string
    {
        return 'Xem chi tiết';
    }

    protected function icon(): string
    {
        return 'heroicon-o-bell';
    }

    protected function color(): string
    {
        return 'info';
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? NotificationPreferences::channels($notifiable, static::type()) : [];
    }

    /** @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function databaseType(object $notifiable): string
    {
        return static::type();
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $notification = FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon($this->icon())
            ->iconColor($this->color());

        if (($url = $this->url()) !== null) {
            $notification->actions([
                Action::make('open')->label($this->actionLabel())->url($url)->markAsRead(),
            ]);
        }

        return $notification->getDatabaseMessage();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = AdminMail::message()
            ->subject($this->title())
            ->greeting('Xin chào '.($notifiable->name ?? '').',')
            ->line($this->title().'.');

        if (filled($body = $this->body())) {
            $message->line($body);
        }

        if (($url = AdminUrl::absolute($this->url())) !== null) {
            $message->action($this->actionLabel(), $url);
        }

        return $message->line('Bạn có thể đổi cách nhận thông báo trong Cài đặt → Cài đặt thông báo.');
    }

    protected static function money(mixed $amount): string
    {
        return number_format((float) $amount, 0, ',', '.').' ₫';
    }
}
