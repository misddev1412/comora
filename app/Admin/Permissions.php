<?php

namespace App\Admin;

/**
 * Registry of every admin permission. Roles store a subset of these keys;
 * administrators (users.is_admin) implicitly hold all of them.
 */
final class Permissions
{
    public const GROUPS = [
        'Bảng điều khiển' => [
            'dashboard.view' => 'Xem toàn bộ số liệu bảng điều khiển',
        ],
        'Báo giá' => [
            'quotes.manage' => 'Xem và xử lý yêu cầu báo giá',
            'quotes.delete' => 'Xóa yêu cầu báo giá',
            'quotes.export' => 'Xuất CSV yêu cầu báo giá',
        ],
        'Đơn hàng' => [
            'orders.view' => 'Xem đơn hàng',
            'orders.manage' => 'Tạo và cập nhật đơn hàng',
            'orders.fulfill' => 'Xuất kho và cập nhật giao hàng',
            'orders.payments' => 'Ghi nhận thanh toán',
            'orders.history' => 'Xem lịch sử và đối soát thanh toán',
            'orders.delivery_history' => 'Xem lịch sử giao hàng',
            'orders.refund' => 'Hoàn tiền và thao tác nâng cao',
            'orders.delete' => 'Xóa đơn hàng',
            'orders.export' => 'Xuất CSV đơn hàng',
        ],
        'Danh mục' => [
            'catalog.manage' => 'Quản lý sản phẩm, danh mục, thương hiệu, model xe',
            'media.manage' => 'Quản lý thư viện ảnh',
        ],
        'Nội dung & cửa hàng' => [
            'content.manage' => 'Quản lý bài viết',
            'storefront.manage' => 'Giao diện, menu và liên hệ cửa hàng',
        ],
        'Hệ thống' => [
            'users.manage' => 'Quản lý tài khoản',
            'roles.manage' => 'Quản lý vai trò và phân quyền',
            'activity.view' => 'Xem nhật ký hoạt động',
            'settings.manage' => 'Cài đặt hệ thống và giao diện admin',
        ],
    ];

    /** Permissions of the built-in staff roles; mirrors the original hard-coded rules. */
    public const SYSTEM_ROLES = [
        'sales' => [
            'name' => 'Bán hàng',
            'permissions' => ['quotes.manage', 'orders.view', 'orders.manage', 'orders.delivery_history'],
        ],
        'warehouse' => [
            'name' => 'Kho',
            'permissions' => ['catalog.manage', 'media.manage', 'orders.view', 'orders.fulfill', 'orders.delivery_history'],
        ],
        'accounting' => [
            'name' => 'Kế toán',
            'permissions' => ['orders.view', 'orders.payments', 'orders.history'],
        ],
    ];

    /** Only administrators may put these into a role: they let the holder manage accounts and access. */
    public const ADMIN_ONLY = ['users.manage', 'roles.manage'];

    /** @return array<string, string> */
    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function label(string $key): string
    {
        return self::all()[$key] ?? $key;
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }
}
