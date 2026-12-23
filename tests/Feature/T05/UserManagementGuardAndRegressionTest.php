<?php

namespace Tests\Feature\T05;

use App\Http\Middleware\EnsureUserIsActive;
use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class UserManagementGuardAndRegressionTest extends T05TestCase
{
    public function test_admin_cannot_deactivate_self(): void
    {
        $actor = $this->makeAdmin('Admin Mandiri', 'admin.mandiri@example.test');
        $this->makeAdmin('Admin Lain', 'admin.lain@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('is_active');

        $this->assertSame(
            UserManagementService::SELF_DEACTIVATE_MESSAGE,
            (string) session('errors')->first('is_active'),
        );

        $actor->refresh();
        $this->assertTrue($actor->is_active);
        $this->assertSame('admin', $actor->role->slug);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $actor = $this->makeAdmin('Admin Mandiri', 'admin.mandiri@example.test');
        $this->makeAdmin('Admin Lain', 'admin.lain@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'role_id' => $this->csRoleId(),
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('role_id');

        $this->assertSame(
            UserManagementService::SELF_DEMOTE_MESSAGE,
            (string) session('errors')->first('role_id'),
        );

        $actor->refresh();
        $this->assertSame('admin', $actor->role->slug);
        $this->assertTrue($actor->is_active);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_admin_can_update_own_name_without_changing_role(): void
    {
        $actor = $this->makeAdmin('Admin Mandiri', 'admin.mandiri@example.test');
        $this->makeAdmin('Admin Lain', 'admin.lain@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'name' => 'Admin Mandiri Baru',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $actor->refresh();
        $this->assertSame('Admin Mandiri Baru', $actor->name);
        $this->assertSame('admin', $actor->role->slug);
        $this->assertTrue($actor->is_active);
        $this->assertCount(1, $this->logsFor('user_updated'));
    }

    public function test_admin_cannot_deactivate_and_change_role_self_at_once(): void
    {
        $actor = $this->makeAdmin('Admin Mandiri', 'admin.mandiri@example.test');
        $this->makeAdmin('Admin Lain', 'admin.lain@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'role_id' => $this->csRoleId(),
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors(['is_active', 'role_id']);

        $actor->refresh();
        $this->assertSame('admin', $actor->role->slug);
        $this->assertTrue($actor->is_active);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_sole_active_admin_cannot_deactivate_self(): void
    {
        $actor = $this->makeAdmin('Admin Tunggal', 'admin.tunggal@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('is_active');

        $this->assertSame(
            UserManagementService::SELF_DEACTIVATE_MESSAGE,
            (string) session('errors')->first('is_active'),
        );

        $this->assertTrue($actor->refresh()->is_active);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_admin_can_deactivate_another_admin_when_another_active_admin_remains(): void
    {
        $actor = $this->makeAdmin('Admin Satu', 'admin.satu@example.test');
        $target = $this->makeAdmin('Admin Dua', 'admin.dua@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertFalse($target->refresh()->is_active);
        $this->assertSame('admin', $target->role->slug);
        $this->assertTrue($actor->refresh()->is_active);

        $this->assertCount(1, $this->logsFor('user_updated'));
        $this->assertCount(1, $this->logsFor('user_deactivated'));
    }

    public function test_last_active_admin_guard_blocks_non_self_deactivation_and_demotion(): void
    {
        $target = $this->makeAdmin('Admin Terakhir', 'admin.terakhir@example.test');
        $otherAdmin = $this->makeAdmin('Admin Nonaktif Lain', 'admin.lain@example.test');
        $otherAdmin->forceFill(['is_active' => false])->save();

        $service = app(UserManagementService::class);

        try {
            $service->update(
                $target,
                $otherAdmin,
                $target->name,
                $target->email,
                $this->adminRoleId(),
                false,
            );
            $this->fail('Deactivating the last active admin must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_active', $exception->errors());
            $this->assertSame(
                [UserManagementService::LAST_ADMIN_DEACTIVATE_MESSAGE],
                $exception->errors()['is_active'],
            );
        }

        try {
            $service->update(
                $target,
                $otherAdmin,
                $target->name,
                $target->email,
                $this->csRoleId(),
                true,
            );
            $this->fail('Demoting the last active admin must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role_id', $exception->errors());
            $this->assertSame(
                [UserManagementService::LAST_ADMIN_DEMOTE_MESSAGE],
                $exception->errors()['role_id'],
            );
        }

        $target->refresh();
        $this->assertSame('admin', $target->role->slug);
        $this->assertTrue($target->is_active);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_deactivating_cs_is_allowed_and_only_logs_deactivated_on_transition(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $cs = $this->makeCs('CS Nonaktif', 'cs.nonaktif@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $cs), $this->updatePayload($cs, [
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertFalse($cs->refresh()->is_active);
        $this->assertCount(1, $this->logsFor('user_updated'));
        $this->assertCount(1, $this->logsFor('user_deactivated'));
        Mail::assertNotQueued(UserInvitationMail::class);

        // Updating an already inactive user keeps the deactivated log count at 1.
        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $cs), $this->updatePayload($cs, [
                'name' => 'CS Nonaktif Diubah',
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('CS Nonaktif Diubah', $cs->refresh()->name);
        $this->assertFalse($cs->is_active);
        $this->assertCount(2, $this->logsFor('user_updated'));
        $this->assertCount(1, $this->logsFor('user_deactivated'));
    }

    public function test_deactivated_user_cannot_login_and_reactivation_allows_login(): void
    {
        $actor = $this->makeAdmin();
        $cs = $this->makeCs('CS Regresi', 'cs.regresi@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $cs), $this->updatePayload($cs, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertFalse($cs->refresh()->is_active);

        $this->actingAs($actor)->post(route('logout'));
        $this->assertGuest();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'cs.regresi@example.test',
                'password' => 'PasswordCs123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => EnsureUserIsActive::INACTIVE_MESSAGE,
            ]);

        $this->assertGuest();

        $this->actingAs($cs->fresh())
            ->get(route('forms.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->assertGuest();

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $cs->refresh()), $this->updatePayload($cs, [
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertTrue($cs->refresh()->is_active);

        $this->actingAs($actor)->post(route('logout'));
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'cs.regresi@example.test',
            'password' => 'PasswordCs123',
        ])->assertRedirect(route('forms.index', absolute: false));

        $this->assertAuthenticatedAs($cs->fresh());
    }

    public function test_activity_metadata_never_contains_pii_across_user_management_actions(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin('Admin Metadata', 'admin.metadata@example.test');
        $createdEmail = 'metadata.baru@example.test';
        $createdName = 'Nama Metadata Baru';

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload([
                'name' => $createdName,
                'email' => $createdEmail,
                'role_id' => $this->csRoleId(),
                'is_active' => true,
            ]))
            ->assertSessionHasNoErrors();

        $created = User::query()->where('email', $createdEmail)->firstOrFail();

        $captured = null;
        Mail::assertQueued(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$captured): bool {
            $captured = $mail;

            return true;
        });
        $this->assertInstanceOf(UserInvitationMail::class, $captured);
        $token = $this->extractTokenFromMail($captured);

        $updatedName = 'Nama Metadata Diubah';

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $created), $this->updatePayload($created, [
                'name' => $updatedName,
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors();

        $logs = ActivityLog::query()->orderBy('id')->get();

        $this->assertSame([
            'user_created',
            'user_invitation_sent',
            'user_updated',
            'user_deactivated',
            'user_invitation_cancelled',
        ], $logs->pluck('action')->all());

        foreach ($logs as $log) {
            $this->assertMetadataHasNoPii($log->metadata, [
                $createdName,
                $createdEmail,
                $updatedName,
                'admin.metadata@example.test',
                $token,
            ]);
        }
    }
}
