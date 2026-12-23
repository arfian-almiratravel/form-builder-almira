<?php

namespace Tests\Feature\T00;

use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_seeder_is_idempotent_and_normalizes_email()
    {
        config()->set('admin.seed', [
            'name' => 'Admin Uji',
            'email' => 'Admin.Uji@Example.test',
            'password' => 'uji-rahasia-lokal-123',
        ]);

        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])->assertSuccessful();

        $this->assertDatabaseCount('users', 1);

        $user = User::query()->firstOrFail();

        $this->assertSame('Admin Uji', $user->name);
        $this->assertSame('admin.uji@example.test', $user->email);
        $this->assertSame('admin', $user->role->slug);
        $this->assertTrue($user->role->is_system);
        $this->assertSame(PermissionCatalog::keys(), $user->permissionKeys());
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->password_set_at);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('uji-rahasia-lokal-123', $user->password));
    }

    public function test_admin_seeder_skips_cleanly_when_config_is_empty()
    {
        config()->set('admin.seed', [
            'name' => '',
            'email' => '',
            'password' => '',
        ]);

        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsOutputToContain('AdminUserSeeder dilewati')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_rbac_migration_seeds_default_roles_and_permissions(): void
    {
        $this->assertDatabaseCount('permissions', count(PermissionCatalog::keys()));
        $this->assertDatabaseCount('roles', 4);

        $admin = Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail();
        $this->assertTrue($admin->is_system);
        $this->assertSame(PermissionCatalog::keys(), $admin->permissionKeys());
    }
}
