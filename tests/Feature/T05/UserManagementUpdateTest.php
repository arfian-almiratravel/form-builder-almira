<?php

namespace Tests\Feature\T05;

use App\Enums\Role;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\Hash;

class UserManagementUpdateTest extends T05TestCase
{
    public function test_admin_can_update_name_email_role_and_keep_status_active(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('Nama Lama', 'lama@example.test');
        $originalHash = $target->password;

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'name' => '  Nama Baru  ',
                'email' => '  NEW.Email@Example.TEST  ',
                'role' => 'admin',
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();

        $this->assertSame('Nama Baru', $target->name);
        $this->assertSame('new.email@example.test', $target->email);
        $this->assertSame(Role::Admin, $target->role);
        $this->assertTrue($target->is_active);
        $this->assertSame($originalHash, $target->password);

        $updatedLogs = $this->logsFor('user_updated');
        $this->assertCount(1, $updatedLogs);
        $log = $updatedLogs[0];
        $this->assertSame($actor->id, $log->user_id);
        $this->assertSame($target->getMorphClass(), $log->subject_type);
        $this->assertSame($target->id, $log->subject_id);
        $this->assertMetadataSame([
            'user_id' => $target->id,
            'changed_fields' => ['name', 'email', 'role'],
        ], $log->metadata);
        $this->assertMetadataHasNoPii($log->metadata, [
            'Nama Lama',
            'lama@example.test',
            'Nama Baru',
            'new.email@example.test',
            'PasswordCs123',
        ]);

        $this->assertSame(0, ActivityLog::query()->where('action', 'user_deactivated')->count());
    }

    public function test_deactivation_logs_user_deactivated_and_reactivation_does_not(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Status', 'cs.status@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();
        $this->assertFalse($target->is_active);

        $updatedLogs = $this->logsFor('user_updated');
        $this->assertCount(1, $updatedLogs);
        $this->assertMetadataSame(['user_id' => $target->id, 'changed_fields' => ['is_active']], $updatedLogs[0]->metadata);

        $deactivatedLogs = $this->logsFor('user_deactivated');
        $this->assertCount(1, $deactivatedLogs);
        $this->assertSame($actor->id, $deactivatedLogs[0]->user_id);
        $this->assertSame($target->id, $deactivatedLogs[0]->subject_id);
        $this->assertMetadataSame(['user_id' => $target->id], $deactivatedLogs[0]->metadata);
        $this->assertMetadataHasNoPii($deactivatedLogs[0]->metadata, [
            'CS Status',
            'cs.status@example.test',
            'PasswordCs123',
        ]);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target->refresh(), [
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();
        $this->assertTrue($target->is_active);
        $this->assertCount(2, $this->logsFor('user_updated'));
        $this->assertCount(1, $this->logsFor('user_deactivated'));
    }

    public function test_password_is_optional_and_unchanged_when_omitted_or_empty(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Password', 'cs.password@example.test');
        $originalHash = $target->password;

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'name' => 'CS Password Satu',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertSame($originalHash, $target->refresh()->password);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'password' => '',
                'password_confirmation' => '',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertSame($originalHash, $target->refresh()->password);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'password' => null,
                'password_confirmation' => null,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertSame($originalHash, $target->refresh()->password);

        foreach ($this->logsFor('user_updated') as $log) {
            $this->assertNotContains('password', $log->metadata['changed_fields'] ?? []);
            $this->assertMetadataHasNoPii($log->metadata, [
                'CS Password',
                'cs.password@example.test',
                'PasswordCs123',
            ]);
        }
    }

    public function test_password_update_rehashes_and_allows_login_with_new_password(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Login', 'cs.login@example.test');
        $oldHash = $target->password;

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'password' => 'PasswordBaru456',
                'password_confirmation' => 'PasswordBaru456',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();

        $this->assertNotSame($oldHash, $target->password);
        $this->assertTrue(Hash::check('PasswordBaru456', $target->password));
        $this->assertFalse(Hash::check('PasswordCs123', $target->password));

        $updatedLogs = $this->logsFor('user_updated');
        $this->assertCount(1, $updatedLogs);
        $this->assertMetadataSame(['user_id' => $target->id, 'changed_fields' => ['password']], $updatedLogs[0]->metadata);
        $this->assertMetadataHasNoPii($updatedLogs[0]->metadata, [
            'CS Login',
            'cs.login@example.test',
            'PasswordCs123',
            'PasswordBaru456',
        ]);

        $this->actingAs($actor)->post(route('logout'));
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'cs.login@example.test',
            'password' => 'PasswordBaru456',
        ])->assertRedirect(route('forms.index', absolute: false));

