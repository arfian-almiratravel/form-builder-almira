<?php

namespace App\Models;

use App\Support\PermissionCatalog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property int $role_id
 * @property Carbon|null $password_set_at
 * @property bool $is_active
 * @property string|null $two_factor_method
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_pending_method
 * @property string|null $two_factor_pending_secret
 * @property Carbon|null $two_factor_confirmed_at
 * @property array<int, string>|null $two_factor_recovery_codes
 * @property string|null $two_factor_email_code_hash
 * @property Carbon|null $two_factor_email_code_expires_at
 * @property Carbon|null $two_factor_email_code_sent_at
 * @property int $two_factor_email_code_attempts
 * @property Carbon|null $submissions_new_since
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Role $role
 * @property-read Collection<int, UserInvitation> $invitations
 */
#[Fillable([
    'name',
    'email',
    'password',
    'role_id',
    'password_set_at',
    'is_active',
    'two_factor_method',
    'two_factor_secret',
    'two_factor_pending_method',
    'two_factor_pending_secret',
    'two_factor_confirmed_at',
    'two_factor_recovery_codes',
    'two_factor_email_code_hash',
    'two_factor_email_code_expires_at',
    'two_factor_email_code_sent_at',
    'two_factor_email_code_attempts',
    'submissions_new_since',
])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_secret',
    'two_factor_pending_secret',
    'two_factor_recovery_codes',
    'two_factor_email_code_hash',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>|null
     */
    private ?array $resolvedPermissionKeys = null;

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
            'role_id' => 'integer',
            'password_set_at' => 'datetime',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_pending_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_email_code_expires_at' => 'datetime',
            'two_factor_email_code_sent_at' => 'datetime',
            'two_factor_email_code_attempts' => 'integer',
            'submissions_new_since' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (User $user): void {
            if ($user->submissions_new_since === null) {
                $user->submissions_new_since = Carbon::now('UTC');
            }
        });
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return HasMany<UserInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function isSystemAdmin(): bool
    {
        return $this->role->isSystemAdmin();
    }

    /**
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        if ($this->resolvedPermissionKeys !== null) {
            return $this->resolvedPermissionKeys;
        }

        $role = $this->role;

        return $this->resolvedPermissionKeys = $role->isSystemAdmin()
            ? PermissionCatalog::keys()
            : array_values($role->permissions()
                ->pluck('key')
                ->map(static fn (mixed $key): string => (string) $key)
                ->all());
    }

    public function forgetPermissionCache(): void
    {
        $this->resolvedPermissionKeys = null;
    }

    public function hasPermission(string $key): bool
    {
        return $this->is_active && in_array($key, $this->permissionKeys(), true);
    }

    /**
     * @param  list<string>  $keys
     */
    public function hasAnyPermission(array $keys): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return array_intersect($keys, $this->permissionKeys()) !== [];
    }

    public function hasSetPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    public function hasEnabledTwoFactor(): bool
    {
        if ($this->two_factor_confirmed_at === null) {
            return false;
        }

        if ($this->two_factor_method === 'totp') {
            return is_string($this->two_factor_secret) && $this->two_factor_secret !== '';
        }

        return $this->two_factor_method === 'email';
    }

    public function hasPendingTwoFactorSetup(): bool
    {
        return in_array($this->two_factor_pending_method, ['totp', 'email'], true);
    }

    public function requiresTwoFactor(): bool
    {
        return $this->role->requiresTwoFactor();
    }

    public function requiresTwoFactorSetup(): bool
    {
        return $this->requiresTwoFactor() && ! $this->hasEnabledTwoFactor();
    }
}
