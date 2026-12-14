<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class AdminThemePreview extends Page
{
    protected static ?string $title = 'Tổng quan';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.admin-theme-preview';

    public function getExtraBodyAttributes(): array
    {
        return ['data-admin-theme-preview' => ''];
    }
}
