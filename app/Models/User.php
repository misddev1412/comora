<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    /** Built-in staff roles (seeded into the roles table). Custom roles live only in the database. */
    public const STAFF_ROLES = [
        'sales' => 'Bán hàng',
        'warehouse' => 'Kho',
        'accounting' => 'Kế toán',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'staff_role', 'key');
    }

    /** True for administrators, or when the user's role grants the permission (see App\Admin\Permissions). */
    public function hasPermission(string $permission): bool
    {
        if ($this->is_admin === true) {
            return true;
        }

        if ($this->staff_role === null) {
            return false;
        }

        return $this->role?->grants($permission) ?? false;
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /** Users (admins included) holding the permission. */
    public function scopeWithPermission(Builder $query, string $permission): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('is_admin', true)
            ->orWhereIn('staff_role', Role::query()
                ->select('key')
                ->whereRaw('permissions @> ?::jsonb', [json_encode([$permission])])));
    }

    public function adminRole(): string
    {
        return $this->is_admin ? 'admin' : ($this->staff_role ?? 'none');
    }

    public function adminRoleLabel(): string
    {
        if (! $this->is_admin && $this->staff_role !== null && $this->role !== null) {
            return $this->role->name;
        }

        return self::roleLabel($this->adminRole());
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'admin' => 'Quản trị viên',
            'none' => 'Không có quyền vào admin',
            default => Role::query()->where('key', $role)->value('name') ?? self::STAFF_ROLES[$role] ?? $role,
        };
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->isActive()
            && ($this->is_admin === true || $this->staff_role !== null);
    }

    public function isActive(): bool
    {
        // A freshly created model may not carry the database default yet.
        return $this->is_active !== false;
    }

    /** Administrators who can still sign in. */
    public function scopeActiveAdmins(Builder $query): Builder
    {
        return $query->where('is_admin', true)->where('is_active', true);
    }

    /** True when removing, demoting or deactivating this account would leave no active administrator. */
    public static function isLastActiveAdmin(User $user): bool
    {
        return $user->is_admin === true
            && $user->isActive()
            && static::query()->activeAdmins()->whereKeyNot($user->getKey())->doesntExist();
    }

    public function hasMultiFactorAuthentication(): bool
    {
        // The raw (encrypted) value is enough; no need to decrypt it.
        return filled($this->getAttributes()['app_authentication_secret'] ?? null);
    }

    /** Sessions authenticated before this moment are ended (see AppServiceProvider). */
    public function sessionsInvalidatedAfter(int $authenticatedAt): bool
    {
        return $this->sessions_invalidated_at !== null
            && $authenticatedAt < $this->sessions_invalidated_at->getTimestamp();
    }

    protected static function booted(): void
    {
        // Enabling or disabling two-factor authentication from one's own profile is audited;
        // resets by an administrator are recorded by UserResource instead.
        static::updated(function (User $user): void {
            if (! $user->wasChanged('app_authentication_secret') || Auth::id() !== $user->getKey()) {
                return;
            }

            $enabled = filled($user->app_authentication_secret);

            if ($enabled !== filled($user->getOriginal('app_authentication_secret'))) {
                AccountActivity::recordOwn($user, $enabled ? 'mfa_enabled' : 'mfa_disabled');
            }
        });
    }

    public function mediaFiles(): HasMany
    {
        return $this->hasMany(MediaFile::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'sessions_invalidated_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }
}
