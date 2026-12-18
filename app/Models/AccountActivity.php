<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['subject_id', 'subject_name', 'subject_email', 'actor_id', 'actor_name', 'actor_email', 'event', 'role_before', 'role_after'])]
class AccountActivity extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = [
        'created' => 'Tạo tài khoản',
        'role_changed' => 'Đổi vai trò',
        'deleted' => 'Xóa tài khoản',
    ];

    public static function record(User $subject, string $event, ?User $actor, ?string $before, ?string $after): void
    {
        static::create([
            'subject_id' => $subject->getKey(),
            'subject_name' => $subject->name,
            'subject_email' => $subject->email,
            'actor_id' => $actor?->getKey(),
            'actor_name' => $actor?->name ?? 'Artisan (comora:make-admin)',
            'actor_email' => $actor?->email,
            'event' => $event,
            'role_before' => $before,
            'role_after' => $after,
        ]);
    }
}
