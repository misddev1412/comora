<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Notifications\NotificationPreferences;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class NotificationSettings extends Page
{
    protected static ?string $title = 'Cài đặt thông báo';

    protected static ?string $slug = 'notification-settings';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected string $view = 'filament.pages.notification-settings';

    public array $data = [];

    public static function canAccess(): bool
    {
        return Auth::user() instanceof User;
    }

    public function mount(): void
    {
        $this->form->fill(NotificationPreferences::forUser($this->user()));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(array_map(
            fn (string $type): Section => Section::make(NotificationPreferences::label($type))
                ->description(NotificationPreferences::TYPES[$type]['description'])
                ->compact()
                ->columns(2)
                ->schema([
                    Toggle::make($type.'.database')->label('Trong admin'),
                    Toggle::make($type.'.mail')->label('Email'),
                ]),
            NotificationPreferences::eligibleTypes($this->user()),
        ))->statePath('data');
    }

    public function save(): void
    {
        NotificationPreferences::save($this->user(), $this->form->getState());
        $this->form->fill(NotificationPreferences::forUser($this->user()->refresh()));

        Notification::make()->title('Đã lưu cài đặt thông báo')->success()->send();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
