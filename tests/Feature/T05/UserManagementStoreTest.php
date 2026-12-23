<?php

namespace Tests\Feature\T05;

use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class UserManagementStoreTest extends T05TestCase
{
    public function test_admin_can_create_active_user_and_invitation_email_is_queued(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-23 08:00:00', 'UTC'));

        try {
            $actor = $this->makeAdmin();

            $this->actingAs($actor)
                ->from(route('admin.users.index'))
                ->post(route('admin.users.store'), $this->storePayload([
                    'name' => '  Pengguna Baru  ',
                    'email' => '  Baru.Staf@Example.TEST  ',
                    'role_id' => $this->roleId(Role::SLUG_OPERASIONAL),
                    'is_active' => true,
                ]))
                ->assertRedirect(route('admin.users.index'))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success', 'Pengguna dibuat. Email undangan dikirim.');

            $created = User::query()->where('email', 'baru.staf@example.test')->firstOrFail();

            $this->assertSame('Pengguna Baru', $created->name);
            $this->assertSame('baru.staf@example.test', $created->email);
            $this->assertSame('operasional', $created->role->slug);
            $this->assertTrue($created->is_active);
            $this->assertNull($created->password_set_at);
            $this->assertNull($created->email_verified_at);
            $this->assertNotSame('', $created->password);

            $invitation = UserInvitation::query()->where('user_id', $created->id)->sole();
            $this->assertNull($invitation->accepted_at);
            $this->assertSame($actor->id, $invitation->created_by);
            $this->assertSame(64, strlen($invitation->token_hash));
            $this->assertTrue($invitation->expires_at->equalTo(Carbon::parse('2026-12-26 08:00:00', 'UTC')));

            $captured = null;
            Mail::assertQueued(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$captured, $created): bool {
                $captured = $mail;

                return $mail->hasTo($created->email);
            });
            $this->assertInstanceOf(UserInvitationMail::class, $captured);
            $this->assertSame('Pengguna Baru', $captured->userName);
            $this->assertSame('Operasional', $captured->roleName);
            $this->assertStringContainsString('/invitation/', $captured->invitationUrl);
            $this->assertStringContainsString('26-12-2026', $captured->expiresAt);

            $token = $this->extractTokenFromMail($captured);
            $this->assertSame(hash('sha256', $token), $invitation->token_hash);
            $this->assertDatabaseMissing('user_invitations', ['token_hash' => $token]);

            $createdLogs = $this->logsFor('user_created');
            $this->assertCount(1, $createdLogs);
            $log = $createdLogs[0];
            $this->assertSame($actor->id, $log->user_id);
            $this->assertSame($created->getMorphClass(), $log->subject_type);
            $this->assertSame($created->id, $log->subject_id);
            $this->assertMetadataSame([
                'user_id' => $created->id,
                'role_id' => $created->role_id,
                'role' => 'operasional',
                'is_active' => true,
                'invited' => true,
            ], $log->metadata);
            $this->assertMetadataHasNoPii($log->metadata, [
                'Pengguna Baru',
                'baru.staf@example.test',
                $token,
                (string) $created->password,
            ]);

            $sentLogs = $this->logsFor('user_invitation_sent');
            $this->assertCount(1, $sentLogs);
            $this->assertSame($actor->id, $sentLogs[0]->user_id);
            $this->assertSame($created->id, $sentLogs[0]->subject_id);
            $this->assertMetadataSame([
                'user_id' => $created->id,
                'invitation_expires_at' => '2026-12-26T08:00:00Z',
            ], $sentLogs[0]->metadata);
            $this->assertMetadataHasNoPii($sentLogs[0]->metadata, ['Pengguna Baru', 'baru.staf@example.test', $token]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_creating_inactive_user_does_not_send_invitation(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload([
                'name' => 'CS Nonaktif Baru',
                'email' => 'CS.Nonaktif@Example.Test',
                'is_active' => false,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna dibuat. Akun nonaktif; aktifkan untuk mengirim undangan.');

        $created = User::query()->where('email', 'cs.nonaktif@example.test')->firstOrFail();

        $this->assertSame('cs', $created->role->slug);
        $this->assertFalse($created->is_active);
        $this->assertNull($created->password_set_at);
        $this->assertDatabaseCount('user_invitations', 0);
        Mail::assertNotQueued(UserInvitationMail::class);

        $logs = $this->logsFor('user_created');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'user_id' => $created->id,
            'role_id' => $created->role_id,
            'role' => 'cs',
            'is_active' => false,
            'invited' => false,
        ], $logs[0]->metadata);
        $this->assertCount(0, $this->logsFor('user_invitation_sent'));
    }

    public function test_store_validation_rejects_invalid_fields_without_creating_user(): void
    {
        Mail::fake();
        $actor = $this->makeAdmin();
        $existing = $this->makeCs('Pengguna Lama', 'existing@example.test');

        $cases = [
            'missing name' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name'],
            'invalid email' => [['email' => 'bukan-email'], 'email'],
            'missing role' => [['role_id' => ''], 'role_id'],
            'invalid role' => [['role_id' => 'superadmin'], 'role_id'],
            'unknown role' => [['role_id' => 999999], 'role_id'],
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
        $this->assertSame(0, ActivityLog::query()->count());
        $this->assertDatabaseCount('user_invitations', 0);
        Mail::assertNotQueued(UserInvitationMail::class);
    }
}
