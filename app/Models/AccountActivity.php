<?php

namespace App\Models;

use App\Admin\Permissions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['subject_type', 'subject_id', 'subject_name', 'subject_email', 'actor_id', 'actor_name', 'actor_email', 'event', 'role_before', 'role_after', 'role_before_name', 'role_after_name', 'details', 'ip_address'])]
class AccountActivity extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = [
        'created' => 'Tạo tài khoản',
        'role_changed' => 'Đổi vai trò',
        'activated' => 'Kích hoạt tài khoản',
        'deactivated' => 'Vô hiệu hóa tài khoản',
        'deleted' => 'Xóa tài khoản',
        'login' => 'Đăng nhập',
        'login_failed' => 'Đăng nhập thất bại',
        'password_reset' => 'Đặt lại mật khẩu qua email',
        'mfa_enabled' => 'Bật xác thực hai lớp',
        'mfa_disabled' => 'Tắt xác thực hai lớp',
        'mfa_reset' => 'Đặt lại xác thực hai lớp',
        'sessions_revoked' => 'Buộc đăng xuất',
        'logout_others' => 'Đăng xuất thiết bị khác',
        'role_created' => 'Tạo vai trò',
        'role_updated' => 'Sửa vai trò',
        'role_deleted' => 'Xóa vai trò',
    ];

    /** Sign-in related events, grouped in the activity filters. */
    public const SIGN_IN_EVENTS = ['login', 'login_failed', 'password_reset'];

    public const SUBJECT_TYPES = [
        'user' => 'Tài khoản',
        'role' => 'Vai trò',
    ];

    /** @param  array<string, mixed>|null  $details */
    public static function record(User $subject, string $event, ?User $actor, ?string $before, ?string $after, ?array $details = null): self
    {
        return static::create([
            'subject_type' => 'user',
            'subject_id' => $subject->getKey(),
            'subject_name' => $subject->name,
            'subject_email' => $subject->email,
            ...static::actorAttributes($actor),
            'event' => $event,
            'role_before' => $before,
            'role_after' => $after,
            'role_before_name' => static::roleNameSnapshot($before),
            'role_after_name' => static::roleNameSnapshot($after),
            'details' => $details,
            'ip_address' => static::requestIp(),
        ]);
    }

    /** A sign-in event performed by the account itself. */
    public static function recordOwn(User $user, string $event): self
    {
        return static::record($user, $event, $user, null, null);
    }

    /** A failed sign-in; the email may match no account, and the visitor is not signed in. */
    public static function recordFailedLogin(?User $user, ?string $email): self
    {
        return static::create([
            'subject_type' => 'user',
            'subject_id' => $user?->getKey(),
            'subject_name' => $user?->name,
            'subject_email' => $user?->email ?? ($email !== null ? mb_substr(trim($email), 0, 255) : null),
            'actor_id' => null,
            'actor_name' => 'Khách (chưa đăng nhập)',
            'actor_email' => null,
            'event' => 'login_failed',
            'ip_address' => static::requestIp(),
        ]);
    }

    /** @param  array<string, mixed>|null  $details */
    public static function recordRole(Role $role, string $event, ?User $actor, ?array $details = null): self
    {
        return static::create([
            'subject_type' => 'role',
            'subject_id' => $role->getKey(),
            'subject_name' => $role->name,
            'subject_email' => null,
            ...static::actorAttributes($actor),
            'event' => $event,
            'details' => ['key' => $role->key, ...$details ?? []],
            'ip_address' => static::requestIp(),
        ]);
    }

    /** Role label as stored at record time, falling back to the current label for older rows. */
    public function roleLabel(string $side): ?string
    {
        $key = $this->getAttribute('role_'.$side);

        if ($key === null) {
            return null;
        }

        return $this->getAttribute('role_'.$side.'_name') ?? User::roleLabel($key);
    }

    /** Human readable summary of `details` (permission and name changes of a role). */
    public function detailsSummary(): ?string
    {
        $details = $this->details ?? [];
        $parts = [];

        if (isset($details['name'])) {
            $parts[] = 'Đổi tên: '.$details['name'][0].' → '.$details['name'][1];
        }

        if (! empty($details['added'])) {
            $parts[] = 'Thêm quyền: '.implode(', ', array_map(Permissions::label(...), $details['added']));
        }

        if (! empty($details['removed'])) {
            $parts[] = 'Bỏ quyền: '.implode(', ', array_map(Permissions::label(...), $details['removed']));
        }

        if (isset($details['permissions'])) {
            $parts[] = 'Quyền: '.(implode(', ', array_map(Permissions::label(...), $details['permissions'])) ?: 'không có');
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** @return array<string, mixed> */
    protected static function actorAttributes(?User $actor): array
    {
        return [
            'actor_id' => $actor?->getKey(),
            'actor_name' => $actor?->name ?? 'Artisan (comora:make-admin)',
            'actor_email' => $actor?->email,
        ];
    }

    protected static function roleNameSnapshot(?string $key): ?string
    {
        if ($key === null || in_array($key, ['admin', 'none'], true)) {
            return null;
        }

        return Role::query()->where('key', $key)->value('name') ?? User::STAFF_ROLES[$key] ?? null;
    }

    protected static function requestIp(): ?string
    {
        return app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip();
    }

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }
}
