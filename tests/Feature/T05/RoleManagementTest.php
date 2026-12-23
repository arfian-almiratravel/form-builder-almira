<?php

namespace Tests\Feature\T05;

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

class RoleManagementTest extends T05TestCase
{
    public function test_admin_can_view_roles_index_with_seeded_roles_and_permissions(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/roles/index')
                ->has('roles', 4)
                ->has('permissions', count(PermissionCatalog::keys()))
                ->where('roles.0.slug', 'admin')
                ->where('roles.0.name', 'Admin')
                ->where('roles.0.is_system', true)
                ->where('roles.0.users_count', 1)
                ->where('roles.0.permissions', fn ($permissions): bool => collect($permissions)->sort()->values()->all() === collect(PermissionCatalog::keys())->sort()->values()->all())
                ->where('roles.1.slug', 'cs')
                ->where('roles.1.name', 'CS')
                ->where('roles.1.is_system', false)
                ->where('roles.1.permissions', [
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                ])
                ->where('roles.2.slug', 'operasional')
                ->where('roles.2.permissions', [
                    PermissionCatalog::FORMS_MANAGE,
                    PermissionCatalog::FORMS_PUBLISH,
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                    PermissionCatalog::SUBMISSIONS_DELETE,
                ])
                ->where('roles.3.slug', 'manager')
                ->where('roles.3.permissions', [
                    PermissionCatalog::FORMS_MANAGE,
                    PermissionCatalog::FORMS_PUBLISH,
                    PermissionCatalog::FORMS_CATEGORIES_MANAGE,
                    PermissionCatalog::FORMS_TEMPLATES_MANAGE,
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                    PermissionCatalog::SUBMISSIONS_DELETE,
                    PermissionCatalog::HISTORY_VIEW,
                ])
                ->where('permissions.0.key', PermissionCatalog::FORMS_MANAGE)
                ->where('permissions.0.group', 'Form')
                ->where('permissions.0.label', 'Kelola form')
                ->has('permissions.0.description')
            );
    }

    public function test_admin_can_create_custom_role_with_permissions(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->post(route('admin.roles.store'), [
                'name' => '  Supervisor  ',
                'description' => '  Mengawasi tim operasional  ',
                'permissions' => [
                    PermissionCatalog::FORMS_MANAGE,
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_VIEW,
                ],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Role berhasil dibuat.');

        $role = Role::query()->where('name', 'Supervisor')->firstOrFail();

        $this->assertSame('supervisor', $role->slug);
        $this->assertSame('Mengawasi tim operasional', $role->description);
        $this->assertFalse($role->is_system);
        $this->assertSame([
            PermissionCatalog::FORMS_MANAGE,
            PermissionCatalog::SUBMISSIONS_VIEW,
        ], $role->permissions()->pluck('key')->all());

        $logs = $this->logsFor('role_created');
        $this->assertCount(1, $logs);
        $this->assertSame($admin->id, $logs[0]->user_id);
        $this->assertSame($role->getMorphClass(), $logs[0]->subject_type);
        $this->assertSame($role->id, $logs[0]->subject_id);
        $this->assertMetadataSame([
            'role_id' => $role->id,
            'permission_keys' => [
                PermissionCatalog::FORMS_MANAGE,
                PermissionCatalog::SUBMISSIONS_VIEW,
            ],
        ], $logs[0]->metadata);

        $user = User::factory()->create([
            'role_id' => $role->id,
            'password_set_at' => now(),
        ]);

        $this->assertTrue($user->hasPermission(PermissionCatalog::FORMS_MANAGE));
        $this->assertTrue($user->hasPermission(PermissionCatalog::SUBMISSIONS_VIEW));
        $this->assertFalse($user->hasPermission(PermissionCatalog::SUBMISSIONS_EXPORT));
        $this->assertFalse($user->hasPermission(PermissionCatalog::USERS_MANAGE));
        $this->assertTrue(Gate::forUser($user)->allows(PermissionCatalog::FORMS_MANAGE));
        $this->assertTrue(Gate::forUser($user)->denies(PermissionCatalog::USERS_MANAGE));
    }

    public function test_role_validation_rejects_invalid_input(): void
    {
        $admin = $this->makeAdmin();
        $roleCount = Role::query()->count();

        $cases = [
            'missing name' => [['name' => '', 'permissions' => []], 'name'],
            'name too long' => [['name' => str_repeat('a', 101), 'permissions' => []], 'name'],
            'duplicate name' => [['name' => 'Admin', 'permissions' => []], 'name'],
            'description too long' => [['name' => 'Role Baru', 'description' => str_repeat('a', 256), 'permissions' => []], 'description'],
            'permissions not array' => [['name' => 'Role Baru', 'permissions' => PermissionCatalog::FORMS_MANAGE], 'permissions'],
            'invalid permission key' => [['name' => 'Role Baru', 'permissions' => ['forms.unknown']], 'permissions.0'],
        ];

        foreach ($cases as $label => [$payload, $expectedErrorKey]) {
            $this->actingAs($admin)
                ->from(route('admin.roles.index'))
                ->post(route('admin.roles.store'), $payload)
                ->assertRedirect(route('admin.roles.index'))
                ->assertSessionHasErrors($expectedErrorKey);

            $this->assertSame($roleCount, Role::query()->count(), "Role must not be created for case: {$label}");
        }

        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_admin_can_update_role_and_permission_changes_apply_to_assigned_users(): void
    {
        $admin = $this->makeAdmin();
        $role = Role::query()->create([
            'name' => 'Supervisor',
            'slug' => 'supervisor',
            'description' => 'Lama',
            'is_system' => false,
        ]);
        $role->permissions()->sync([
            Permission::query()->where('key', PermissionCatalog::FORMS_MANAGE)->value('id'),
        ]);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'password_set_at' => now(),
        ]);

        $this->assertTrue($user->hasPermission(PermissionCatalog::FORMS_MANAGE));
        $this->assertFalse($user->hasPermission(PermissionCatalog::SUBMISSIONS_VIEW));

        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->put(route('admin.roles.update', $role), [
                'name' => '  Koordinator  ',
                'description' => '  Baru  ',
                'permissions' => [
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                ],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Role berhasil diperbarui.');

        $role->refresh();
        $this->assertSame('Koordinator', $role->name);
        $this->assertSame('supervisor', $role->slug);
        $this->assertSame('Baru', $role->description);
        $this->assertFalse($role->is_system);
        $this->assertSame([
            PermissionCatalog::SUBMISSIONS_VIEW,
            PermissionCatalog::SUBMISSIONS_EXPORT,
        ], $role->permissions()->pluck('key')->all());

        $freshUser = $user->fresh();
        $this->assertTrue($freshUser->hasPermission(PermissionCatalog::SUBMISSIONS_VIEW));
        $this->assertTrue($freshUser->hasPermission(PermissionCatalog::SUBMISSIONS_EXPORT));
        $this->assertFalse($freshUser->hasPermission(PermissionCatalog::FORMS_MANAGE));
        $this->assertTrue(Gate::forUser($freshUser)->allows(PermissionCatalog::SUBMISSIONS_VIEW));
        $this->assertTrue(Gate::forUser($freshUser)->denies(PermissionCatalog::FORMS_MANAGE));
        $this->assertSame('Koordinator', $freshUser->role->name);

        $logs = $this->logsFor('role_updated');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'role_id' => $role->id,
            'changed_fields' => ['name', 'description', 'permissions'],
            'permission_keys' => [
                PermissionCatalog::SUBMISSIONS_VIEW,
                PermissionCatalog::SUBMISSIONS_EXPORT,
            ],
        ], $logs[0]->metadata);

        // Saving without changing anything still responds cleanly.
        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->put(route('admin.roles.update', $role), [
                'name' => 'Koordinator',
                'description' => 'Baru',
                'permissions' => [
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                ],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasNoErrors();

        $this->assertCount(2, $this->logsFor('role_updated'));
        $this->assertMetadataSame([
            'role_id' => $role->id,
            'changed_fields' => [],
            'permission_keys' => [
                PermissionCatalog::SUBMISSIONS_VIEW,
                PermissionCatalog::SUBMISSIONS_EXPORT,
            ],
        ], $this->logsFor('role_updated')[1]->metadata);
    }

    public function test_system_admin_role_cannot_be_updated_or_deleted(): void
    {
        $admin = $this->makeAdmin();
        $adminRole = Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->put(route('admin.roles.update', $adminRole), [
                'name' => 'Admin',
                'description' => 'Diubah',
                'permissions' => [],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasErrors([
                'name' => 'Role sistem tidak dapat diubah.',
            ]);

        $adminRole->refresh();
        $this->assertSame('Admin', $adminRole->name);
        $this->assertSame(PermissionCatalog::keys(), $adminRole->permissions()->pluck('key')->all());

        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->delete(route('admin.roles.destroy', $adminRole))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasErrors([
                'role' => 'Role sistem tidak dapat dihapus.',
            ]);

        $this->assertDatabaseHas('roles', ['id' => $adminRole->id]);
        $this->assertSame(0, ActivityLog::query()->whereIn('action', ['role_updated', 'role_deleted'])->count());
    }

    public function test_role_in_use_cannot_be_deleted_and_unused_role_can_be_deleted(): void
    {
        $admin = $this->makeAdmin();
        $this->makeCs('CS Pemakai', 'cs.pemakai@example.test');
        $csRole = Role::query()->where('slug', Role::SLUG_CS)->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->delete(route('admin.roles.destroy', $csRole))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasErrors([
                'role' => 'Role masih dipakai pengguna. Pindahkan pengguna ke role lain sebelum menghapus.',
            ]);

        $this->assertDatabaseHas('roles', ['id' => $csRole->id]);

        $tempRole = Role::query()->create([
            'name' => 'Sementara',
            'slug' => 'sementara',
            'description' => null,
            'is_system' => false,
        ]);
        $tempRole->permissions()->sync([
            Permission::query()->where('key', PermissionCatalog::SUBMISSIONS_VIEW)->value('id'),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.roles.index'))
            ->delete(route('admin.roles.destroy', $tempRole))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Role berhasil dihapus.');

        $this->assertDatabaseMissing('roles', ['id' => $tempRole->id]);
        $this->assertDatabaseMissing('permission_role', ['role_id' => $tempRole->id]);

        $logs = $this->logsFor('role_deleted');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'role_id' => $tempRole->id,
            'role' => 'sementara',
        ], $logs[0]->metadata);
    }

    public function test_role_routes_require_roles_manage_permission(): void
    {
        $cs = $this->makeCs();
        $tempRole = Role::query()->create([
            'name' => 'Target',
            'slug' => 'target',
            'description' => null,
            'is_system' => false,
        ]);

        $this->actingAs($cs)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($cs)
            ->from(route('admin.roles.index'))
            ->post(route('admin.roles.store'), ['name' => 'Dibuat CS', 'permissions' => []])
            ->assertForbidden();
        $this->actingAs($cs)
            ->from(route('admin.roles.index'))
            ->put(route('admin.roles.update', $tempRole), ['name' => 'Diubah CS', 'permissions' => []])
            ->assertForbidden();
        $this->actingAs($cs)
            ->from(route('admin.roles.index'))
            ->delete(route('admin.roles.destroy', $tempRole))
            ->assertForbidden();

        $this->assertDatabaseHas('roles', ['id' => $tempRole->id, 'name' => 'Target']);
        $this->assertDatabaseMissing('roles', ['name' => 'Dibuat CS']);
        $this->assertSame(0, ActivityLog::query()->count());

        $roleManagerRole = Role::query()->create([
            'name' => 'Pengelola Role',
            'slug' => 'pengelola-role',
            'description' => null,
            'is_system' => false,
        ]);
        $roleManagerRole->permissions()->sync([
            Permission::query()->where('key', PermissionCatalog::ROLES_MANAGE)->value('id'),
        ]);
        $roleManager = User::factory()->create([
            'role_id' => $roleManagerRole->id,
            'password_set_at' => now(),
        ]);

        $this->actingAs($roleManager)->get(route('admin.roles.index'))->assertOk();
        $this->actingAs($roleManager)
            ->from(route('admin.roles.index'))
            ->post(route('admin.roles.store'), [
                'name' => 'Auditor',
                'permissions' => [PermissionCatalog::SUBMISSIONS_VIEW],
            ])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Role berhasil dibuat.');

        $this->assertDatabaseHas('roles', ['name' => 'Auditor']);
    }
}
