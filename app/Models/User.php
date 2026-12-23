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
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Role $role
 * @property-read Collection<int, UserInvitation> $invitations
 */
#[Fillable(['name', 'email', 'password', 'role_id', 'password_set_at', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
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
        ];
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
}
