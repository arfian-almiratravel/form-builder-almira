<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Iso8601;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(): Response
    {
        Gate::authorize(PermissionCatalog::ROLES_MANAGE);

        $roles = Role::query()
            ->with('permissions')
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role): array => $this->rolePayload($role))
            ->all();

        return Inertia::render('admin/roles/index', [
            'roles' => $roles,
            'permissions' => PermissionCatalog::list(),
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();
        $name = trim((string) $validated['name']);
        $description = isset($validated['description']) && is_string($validated['description'])
            ? trim($validated['description'])
            : null;
        $permissionKeys = $this->permissionKeys($validated);

        $role = DB::transaction(function () use ($actor, $name, $description, $permissionKeys, $request): Role {
            $role = Role::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'description' => $description !== '' ? $description : null,
                'is_system' => false,
            ]);
            $this->syncPermissions($role, $permissionKeys);

            $this->activityLogger->log($actor, 'role_created', $role, [
                'role_id' => $role->id,
                'permission_keys' => $permissionKeys,
            ], $request->ip());

            return $role;
        });

        return redirect()->back()->with('success', 'Role berhasil dibuat.');
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $actor = $this->actor($request);

        if ($role->isSystemAdmin()) {
            throw ValidationException::withMessages([
                'name' => ['Role sistem tidak dapat diubah.'],
            ]);
        }

        $validated = $request->validated();
        $name = trim((string) $validated['name']);
        $description = isset($validated['description']) && is_string($validated['description'])
            ? trim($validated['description'])
            : null;
        $permissionKeys = $this->permissionKeys($validated);

        DB::transaction(function () use ($actor, $role, $name, $description, $permissionKeys, $request): void {
            $changed = [];

            if ($role->name !== $name) {
                $role->name = $name;
                $changed[] = 'name';
            }

            $newDescription = $description !== '' ? $description : null;

            if ($role->description !== $newDescription) {
                $role->description = $newDescription;
                $changed[] = 'description';
            }

            $before = $role->permissions()->pluck('key')->all();
            sort($before);
            $after = $permissionKeys;
            sort($after);
            $permissionsChanged = $before !== $after;

            if ($role->isDirty()) {
                $role->save();
            }

            if ($permissionsChanged) {
                $this->syncPermissions($role, $permissionKeys);
                $changed[] = 'permissions';
            }

            $this->activityLogger->log($actor, 'role_updated', $role, [
                'role_id' => $role->id,
                'changed_fields' => $changed,
                'permission_keys' => $permissionKeys,
            ], $request->ip());
        });

        return redirect()->back()->with('success', 'Role berhasil diperbarui.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        Gate::authorize(PermissionCatalog::ROLES_MANAGE);
        $actor = $this->actor($request);

        if ($role->isSystemAdmin()) {
            throw ValidationException::withMessages([
                'role' => ['Role sistem tidak dapat dihapus.'],
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => ['Role masih dipakai pengguna. Pindahkan pengguna ke role lain sebelum menghapus.'],
            ]);
        }

        $roleId = $role->id;
        $roleSlug = $role->slug;

        DB::transaction(function () use ($actor, $role, $roleId, $roleSlug, $request): void {
            $role->delete();

            $this->activityLogger->log($actor, 'role_deleted', $role, [
                'role_id' => $roleId,
                'role' => $roleSlug,
            ], $request->ip());
        });

        return redirect()->back()->with('success', 'Role berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rolePayload(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'slug' => $role->slug,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'users_count' => (int) $role->users_count,
            'permissions' => $role->isSystemAdmin()
                ? PermissionCatalog::keys()
                : $role->permissions
                    ->pluck('key')
                    ->map(static fn (mixed $key): string => (string) $key)
                    ->values()
                    ->all(),
            'updated_at' => $role->updated_at !== null
                ? Iso8601::utcRequired($role->updated_at)
                : Iso8601::utcRequired(Carbon::now('UTC')),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<string>
     */
    private function permissionKeys(array $validated): array
    {
        $raw = $validated['permissions'] ?? [];

        if (! is_array($raw)) {
            return [];
        }

        $keys = [];

        foreach ($raw as $key) {
            if (is_string($key) && PermissionCatalog::isValid($key) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @param  list<string>  $keys
     */
    private function syncPermissions(Role $role, array $keys): void
    {
        $ids = Permission::query()
            ->whereIn('key', $keys)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $role->permissions()->sync($ids);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'role';
        }

        $base = Str::limit($base, 90, '');
        $slug = $base;
        $counter = 2;

        while (Role::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
