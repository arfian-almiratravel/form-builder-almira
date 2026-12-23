<?php

namespace Tests\Feature\T05;

use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\UserInvitationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class InvitationLifecycleTest extends T05TestCase
{
    /**
     * @return array{invitation: UserInvitation, token: string}
     */
    private function issueInvitation(User $user, ?User $actor = null, ?Carbon $expiresAt = null): array
    {
        $result = app(UserInvitationService::class)->createInvitation($user, $actor);

        if ($expiresAt !== null) {
            $result['invitation']->forceFill(['expires_at' => $expiresAt])->save();
        }

        return $result;
    }

    public function test_invitation_page_shows_user_details_for_valid_token_and_safe_invalid_state(): void
    {
        $admin = $this->makeAdmin();
        $pending = $this->makePendingUser('Undangan Valid', 'undangan.valid@example.test', 'operasional');
        $issued = $this->issueInvitation($pending, $admin);

        $this->get(route('invitation.accept', ['token' => $issued['token']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/accept-invitation')
                ->where('valid', true)
                ->where('token', $issued['token'])
                ->where('name', 'Undangan Valid')
                ->where('email', 'undangan.valid@example.test')
                ->where('role_name', 'Operasional')
                ->where('message', null)
            );

        $this->get(route('invitation.accept', ['token' => 'invalid-token']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/accept-invitation')
                ->where('valid', false)
                ->where('token', '')
                ->where('name', null)
                ->where('email', null)
                ->where('role_name', null)
                ->where('message', UserInvitationService::INVALID_MESSAGE)
            );

        $expiredPending = $this->makePendingUser('Undangan Kedaluwarsa', 'undangan.expired@example.test');
        $expired = $this->issueInvitation($expiredPending, $admin, now()->subMinute());

        $this->get(route('invitation.accept', ['token' => $expired['token']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/accept-invitation')
                ->where('valid', false)
                ->where('message', UserInvitationService::INVALID_MESSAGE)
            );

        $acceptedPending = $this->makePendingUser('Undangan Terpakai', 'undangan.accepted@example.test');
        $accepted = $this->issueInvitation($acceptedPending, $admin);
        $accepted['invitation']->forceFill(['accepted_at' => now()])->save();

        $this->get(route('invitation.accept', ['token' => $accepted['token']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/accept-invitation')
                ->where('valid', false)
                ->where('message', UserInvitationService::INVALID_MESSAGE)
            );
    }

    public function test_accepting_invitation_sets_password_verifies_email_and_is_single_use(): void
    {
        $admin = $this->makeAdmin();
        $pending = $this->makePendingUser('Penerima Undangan', 'penerima@example.test');
        $issued = $this->issueInvitation($pending, $admin);

        $this->post(route('invitation.store', ['token' => $issued['token']]), [
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Password berhasil dibuat. Silakan masuk dengan email penerima@example.test.');

        $pending->refresh();
        $issued['invitation']->refresh();

        $this->assertNotNull($pending->password_set_at);
        $this->assertNotNull($pending->email_verified_at);
        $this->assertTrue(Hash::check('PasswordBaru123', $pending->password));
        $this->assertNotNull($issued['invitation']->accepted_at);

        $logs = $this->logsFor('user_invitation_accepted');
        $this->assertCount(1, $logs);
        $this->assertSame($pending->id, $logs[0]->user_id);
        $this->assertSame($pending->id, $logs[0]->subject_id);
        $this->assertMetadataSame(['user_id' => $pending->id], $logs[0]->metadata);
        $this->assertMetadataHasNoPii($logs[0]->metadata, [
            'Penerima Undangan',
            'penerima@example.test',
            'PasswordBaru123',
            $issued['token'],
        ]);

        $acceptedAt = $issued['invitation']->accepted_at;
        $passwordHash = $pending->password;

        $this->from(route('invitation.accept', ['token' => $issued['token']]))
            ->post(route('invitation.store', ['token' => $issued['token']]), [
                'password' => 'PasswordLain456',
                'password_confirmation' => 'PasswordLain456',
            ])
            ->assertRedirect(route('invitation.accept', ['token' => $issued['token']]))
            ->assertSessionHasErrors([
                'password' => UserInvitationService::INVALID_MESSAGE,
            ]);

        $pending->refresh();
        $issued['invitation']->refresh();
        $this->assertSame($passwordHash, $pending->password);
        $this->assertFalse(Hash::check('PasswordLain456', $pending->password));
        $this->assertTrue($issued['invitation']->accepted_at->equalTo($acceptedAt));
        $this->assertCount(1, $this->logsFor('user_invitation_accepted'));

        $this->get(route('invitation.accept', ['token' => $issued['token']]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false));

        $this->post(route('login.store'), [
            'email' => 'penerima@example.test',
            'password' => 'PasswordBaru123',
        ])->assertRedirect(route('forms.index', absolute: false));

        $this->assertAuthenticatedAs($pending->fresh());
    }

    public function test_invitation_rejects_weak_or_unconfirmed_passwords_without_accepting(): void
    {
        $admin = $this->makeAdmin();
        $pending = $this->makePendingUser('Validasi Password', 'validasi.password@example.test');
        $issued = $this->issueInvitation($pending, $admin);
        $originalHash = $pending->password;

        $cases = [
            'weak password' => [
                'password' => 'pendek',
                'password_confirmation' => 'pendek',
            ],
            'mismatch' => [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBerbeda123',
            ],
            'missing password' => [
                'password' => '',
                'password_confirmation' => '',
            ],
            'missing confirmation' => [
                'password' => 'PasswordBaru123',
            ],
        ];

        foreach ($cases as $label => $payload) {
            $this->from(route('invitation.accept', ['token' => $issued['token']]))
                ->post(route('invitation.store', ['token' => $issued['token']]), $payload)
                ->assertRedirect(route('invitation.accept', ['token' => $issued['token']]))
                ->assertSessionHasErrors('password');

            $pending->refresh();
            $issued['invitation']->refresh();

            $this->assertSame($originalHash, $pending->password, "Password changed for: {$label}");
            $this->assertNull($pending->password_set_at, "password_set_at set for: {$label}");
            $this->assertNull($pending->email_verified_at, "email_verified_at set for: {$label}");
            $this->assertNull($issued['invitation']->accepted_at, "Invitation accepted for: {$label}");
        }

        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_expired_unknown_and_inactive_user_invitations_cannot_be_accepted(): void
    {
        $admin = $this->makeAdmin();

        $expiredPending = $this->makePendingUser('Kedaluwarsa', 'kedaluwarsa@example.test');
        $expired = $this->issueInvitation($expiredPending, $admin, now()->subMinute());

        $this->from(route('invitation.accept', ['token' => $expired['token']]))
            ->post(route('invitation.store', ['token' => $expired['token']]), [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBaru123',
            ])
            ->assertSessionHasErrors([
                'password' => UserInvitationService::INVALID_MESSAGE,
            ]);

        $this->assertNull($expiredPending->refresh()->password_set_at);
        $this->assertNull($expired['invitation']->refresh()->accepted_at);

        $unknownToken = Str::random(64);

        $this->from(route('invitation.accept', ['token' => $unknownToken]))
            ->post(route('invitation.store', ['token' => $unknownToken]), [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBaru123',
            ])
            ->assertSessionHasErrors([
                'password' => UserInvitationService::INVALID_MESSAGE,
            ]);

        $inactivePending = $this->makePendingUser('Nonaktif', 'nonaktif.invitation@example.test');
        $inactive = $this->issueInvitation($inactivePending, $admin);
        $inactivePending->forceFill(['is_active' => false])->save();

        $this->get(route('invitation.accept', ['token' => $inactive['token']]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false));

        $this->from(route('invitation.accept', ['token' => $inactive['token']]))
            ->post(route('invitation.store', ['token' => $inactive['token']]), [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBaru123',
            ])
            ->assertSessionHasErrors([
                'password' => UserInvitationService::INVALID_MESSAGE,
            ]);

        $this->assertNull($inactivePending->refresh()->password_set_at);
        $this->assertNull($inactive['invitation']->refresh()->accepted_at);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_admin_can_resend_invitation_and_old_token_is_invalidated(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $pending = $this->makePendingUser('Kirim Ulang', 'kirim.ulang@example.test', 'manager');
        $old = $this->issueInvitation($pending, $admin);

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.invitation.resend', $pending))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Undangan dikirim ulang ke email pengguna.');

        $this->assertDatabaseMissing('user_invitations', ['id' => $old['invitation']->id]);

        $newInvitation = UserInvitation::query()->where('user_id', $pending->id)->sole();
        $this->assertNotSame($old['invitation']->token_hash, $newInvitation->token_hash);

        $captured = null;
        Mail::assertQueued(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$captured, $pending): bool {
            $captured = $mail;

            return $mail->hasTo($pending->email);
        });
        $this->assertInstanceOf(UserInvitationMail::class, $captured);
        $this->assertSame('Manager', $captured->roleName);
        $newToken = $this->extractTokenFromMail($captured);
        $this->assertSame(hash('sha256', $newToken), $newInvitation->token_hash);
        $this->assertNotSame($newToken, $newInvitation->token_hash);

        $logs = $this->logsFor('user_invitation_resent');
        $this->assertCount(1, $logs);
        $this->assertMetadataSame([
            'user_id' => $pending->id,
            'invitation_expires_at' => $newInvitation->expires_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ], $logs[0]->metadata);
        $this->assertMetadataHasNoPii($logs[0]->metadata, [
            'Kirim Ulang',
            'kirim.ulang@example.test',
            $old['token'],
            $newToken,
        ]);

        $this->get(route('invitation.accept', ['token' => $old['token']]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false));

        $this->from(route('invitation.accept', ['token' => $old['token']]))
            ->post(route('invitation.store', ['token' => $old['token']]), [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBaru123',
            ])
            ->assertSessionHasErrors([
                'password' => UserInvitationService::INVALID_MESSAGE,
            ]);

        $this->assertNull($pending->refresh()->password_set_at);

        $this->post(route('invitation.store', ['token' => $newToken]), [
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertRedirect(route('login'));

        $this->assertNotNull($pending->refresh()->password_set_at);
        $this->assertTrue(Hash::check('PasswordBaru123', $pending->password));
    }

    public function test_resend_is_rejected_for_password_users_and_inactive_users(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $active = $this->makeCs('Sudah Aktif', 'sudah.aktif@example.test');

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.invitation.resend', $active))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Pengguna sudah menentukan password. Gunakan fitur lupa password bila perlu.');

        $inactive = $this->makePendingUser('Belum Aktif', 'belum.aktif@example.test');
        $inactive->forceFill(['is_active' => false])->save();

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.invitation.resend', $inactive))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Aktifkan akun terlebih dahulu sebelum mengirim undangan.');

        $this->assertDatabaseCount('user_invitations', 0);
        Mail::assertNotQueued(UserInvitationMail::class);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_invitation_email_contains_link_expiry_and_role_without_secrets(): void
    {
        $url = 'https://daftar.almiratravel.co.id/invitation/'.Str::random(64);
        $mail = new UserInvitationMail(
            userName: 'Siti Aminah',
            roleName: 'Operasional',
            invitationUrl: $url,
            expiresAt: '26-12-2026 15:00 WIB',
        );

        $this->assertInstanceOf(ShouldQueue::class, $mail);
        $this->assertSame('Undangan akses Form Builder Almira', $mail->envelope()->subject);

        $html = $mail->render();

        $this->assertStringContainsString('Siti Aminah', $html);
        $this->assertStringContainsString('Operasional', $html);
        $this->assertStringContainsString($url, $html);
        $this->assertStringContainsString('26-12-2026 15:00 WIB', $html);
        $this->assertStringContainsString('Buat Password', $html);
        $this->assertStringContainsString('Form Builder Almira', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, $url));
    }

    public function test_status_for_reports_active_invited_expired_and_not_invited(): void
    {
        $service = app(UserInvitationService::class);
        $admin = $this->makeAdmin();

        $active = $this->makeCs('Status Aktif', 'status.aktif@example.test');
        $this->assertSame(UserInvitationService::STATUS_ACTIVE, $service->statusFor($active));

        $notInvited = $this->makePendingUser('Status Belum', 'status.belum@example.test');
        $this->assertSame(UserInvitationService::STATUS_NOT_INVITED, $service->statusFor($notInvited));

        $invited = $this->makePendingUser('Status Diundang', 'status.diundang@example.test');
        $this->issueInvitation($invited, $admin);
        $this->assertSame(UserInvitationService::STATUS_INVITED, $service->statusFor($invited));

        $expired = $this->makePendingUser('Status Kedaluwarsa', 'status.expired@example.test');
        $this->issueInvitation($expired, $admin, now()->subMinute());
        $this->assertSame(UserInvitationService::STATUS_EXPIRED, $service->statusFor($expired));
    }
}
