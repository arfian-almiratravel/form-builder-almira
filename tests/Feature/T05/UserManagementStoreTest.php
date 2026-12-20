<?php

namespace Tests\Feature\T05;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserManagementStoreTest extends T05TestCase
{
    public function test_admin_can_create_admin_user_with_default_active_and_safe_activity_log(): void
    {
        $actor = $this->makeAdmin();

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload([
                'name' => '  Pengguna Baru  ',
                'email' => '  Baru.Admin@Example.TEST  ',
                'password' => 'RahasiaUji123',
                'password_confirmation' => 'RahasiaUji123',
                'role' => 'admin',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna dibuat.');

        $created = User::query()->where('email', 'baru.admin@example.test')->firstOrFail();

        $this->assertSame('Pengguna Baru', $created->name);
        $this->assertSame('baru.admin@example.test', $created->email);
        $this->assertSame(Role::Admin, $created->role);
        $this->assertTrue($created->is_active);
        $this->assertNotSame('RahasiaUji123', $created->password);
        $this->assertTrue(Hash::check('RahasiaUji123', $created->password));

        $logs = $this->logsFor('user_created');
        $this->assertCount(1, $logs);
        $log = $logs[0];
        $this->assertSame($actor->id, $log->user_id);
        $this->assertSame($created->getMorphClass(), $log->subject_type);
        $this->assertSame($created->id, $log->subject_id);
        $this->assertMetadataSame([
            'user_id' => $created->id,
            'role' => 'admin',
            'is_active' => true,
        ], $log->metadata);
        $this->assertMetadataHasNoPii($log->metadata, [
            'Pengguna Baru',
            'baru.admin@example.test',
            'RahasiaUji123',
        ]);
    }

    public function test_admin_can_create_inactive_cs_user(): void
    {
        $actor = $this->makeAdmin();

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload([
                'name' => 'CS Nonaktif Baru',
                'email' => 'CS.Nonaktif@Example.Test',
                'role' => 'cs',
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Pengguna dibuat.');

        $created = User::query()->where('email', 'cs.nonaktif@example.test')->firstOrFail();

        $this->assertSame(Role::Cs, $created->role);
        $this->assertFalse($created->is_active);

        $logs = $this->logsFor('user_created');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'user_id' => $created->id,
            'role' => 'cs',
            'is_active' => false,
        ], $logs[0]->metadata);
    }

    public function test_store_validation_rejects_invalid_fields_without_creating_user(): void
    {
        $actor = $this->makeAdmin();
        $existing = $this->makeCs('Pengguna Lama', 'existing@example.test');

        $cases = [
            'missing name' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name'],
            'invalid email' => [['email' => 'bukan-email'], 'email'],
            'missing password' => [['password' => '', 'password_confirmation' => ''], 'password'],
            'weak password' => [['password' => 'pendek', 'password_confirmation' => 'pendek'], 'password'],
            'password mismatch' => [['password' => 'RahasiaUji123', 'password_confirmation' => 'BerbedaUji123'], 'password'],
            'missing confirmation' => [['password' => 'RahasiaUji123', 'password_confirmation' => ''], 'password'],
            'invalid role' => [['role' => 'superadmin'], 'role'],
            'missing role' => [['role' => ''], 'role'],
            'invalid is_active' => [['is_active' => 'bukan-boolean'], 'is_active'],
            'duplicate email case-insensitive' => [['email' => 'EXISTING@Example.TEST'], 'email'],
        ];

        foreach ($cases as $label => [$overrides, $expectedErrorKey]) {
            $attemptEmail = $overrides['email'] ?? 'pengguna.baru@example.test';

            $this->actingAs($actor)
                ->from(route('admin.users.index'))
                ->post(route('admin.users.store'), $this->storePayload($overrides))
                ->assertRedirect(route('admin.users.index'))
                ->assertSessionHasErrors($expectedErrorKey);

            $this->assertNull(
                User::query()->where('email', strtolower($attemptEmail))->where('id', '!=', $existing->id)->first(),
                "User must not be created for case: {$label}",
            );
        }

        $this->assertSame(2, User::query()->count());
        $this->assertSame(0, ActivityLog::query()->where('action', 'user_created')->count());
    }
}