        $this->assertAuthenticatedAs($target->fresh());
    }

    public function test_password_validation_rejects_weak_or_unconfirmed_password_without_changing_hash(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Validasi', 'cs.validasi@example.test');
        $originalHash = $target->password;

        $cases = [
            'weak password' => [
                ['password' => 'pendek', 'password_confirmation' => 'pendek'],
                ['password'],
            ],
            'confirmation mismatch' => [
                ['password' => 'PasswordValid123', 'password_confirmation' => 'BerbedaValid123'],
                ['password'],
            ],
            'missing confirmation' => [
                ['password' => 'PasswordValid123'],
                ['password', 'password_confirmation'],
            ],
        ];

        foreach ($cases as $label => [$overrides, $expectedErrorKeys]) {
            $this->actingAs($actor)
                ->from(route('admin.users.index'))
                ->put(route('admin.users.update', $target), $this->updatePayload($target, $overrides))
                ->assertRedirect(route('admin.users.index'))
                ->assertSessionHasErrors($expectedErrorKeys);

            $this->assertSame($originalHash, $target->refresh()->password, "Password changed for: {$label}");
        }

        $this->assertSame(0, ActivityLog::query()->where('action', 'user_updated')->count());
    }

    public function test_update_email_unique_ignores_self_and_rejects_other_user_case_insensitive(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Email', 'target.email@example.test');
        $other = $this->makeCs('CS Lain', 'other.email@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'email' => 'TARGET.Email@Example.TEST',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertSame('target.email@example.test', $target->refresh()->email);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'email' => 'OTHER.Email@Example.TEST',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('email');

        $this->assertSame('target.email@example.test', $target->refresh()->email);
        $this->assertSame(1, ActivityLog::query()->where('action', 'user_updated')->count());
        $this->assertNotSame($other->email, $target->email);
    }

    public function test_update_validation_rejects_invalid_fields_without_changing_data(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Tetap', 'cs.tetap@example.test');
        $originalHash = $target->password;

        $base = $this->updatePayload($target);

        $cases = [
            'missing name' => [array_merge($base, ['name' => '']), 'name'],
            'name too long' => [array_merge($base, ['name' => str_repeat('a', 256)]), 'name'],
            'invalid email' => [array_merge($base, ['email' => 'bukan-email']), 'email'],
            'missing role' => [array_merge($base, ['role' => '']), 'role'],
            'invalid role' => [array_merge($base, ['role' => 'superadmin']), 'role'],
            'missing is_active' => [array_diff_key($base, ['is_active' => true]), 'is_active'],
            'invalid is_active' => [array_merge($base, ['is_active' => 'bukan-boolean']), 'is_active'],
        ];

        foreach ($cases as $label => [$payload, $expectedErrorKey]) {
            $this->actingAs($actor)
                ->from(route('admin.users.index'))
                ->put(route('admin.users.update', $target), $payload)
                ->assertRedirect(route('admin.users.index'))
                ->assertSessionHasErrors($expectedErrorKey);

            $target->refresh();
            $this->assertSame('CS Tetap', $target->name, "Data changed for: {$label}");
            $this->assertSame('cs.tetap@example.test', $target->email);
            $this->assertSame(Role::Cs, $target->role);
            $this->assertTrue($target->is_active);
            $this->assertSame($originalHash, $target->password);
        }

        $this->assertSame(0, ActivityLog::query()->where('action', 'user_updated')->count());
    }
}
