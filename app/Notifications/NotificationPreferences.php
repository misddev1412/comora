<?php

namespace App\Notifications;

use App\Admin\Settings\AdminSettings;
use App\Models\User;

/**
 * Registry of admin notification types and each user's channel choices.
 * Preferences are stored in users.notification_preferences as
 * {type: {database: bool, mail: bool}}; panel notifications are on and
 * email is off unless the user changes them, or the account was created
 * while email was turned on for new users (see applyNewUserDefaults()).
 */
final class NotificationPreferences
{
    public const DATABASE = 'database';

    public const MAIL = 'mail';

    public const CHANNELS = [self::DATABASE, self::MAIL];

    public const DEFAULTS = [self::DATABASE => true, self::MAIL => false];

    /** @var array<string, array{label: string, description: string, permission: ?string}> */
    public const TYPES = [
        'quote_created' => [
            'label' => 'Yêu cầu báo giá mới',
            'description' => 'Khi khách gửi yêu cầu báo giá hoặc tư vấn từ cửa hàng.',
            'permission' => 'quotes.manage',
        ],
        'order_created' => [
            'label' => 'Đơn hàng mới',
            'description' => 'Khi có người tạo đơn thủ công hoặc chuyển báo giá thành đơn.',
            'permission' => 'orders.view',
        ],
        'order_fulfillment' => [
            'label' => 'Đơn cần xuất kho',
            'description' => 'Khi đơn chuyển sang “Đã xác nhận” hoặc “Đang xử lý”.',
            'permission' => 'orders.fulfill',
        ],
        'order_payment' => [
            'label' => 'Thanh toán đơn hàng',
            'description' => 'Khi có khoản thu, khoản hoàn hoặc đơn được thanh toán đủ.',
            'permission' => 'orders.history',
        ],
        'low_stock' => [
            'label' => 'Tồn kho thấp',
            'description' => 'Khi tồn kho của sản phẩm hoặc biến thể giảm xuống mức cảnh báo.',
            'permission' => 'catalog.manage',
        ],
        'account_changed' => [
            'label' => 'Thay đổi tài khoản của bạn',
            'description' => 'Khi người khác đổi vai trò, mật khẩu hoặc khóa, mở lại tài khoản của bạn.',
            'permission' => null,
        ],
        'account_created' => [
            'label' => 'Tài khoản mới',
            'description' => 'Khi có tài khoản quản trị mới được tạo.',
            'permission' => 'users.manage',
        ],
    ];

    public static function label(string $type): string
    {
        return self::TYPES[$type]['label'] ?? $type;
    }

    public static function permission(string $type): ?string
    {
        return self::TYPES[$type]['permission'] ?? null;
    }

    public static function isEligible(User $user, string $type): bool
    {
        if (! array_key_exists($type, self::TYPES)) {
            return false;
        }

        $permission = self::permission($type);

        return $permission === null || $user->hasPermission($permission);
    }

    /** @return list<string> Types the user can receive, in registry order. */
    public static function eligibleTypes(User $user): array
    {
        return array_values(array_filter(array_keys(self::TYPES), fn (string $type): bool => self::isEligible($user, $type)));
    }

    public static function enabled(User $user, string $type, string $channel): bool
    {
        $stored = $user->notification_preferences[$type][$channel] ?? null;

        return is_bool($stored) ? $stored : (self::DEFAULTS[$channel] ?? false);
    }

    /** @return list<string> Channels the user receives this type on. Eligibility is checked by the sender. */
    public static function channels(User $user, string $type): array
    {
        return array_values(array_filter(self::CHANNELS, fn (string $channel): bool => self::enabled($user, $type, $channel)
            && ($channel !== self::MAIL || filled($user->email))));
    }

    /** @return array<string, array{database: bool, mail: bool}> */
    public static function forUser(User $user): array
    {
        $preferences = [];
        foreach (self::eligibleTypes($user) as $type) {
            foreach (self::CHANNELS as $channel) {
                $preferences[$type][$channel] = self::enabled($user, $type, $channel);
            }
        }

        return $preferences;
    }

    /**
     * Give a new account the system default for email: when "Cài đặt hệ thống"
     * turns email on for new users, every type starts with email on. Choices
     * already stored on the account are kept.
     */
    public static function applyNewUserDefaults(User $user): void
    {
        if (! app(AdminSettings::class)->defaultMailEnabled() || filled($user->notification_preferences)) {
            return;
        }

        $preferences = [];
        foreach (array_keys(self::TYPES) as $type) {
            $preferences[$type] = [self::DATABASE => self::DEFAULTS[self::DATABASE], self::MAIL => true];
        }

        $user->forceFill(['notification_preferences' => $preferences])->saveQuietly();
    }

    /** Save the choices for types the user is eligible for; choices for other types are kept as they were. */
    public static function save(User $user, array $choices): void
    {
        $preferences = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        foreach (self::eligibleTypes($user) as $type) {
            foreach (self::CHANNELS as $channel) {
                $preferences[$type][$channel] = (bool) ($choices[$type][$channel] ?? self::DEFAULTS[$channel]);
            }
        }

        $user->forceFill(['notification_preferences' => $preferences])->saveQuietly();
    }
}
