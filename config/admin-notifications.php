<?php

return [

    /*
    | Notify catalog managers when a product or variant falls to or below this
    | quantity after an order deduction or a manual stock adjustment.
    */
    'low_stock_threshold' => (int) env('ADMIN_LOW_STOCK_THRESHOLD', 5),

    /*
    | Absolute admin address used for links in notification emails. Panel
    | notifications use relative links, so they work without this setting.
    | On the admin surface the application URL is used when this is empty.
    */
    'admin_url' => env('ADMIN_URL'),

    // How often the admin notification bell checks for new notifications.
    'polling_interval' => env('ADMIN_NOTIFICATIONS_POLLING', '30s'),

    // Read notifications older than this many days are deleted every day.
    'prune_read_after_days' => (int) env('ADMIN_NOTIFICATIONS_PRUNE_DAYS', 90),

    // Whether new accounts start with email turned on for every notification type.
    'default_mail_enabled' => (bool) env('ADMIN_NOTIFICATIONS_DEFAULT_MAIL', false),

    /*
    | These values are defaults: admins can change them under Cài đặt → Cài đặt
    | hệ thống (App\Admin\Settings\AdminSettings). On the admin surface the
    | saved values are written back into this config at boot.
    */

];
