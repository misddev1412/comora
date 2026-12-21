<?php

namespace App\Filament\Pages;

class AdminThemePreview extends AdministratorPage
{
    protected static string $permission = 'settings.manage';

    protected static ?string $title = 'Tổng quan';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.admin-theme-preview';

    public function getExtraBodyAttributes(): array
    {
        return ['data-admin-theme-preview' => ''];
    }
}
