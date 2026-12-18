<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const STAFF_ROLES = [
        'sales' => 'Bán hàng',
        'warehouse' => 'Kho',
        'accounting' => 'Kế toán',
    ];

    public function hasAdminRole(string ...$roles): bool
    {
        return $this->is_admin === true || in_array($this->staff_role, $roles, true);
    }

    public function adminRole(): string
    {
        return $this->is_admin ? 'admin' : ($this->staff_role ?? 'none');
    }

    public function adminRoleLabel(): string
    {
        return self::roleLabel($this->adminRole());
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'admin' => 'Quản trị viên',
            'none' => 'Không có quyền vào admin',
            default => self::STAFF_ROLES[$role] ?? $role,
        };
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->hasAdminRole(...array_keys(self::STAFF_ROLES));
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
        ];
    }
}
