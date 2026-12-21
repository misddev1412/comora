<?php

namespace App\Admin\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * System settings edited on the "Cài đặt hệ thống" page. Values live in the
 * admin_settings table (key => jsonb value), are cached until the next save
 * and fall back to config (env) defaults when unset or when the table is not
 * there yet (fresh install before migrate).
 */
class AdminSettings
{
    public const CACHE_KEY = 'admin-settings';

    public const LOW_STOCK_THRESHOLD = 'notifications.low_stock_threshold';

    public const POLLING_INTERVAL = 'notifications.polling_interval';

    public const PRUNE_READ_AFTER_DAYS = 'notifications.prune_read_after_days';

    public const DEFAULT_MAIL_ENABLED = 'notifications.default_mail_enabled';

    public const MAIL_FROM_NAME = 'mail.from_name';

    public const MAIL_FROM_ADDRESS = 'mail.from_address';

    public const MAIL_SIGNATURE = 'mail.signature';

    public const COMPANY_NAME = 'company.name';

    public const COMPANY_PHONE = 'company.phone';

    public const COMPANY_ADDRESS = 'company.address';

    public const COMPANY_TAX_CODE = 'company.tax_code';

    /** Stored value meaning "do not poll"; config uses null for the same. */
    public const POLLING_OFF = 'off';

    public const POLLING_OPTIONS = [
        self::POLLING_OFF => 'Tắt',
        '10s' => '10 giây',
        '30s' => '30 giây',
        '60s' => '60 giây',
    ];

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    /** @param  array<string, mixed>|null  $defaults  Fixed fallbacks by key; null reads config each time. */
    public function __construct(private ?array $defaults = null) {}

    /** Same stored values, with fixed fallbacks instead of the current config. */
    public function withDefaults(array $defaults): static
    {
        $copy = clone $this;
        $copy->defaults = $defaults;

        return $copy;
    }

    /**
     * Fallbacks read from config (env). On the admin surface the service
     * provider snapshots these before it writes the effective values back.
     *
     * @return array<string, mixed>
     */
    public static function configDefaults(): array
    {
        $polling = config('admin-notifications.polling_interval');

        return [
            self::LOW_STOCK_THRESHOLD => (int) config('admin-notifications.low_stock_threshold', 5),
            self::POLLING_INTERVAL => filled($polling) ? (string) $polling : self::POLLING_OFF,
            self::PRUNE_READ_AFTER_DAYS => (int) config('admin-notifications.prune_read_after_days', 90),
            self::DEFAULT_MAIL_ENABLED => (bool) config('admin-notifications.default_mail_enabled', false),
            self::MAIL_FROM_NAME => config('mail.from.name'),
            self::MAIL_FROM_ADDRESS => config('mail.from.address'),
            self::MAIL_SIGNATURE => null,
            self::COMPANY_NAME => 'Comora',
            self::COMPANY_PHONE => null,
            self::COMPANY_ADDRESS => null,
            self::COMPANY_TAX_CODE => null,
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::configDefaults());
    }

    public function get(string $key): mixed
    {
        return $this->storedValue($key) ?? $this->defaultValue($key);
    }

    /** Value saved by an admin, or null when the setting uses its default. */
    public function storedValue(string $key): mixed
    {
        $stored = $this->stored()[$key] ?? null;

        return $stored === '' ? null : $stored;
    }

    public function defaultValue(string $key): mixed
    {
        return ($this->defaults ?? self::configDefaults())[$key] ?? null;
    }

    /** @param  array<string, mixed>  $values  Known keys only; null or '' clears a value back to its default. */
    public function save(array $values): void
    {
        $now = now();
        $rows = [];
        foreach (array_intersect_key($values, array_flip(self::keys())) as $key => $value) {
            $rows[] = [
                'key' => $key,
                'value' => $value === null || $value === '' ? null : json_encode($value, JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('admin_settings')->upsert($rows, ['key'], ['value', 'updated_at']);
        }

        $this->flush();
    }

    public function flush(): void
    {
        $this->stored = null;
        Cache::forget(self::CACHE_KEY);
    }

    public function lowStockThreshold(): int
    {
        return max(0, (int) $this->get(self::LOW_STOCK_THRESHOLD));
    }

    /** Filament polling interval such as "30s", or null when polling is off. */
    public function pollingInterval(): ?string
    {
        $interval = (string) $this->get(self::POLLING_INTERVAL);

        return $interval === self::POLLING_OFF || $interval === '' ? null : $interval;
    }

    public function pruneReadAfterDays(): int
    {
        return max(1, (int) $this->get(self::PRUNE_READ_AFTER_DAYS));
    }

    /** Whether new accounts start with email turned on for every notification type. */
    public function defaultMailEnabled(): bool
    {
        return (bool) $this->get(self::DEFAULT_MAIL_ENABLED);
    }

    public function mailFromAddress(): ?string
    {
        return filled($address = $this->get(self::MAIL_FROM_ADDRESS)) ? (string) $address : null;
    }

    public function mailFromName(): ?string
    {
        return filled($name = $this->get(self::MAIL_FROM_NAME)) ? (string) $name : null;
    }

    public function companyName(): string
    {
        return (string) ($this->get(self::COMPANY_NAME) ?: 'Comora');
    }

    /** Closing line(s) of admin emails: the signature, or the company name. */
    public function mailSignature(): string
    {
        return filled($signature = $this->get(self::MAIL_SIGNATURE)) ? trim((string) $signature) : $this->companyName();
    }

    /** @return list<string> Company details shown at the bottom of emails. */
    public function mailFooterLines(): array
    {
        return array_values(array_filter([
            $this->companyName(),
            filled($address = $this->get(self::COMPANY_ADDRESS)) ? 'Địa chỉ: '.$address : null,
            filled($phone = $this->get(self::COMPANY_PHONE)) ? 'Điện thoại: '.$phone : null,
            filled($tax = $this->get(self::COMPANY_TAX_CODE)) ? 'Mã số thuế: '.$tax : null,
        ]));
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            return $this->stored = Cache::rememberForever(self::CACHE_KEY, fn (): array => DB::table('admin_settings')
                ->pluck('value', 'key')
                ->filter(fn ($value): bool => $value !== null)
                ->map(fn (string $value): mixed => json_decode($value, true))
                ->all());
        } catch (Throwable) {
            // No table (or database) yet: use the defaults without caching the miss.
            return [];
        }
    }
}
