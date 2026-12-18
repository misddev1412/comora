<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

abstract class AdministratorPage extends Page
{
    public static function canAccess(): bool
    {
        return Gate::allows('administer-panel');
    }
}
