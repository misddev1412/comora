<?php

use App\Providers\AdminSettingsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\NotificationServiceProvider;

return [
    AppServiceProvider::class,
    AdminSettingsServiceProvider::class,
    NotificationServiceProvider::class,
];
