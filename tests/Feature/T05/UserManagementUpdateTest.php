<?php

namespace Tests\Feature\T05;

use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\Mail;

class UserManagementUpdateTest extends T05TestCase
{
    public function test_admin_can_update_active_user_name_email_and_role_without_reinvitation(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makeCs('Nama Lama', 'lama@example.test');
        $originalHash = $target->password;
        $originalPasswordSetAt = $target->password_set_at;

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'name' => '  Nama Baru  ',
                'email' => '  NEW.Email@Example.TEST  ',
                'role_id' => $this->roleId(Role::SLUG_OPERASIONAL),
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();

        $this->assertSame('Nama Baru', $target->name);
        $this->assertSame('new.email@example.test', $target->email);
        $this->assertSame('operasional', $target->role->slug);
        $this->assertTrue($target->is_active);
        $this->assertSame($originalHash, $target->password);
        $this->assertTrue($target->password_set_at->equalTo($originalPasswordSetAt));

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
        $this->assertSame(0, ActivityLog::query()->whereIn('action', [
            'user_invitation_sent',
            'user_invitation_resent',
        ])->count());
        $this->assertDatabaseCount('user_invitations', 0);
        Mail::assertNotQueued(UserInvitationMail::class);
    }

    public function test_deactivation_logs_user_deactivated_and_reactivation_does_not_reinvite_active_password_user(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Status', 'cs.status@example.test');

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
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

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target->refresh(), [
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();
        $this->assertTrue($target->is_active);
        $this->assertCount(2, $this->logsFor('user_updated'));
        $this->assertCount(1, $this->logsFor('user_deactivated'));
        $this->assertDatabaseCount('user_invitations', 0);
        $this->assertCount(0, $this->logsFor('user_invitation_sent'));
        Mail::assertNotQueued(UserInvitationMail::class);
    }

    public function test_pending_user_name_only_change_does_not_resend_invitation(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makePendingUser('Nama Awal', 'pending.nama@example.test');
        $invitation = $target->invitations()->create([
            'token_hash' => hash('sha256', 'old-token-pending-nama'),
            'expires_at' => now()->addDay(),
            'accepted_at' => null,
            'created_by' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'name' => 'Nama Diperbarui',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $this->assertSame('Nama Diperbarui', $target->refresh()->name);
        $this->assertDatabaseHas('user_invitations', [
            'id' => $invitation->id,
            'token_hash' => $invitation->token_hash,
        ]);
        Mail::assertNotQueued(UserInvitationMail::class);
        $this->assertCount(0, $this->logsFor('user_invitation_resent'));
        $this->assertCount(1, $this->logsFor('user_updated'));
    }

    public function test_changing_email_of_pending_user_resends_invitation_to_new_address(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makePendingUser('Pending Email', 'pending.email.lama@example.test');
        $oldInvitation = $target->invitations()->create([
            'token_hash' => hash('sha256', 'old-token-pending-email'),
            'expires_at' => now()->addDay(),
            'accepted_at' => null,
            'created_by' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'email' => '  Pending.Email.Baru@Example.TEST  ',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();
        $this->assertSame('pending.email.baru@example.test', $target->email);
        $this->assertDatabaseMissing('user_invitations', ['id' => $oldInvitation->id]);

        $newInvitation = UserInvitation::query()->where('user_id', $target->id)->sole();
        $this->assertNotSame($oldInvitation->token_hash, $newInvitation->token_hash);
        $this->assertNull($newInvitation->accepted_at);

        $captured = null;
        Mail::assertQueued(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$captured, $target): bool {
            $captured = $mail;

            return $mail->hasTo($target->email);
        });
        $this->assertInstanceOf(UserInvitationMail::class, $captured);
        $token = $this->extractTokenFromMail($captured);
        $this->assertSame(hash('sha256', $token), $newInvitation->token_hash);
        $this->assertSame('CS', $captured->roleName);

        $logs = $this->logsFor('user_invitation_resent');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'user_id' => $target->id,
            'invitation_expires_at' => $newInvitation->expires_at->copy()->timezone('UTC')->format('Y-m-d\TH:i:s\Z'),
        ], $logs[0]->metadata);
        $this->assertMetadataHasNoPii($logs[0]->metadata, [
            'pending.email.lama@example.test',
            'pending.email.baru@example.test',
            $token,
        ]);
    }

    public function test_changing_role_of_pending_user_resends_invitation_with_new_role(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makePendingUser('Pending Role', 'pending.role@example.test');
        $target->invitations()->create([
            'token_hash' => hash('sha256', 'old-token-pending-role'),
            'expires_at' => now()->addDay(),
            'accepted_at' => null,
            'created_by' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'role_id' => $this->roleId(Role::SLUG_MANAGER),
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $target->refresh();
        $this->assertSame('manager', $target->role->slug);
        $this->assertSame(1, UserInvitation::query()->where('user_id', $target->id)->count());

        $captured = null;
        Mail::assertQueued(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$captured): bool {
            $captured = $mail;

            return true;
        });
        $this->assertInstanceOf(UserInvitationMail::class, $captured);
        $this->assertSame('Manager', $captured->roleName);
        $this->assertCount(1, $this->logsFor('user_invitation_resent'));
    }

    public function test_deactivating_pending_user_cancels_invitation_and_reactivation_sends_new_one(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makePendingUser('Pending Toggle', 'pending.toggle@example.test');
        $oldInvitation = $target->invitations()->create([
            'token_hash' => hash('sha256', 'old-token-pending-toggle'),
            'expires_at' => now()->addDay(),
            'accepted_at' => null,
            'created_by' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $target->refresh();
        $this->assertFalse($target->is_active);
        $this->assertDatabaseMissing('user_invitations', ['id' => $oldInvitation->id]);
        Mail::assertNotQueued(UserInvitationMail::class);
        $this->assertCount(1, $this->logsFor('user_invitation_cancelled'));
        $this->assertCount(1, $this->logsFor('user_deactivated'));

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target->refresh(), [
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $target->refresh();
        $this->assertTrue($target->is_active);
        $newInvitation = UserInvitation::query()->where('user_id', $target->id)->sole();
        $this->assertNotSame($oldInvitation->token_hash, $newInvitation->token_hash);

        $captured = null;
        Mail::assertQueued(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$captured): bool {
            $captured = $mail;

            return true;
        });
        $this->assertInstanceOf(UserInvitationMail::class, $captured);
        $this->assertSame(hash('sha256', $this->extractTokenFromMail($captured)), $newInvitation->token_hash);
        $this->assertCount(1, $this->logsFor('user_invitation_sent'));
        $this->assertCount(0, $this->logsFor('user_invitation_resent'));
    }

    public function test_update_email_unique_ignores_self_and_rejects_other_user_case_insensitive(): void
    {
        Mail::fake();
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
        Mail::assertNotQueued(UserInvitationMail::class);
    }

    public function test_update_validation_rejects_invalid_fields_without_changing_data(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Tetap', 'cs.tetap@example.test');
        $originalHash = $target->password;

        $base = $this->updatePayload($target);

        $cases = [
            'missing name' => [array_merge($base, ['name' => '']), 'name'],
            'name too long' => [array_merge($base, ['name' => str_repeat('a', 256)]), 'name'],
            'invalid email' => [array_merge($base, ['email' => 'bukan-email']), 'email'],
            'missing role' => [array_diff_key($base, ['role_id' => true]), 'role_id'],
            'invalid role' => [array_merge($base, ['role_id' => 'superadmin']), 'role_id'],
            'unknown role' => [array_merge($base, ['role_id' => 999999]), 'role_id'],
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
            $this->assertSame('cs', $target->role->slug);
            $this->assertTrue($target->is_active);
            $this->assertSame($originalHash, $target->password);
        }

        $this->assertSame(0, ActivityLog::query()->where('action', 'user_updated')->count());
        $this->assertDatabaseCount('user_invitations', 0);
        Mail::assertNotQueued(UserInvitationMail::class);
    }

    public function test_update_ignores_legacy_password_fields_and_keeps_existing_hash(): void
    {
        $actor = $this->makeAdmin();
        $target = $this->makeCs('CS Password', 'cs.password@example.test');
        $originalHash = $target->password;

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'name' => 'CS Password Baru',
                'password' => 'PasswordBaru456',
                'password_confirmation' => 'PasswordBaru456',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna diperbarui.');

        $target->refresh();
        $this->assertSame('CS Password Baru', $target->name);
        $this->assertSame($originalHash, $target->password);

        $logs = $this->logsFor('user_updated');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'user_id' => $target->id,
            'changed_fields' => ['name'],
        ], $logs[0]->metadata);
    }
}
