<?php

namespace App\Providers;

use App\Admin\Settings\AdminSettings;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the system settings and, on the admin surface, writes the effective
 * values back into config so config('admin-notifications.*') and
 * config('mail.from') readers (such as the panel's notification polling)
 * follow what admins saved.
 */
class AdminSettingsServiceProvider extends ServiceProvider
{
    /** @var array<string, mixed> Config values from before the first write-back. */
    private static array $configDefaults = [];

    public function register(): void
    {
        $this->app->scoped(AdminSettings::class);
    }

    public function boot(): void
    {
        if (config('app.surface') === 'admin') {
            self::applyToConfig($this->app->make(AdminSettings::class));
        }
    }

    /** Write the effective settings into config; call again after saving settings. */
    public static function applyToConfig(AdminSettings $settings): void
    {
        // The first call sees env values only; later calls fall back to those, not to earlier write-backs.
        self::$configDefaults = self::$configDefaults ?: AdminSettings::configDefaults();
        $settings = $settings->withDefaults(self::$configDefaults);

        config([
            'admin-notifications.low_stock_threshold' => $settings->lowStockThreshold(),
            'admin-notifications.polling_interval' => $settings->pollingInterval(),
            'admin-notifications.prune_read_after_days' => $settings->pruneReadAfterDays(),
            'admin-notifications.default_mail_enabled' => $settings->defaultMailEnabled(),
            // Also covers mail not built by App\Notifications\AdminMail, such as password reset links.
            'mail.from.address' => $settings->mailFromAddress(),
            'mail.from.name' => $settings->mailFromName(),
        ]);
    }
}
