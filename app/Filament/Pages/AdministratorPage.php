<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

abstract class AdministratorPage extends Page
{
    /** Permission key (see App\Admin\Permissions) required to open the page. */
    protected static string $permission;

    public static function canAccess(): bool
    {
        return Gate::allows(static::$permission);
    }
}
