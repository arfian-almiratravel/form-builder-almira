<?php

namespace App\Models;

use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_system
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Permission> $permissions
 * @property-read Collection<int, User> $users
 */
class Role extends Model
{
    public const SLUG_ADMIN = 'admin';

    public const SLUG_CS = 'cs';

    public const SLUG_OPERASIONAL = 'operasional';

    public const SLUG_MANAGER = 'manager';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_system',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role')
            ->orderBy('permissions.id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSystemAdmin(): bool
    {
        return $this->is_system && $this->slug === self::SLUG_ADMIN;
    }

    /**
     * Role yang wajib menggunakan autentikasi dua langkah.
     */
    public function requiresTwoFactor(): bool
    {
        return in_array($this->slug, [self::SLUG_ADMIN, self::SLUG_MANAGER], true);
    }

    /**
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        if ($this->isSystemAdmin()) {
            return PermissionCatalog::keys();
        }

        return array_values($this->permissions()
            ->pluck('key')
            ->map(static fn (mixed $key): string => (string) $key)
            ->all());
    }
}
