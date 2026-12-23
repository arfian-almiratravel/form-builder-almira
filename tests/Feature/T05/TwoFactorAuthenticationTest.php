<?php

namespace Tests\Feature\T05;

use App\Http\Middleware\EnsureTwoFactorIsConfigured;
use App\Mail\TwoFactorCodeMail;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthenticationTest extends T05TestCase
{
    private function makeUnconfirmedAdmin(string $name = 'Admin 2FA', string $email = 'admin.2fa@example.test'): User
    {
        return User::factory()->admin()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('PasswordAdmin123'),
            'two_factor_method' => null,
            'two_factor_secret' => null,
            'two_factor_pending_method' => null,
            'two_factor_pending_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ]);
    }

    /**
     * @return array{secret: string, recovery_codes: list<string>, setup_response: TestResponse}
     */
    private function setupTotp(User $user): array
    {
        $response = $this->actingAs($user)
            ->postJson(route('settings.two-factor.setup'), ['method' => 'totp'])
            ->assertOk()
            ->assertJsonPath('data.method', 'totp');

        $secret = (string) $response->json('data.secret');
        $code = (string) app(Google2FA::class)->getCurrentOtp($secret);

        $confirm = $this->actingAs($user)
            ->postJson(route('settings.two-factor.confirm'), ['code' => $code])
            ->assertOk();

        /** @var list<string> $codes */
        $codes = $confirm->json('data.recovery_codes');

        return ['secret' => $secret, 'recovery_codes' => $codes, 'setup_response' => $response];
    }

    private function loginWithPassword(User $user, string $password = 'PasswordCs123'): TestResponse
    {
        return $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => $password,
        ]);
    }

    private function lastTwoFactorMail(string $purposeLabel): ?TwoFactorCodeMail
    {
        $last = Mail::queued(TwoFactorCodeMail::class)
            ->filter(static fn (mixed $mail): bool => $mail instanceof TwoFactorCodeMail && $mail->purposeLabel === $purposeLabel)
            ->last();

        return $last instanceof TwoFactorCodeMail ? $last : null;
    }

    public function test_totp_setup_login_replay_protection_and_recovery_code(): void
    {
        $user = $this->makeCs('CS TOTP', 'cs.totp@example.test');

        $this->actingAs($user)
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('twoFactor.enabled', false)
                ->where('twoFactor.method', null)
                ->where('twoFactor.required', false)
                ->where('twoFactor.pending_method', null)
                ->where('twoFactor.recovery_codes_remaining', 0)
                ->has('passwordRules')
            );

        $setup = $this->actingAs($user)
            ->postJson(route('settings.two-factor.setup'), ['method' => 'totp'])
            ->assertOk()
            ->assertJsonPath('data.method', 'totp');

        $secret = (string) $setup->json('data.secret');
        $qrSvg = (string) $setup->json('data.qr_svg');
        $otpauthUrl = (string) $setup->json('data.otpauth_url');

        $this->assertNotSame('', $secret);
        $this->assertStringContainsString('<svg', $qrSvg);
        $this->assertStringStartsWith('otpauth://totp/', $otpauthUrl);

        $rawPendingSecret = DB::table('users')->where('id', $user->id)->value('two_factor_pending_secret');
        $this->assertIsString($rawPendingSecret);
        $this->assertNotSame($secret, $rawPendingSecret);

        $this->actingAs($user)
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactor.enabled', false)
                ->where('twoFactor.pending_method', 'totp')
                ->where('twoFactor.pending_totp.secret', $secret)
                ->where('twoFactor.pending_totp.qr_svg', fn ($svg) => is_string($svg) && str_contains($svg, '<svg'))
            );

        $validCode = (string) app(Google2FA::class)->getCurrentOtp($secret);
        $wrongCode = $validCode === '000000' ? '111111' : '000000';

        $this->actingAs($user)
            ->postJson(route('settings.two-factor.confirm'), ['code' => $wrongCode])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertFalse($user->refresh()->hasEnabledTwoFactor());

        $confirm = $this->actingAs($user)
            ->postJson(route('settings.two-factor.confirm'), ['code' => $validCode])
            ->assertOk()
            ->assertJsonPath('data.method', 'totp')
            ->assertJsonPath('data.method_label', 'Google Authenticator');

        /** @var list<string> $recoveryCodes */
        $recoveryCodes = $confirm->json('data.recovery_codes');
        $this->assertCount(8, $recoveryCodes);
        $this->assertCount(8, array_unique($recoveryCodes));

        $user->refresh();
        $this->assertTrue($user->hasEnabledTwoFactor());
        $this->assertSame('totp', $user->two_factor_method);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNull($user->two_factor_pending_method);
        $this->assertNull($user->two_factor_pending_secret);
        $this->assertCount(8, $user->two_factor_recovery_codes ?? []);

        foreach ($recoveryCodes as $index => $rawCode) {
            $this->assertTrue(Hash::check($rawCode, (string) $user->two_factor_recovery_codes[$index]));
        }

        $rawUser = DB::table('users')->where('id', $user->id)->first();
        $this->assertIsObject($rawUser);
        $this->assertNotSame($secret, $rawUser->two_factor_secret);
        $this->assertStringNotContainsString($recoveryCodes[0], (string) $rawUser->two_factor_recovery_codes);

        $logs = $this->logsFor('two_factor_enabled');
        $this->assertCount(1, $logs);
        $this->assertSame($user->id, $logs[0]->user_id);
        $this->assertSame($user->id, $logs[0]->subject_id);
        $this->assertMetadataSame([
            'user_id' => $user->id,
            'method' => 'totp',
        ], $logs[0]->metadata);
        $encodedMetadata = json_encode($logs[0]->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($secret, $encodedMetadata);
        $this->assertStringNotContainsString($recoveryCodes[0], $encodedMetadata);

        // Login: password benar belum membuat user terautentikasi penuh.
        $this->post(route('logout'));
        $this->assertGuest();

        $this->loginWithPassword($user)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/two-factor-challenge')
                ->where('method', 'totp')
                ->where('method_label', 'Google Authenticator')
                ->where('masked_email', fn ($value) => is_string($value) && str_starts_with($value, 'cs') && str_contains($value, '***') && str_ends_with($value, '@example.test'))
                ->has('resend_after_seconds')
                ->where('code_ttl_minutes', 5)
            );

        $this->from(route('two-factor.challenge'))
            ->post(route('two-factor.challenge.store'), ['code' => $wrongCode])
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        $loginCode = (string) app(Google2FA::class)->getCurrentOtp($secret);

        $this->post(route('two-factor.challenge.store'), ['code' => $loginCode])
            ->assertRedirect(route('forms.index'));
        $this->assertAuthenticatedAs($user);

        // Replay kode TOTP yang sama harus ditolak.
        $this->post(route('logout'));
        $this->assertGuest();
        $this->loginWithPassword($user)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->from(route('two-factor.challenge'))
            ->post(route('two-factor.challenge.store'), ['code' => $loginCode])
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        // Recovery code dapat dipakai sekali.
        $this->post(route('two-factor.challenge.store'), ['code' => $recoveryCodes[0]])
            ->assertRedirect(route('forms.index'));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->refresh()->two_factor_recovery_codes ?? []);

        $recoveryLogs = $this->logsFor('two_factor_recovery_used');
        $this->assertCount(1, $recoveryLogs);
        $this->assertMetadataSame(['user_id' => $user->id], $recoveryLogs[0]->metadata);

        $this->post(route('logout'));
        $this->loginWithPassword($user)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->from(route('two-factor.challenge'))
            ->post(route('two-factor.challenge.store'), ['code' => $recoveryCodes[0]])
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_email_otp_setup_resend_login_expiry_and_attempt_limit(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-23 08:00:00', 'UTC'));

        try {
            $user = $this->makeCs('CS Email OTP', 'cs.email.otp@example.test');

            $setup = $this->actingAs($user)
                ->postJson(route('settings.two-factor.setup'), ['method' => 'email'])
                ->assertOk()
                ->assertJsonPath('data.method', 'email');

            $this->assertSame(60, $setup->json('data.resend_after_seconds'));

            $setupMail = $this->lastTwoFactorMail('Aktivasi OTP Email');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $setupMail);
            $this->assertTrue($setupMail->hasTo($user->email));
            $code = $setupMail->code;
            $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
            $this->assertSame('23-12-2026 15:05 WIB', $setupMail->expiresAt);
            $this->assertStringContainsString($code, $setupMail->render());

            $user->refresh();
            $this->assertNotSame($code, $user->two_factor_email_code_hash);
            $this->assertTrue(Hash::check($code, (string) $user->two_factor_email_code_hash));
            $this->assertTrue($user->two_factor_email_code_expires_at?->equalTo(Carbon::parse('2026-12-23 08:05:00', 'UTC')));

            $this->actingAs($user)
                ->get(route('security.edit'))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('twoFactor.enabled', false)
                    ->where('twoFactor.pending_method', 'email')
                    ->where('twoFactor.pending_label', 'OTP Email')
                    ->where('twoFactor.pending_totp', null)
                );

            $this->actingAs($user)
                ->postJson(route('settings.two-factor.email-code'))
                ->assertStatus(422)
                ->assertJsonValidationErrors('code');
            Mail::assertQueued(TwoFactorCodeMail::class, 1);

            $wrongCode = $code === '000000' ? '111111' : '000000';

            $this->actingAs($user)
                ->postJson(route('settings.two-factor.confirm'), ['code' => $wrongCode])
                ->assertStatus(422)
                ->assertJsonValidationErrors('code');

            $this->assertSame(1, $user->refresh()->two_factor_email_code_attempts);

            $confirm = $this->actingAs($user)
                ->postJson(route('settings.two-factor.confirm'), ['code' => $code])
                ->assertOk()
                ->assertJsonPath('data.method', 'email')
                ->assertJsonPath('data.method_label', 'OTP Email');

            /** @var list<string> $recoveryCodes */
            $recoveryCodes = $confirm->json('data.recovery_codes');
            $this->assertCount(8, $recoveryCodes);

            $user->refresh();
            $this->assertTrue($user->hasEnabledTwoFactor());
            $this->assertSame('email', $user->two_factor_method);
            $this->assertNull($user->two_factor_secret);
            $this->assertNull($user->two_factor_pending_method);
            $this->assertNull($user->two_factor_email_code_hash);
            $this->assertNotNull($user->two_factor_confirmed_at);

            $logs = $this->logsFor('two_factor_enabled');
            $this->assertCount(1, $logs);
            $this->assertMetadataSame([
                'user_id' => $user->id,
                'method' => 'email',
            ], $logs[0]->metadata);

            // Login memicu email OTP dan challenge email.
            $this->post(route('logout'));
            $this->assertGuest();

            $this->loginWithPassword($user)->assertRedirect(route('two-factor.challenge'));
            $this->assertGuest();

            $loginMail = $this->lastTwoFactorMail('Masuk ke aplikasi');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $loginMail);
            $loginCode = $loginMail->code;

            $this->get(route('two-factor.challenge'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('auth/two-factor-challenge')
                    ->where('method', 'email')
                    ->where('method_label', 'OTP Email')
                    ->where('masked_email', fn ($value) => is_string($value) && str_starts_with($value, 'cs') && str_contains($value, '***') && str_ends_with($value, '@example.test'))
                    ->where('resend_after_seconds', 60)
                );

            // Cooldown kirim ulang.
            $this->from(route('two-factor.challenge'))
                ->post(route('two-factor.challenge.resend'))
                ->assertRedirect(route('two-factor.challenge'))
                ->assertSessionHasErrors('code');

            Carbon::setTestNow(Carbon::parse('2026-12-23 08:01:01', 'UTC'));

            $this->post(route('two-factor.challenge.resend'))
                ->assertRedirect(route('two-factor.challenge'))
                ->assertSessionHas('success');

            $resentMail = $this->lastTwoFactorMail('Masuk ke aplikasi');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $resentMail);
            $this->assertNotSame($loginCode, $resentMail->code);

            // Kode lama tidak valid setelah resend.
            $this->from(route('two-factor.challenge'))
                ->post(route('two-factor.challenge.store'), ['code' => $loginCode])
                ->assertRedirect(route('two-factor.challenge'))
                ->assertSessionHasErrors('code');
            $this->assertGuest();

            // Kode baru valid.
            $this->post(route('two-factor.challenge.store'), ['code' => $resentMail->code])
                ->assertRedirect(route('forms.index'));
            $this->assertAuthenticatedAs($user);

            // Uji kedaluwarsa kode email.
            $this->post(route('logout'));
            $this->assertGuest();
            $this->loginWithPassword($user)->assertRedirect(route('two-factor.challenge'));
            $this->assertGuest();

            $expiringMail = $this->lastTwoFactorMail('Masuk ke aplikasi');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $expiringMail);

            Carbon::setTestNow(Carbon::parse('2026-12-23 08:07:00', 'UTC'));

            $this->from(route('two-factor.challenge'))
                ->post(route('two-factor.challenge.store'), ['code' => $expiringMail->code])
                ->assertRedirect(route('two-factor.challenge'))
                ->assertSessionHasErrors('code');
            $this->assertGuest();

            // Ambil kode baru setelah cooldown, lalu uji batas 5 percobaan.
            $this->get(route('two-factor.challenge'))->assertOk();
            $attemptMail = $this->lastTwoFactorMail('Masuk ke aplikasi');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $attemptMail);
            $this->assertNotSame($expiringMail->code, $attemptMail->code);

            $wrongAttempt = $attemptMail->code === '000000' ? '111111' : '000000';

            for ($i = 0; $i < TwoFactorService::MAX_EMAIL_ATTEMPTS; $i++) {
                $this->from(route('two-factor.challenge'))
                    ->post(route('two-factor.challenge.store'), ['code' => $wrongAttempt])
                    ->assertRedirect(route('two-factor.challenge'))
                    ->assertSessionHasErrors('code');
            }

            // Kode benar pun ditolak setelah batas percobaan tercapai.
            $this->from(route('two-factor.challenge'))
                ->post(route('two-factor.challenge.store'), ['code' => $attemptMail->code])
                ->assertRedirect(route('two-factor.challenge'))
                ->assertSessionHasErrors('code');
            $this->assertGuest();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_mandatory_2fa_for_admin_and_manager_with_setup_enforcement(): void
    {
        $admin = $this->makeUnconfirmedAdmin();

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'PasswordAdmin123',
        ])
            ->assertRedirect(route('security.edit'))
            ->assertSessionHas('info', EnsureTwoFactorIsConfigured::REQUIRED_MESSAGE);

        $this->assertAuthenticatedAs($admin);

        $this->get(route('admin.forms.index'))
            ->assertRedirect(route('security.edit'))
            ->assertSessionHas('info', EnsureTwoFactorIsConfigured::REQUIRED_MESSAGE);

        $this->getJson(route('admin.forms.index'))
            ->assertForbidden()
            ->assertJsonPath('setup_required', true)
            ->assertJsonPath('redirect', route('security.edit'));

        $this->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('twoFactor.enabled', false)
                ->where('twoFactor.required', true)
            );

        $setup = $this->postJson(route('settings.two-factor.setup'), ['method' => 'totp'])
            ->assertOk();
        $secret = (string) $setup->json('data.secret');
        $code = (string) app(Google2FA::class)->getCurrentOtp($secret);

        $this->postJson(route('settings.two-factor.confirm'), ['code' => $code])->assertOk();

        $this->get(route('admin.forms.index'))->assertOk();
        $admin->refresh();
        $this->assertTrue($admin->hasEnabledTwoFactor());

        // Role wajib tidak boleh menonaktifkan 2FA.
        $freshCode = (string) app(Google2FA::class)->getCurrentOtp($secret);
        $this->postJson(route('settings.two-factor.disable'), [
            'current_password' => 'PasswordAdmin123',
            'code' => $freshCode,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('two_factor');

        $this->assertTrue($admin->refresh()->hasEnabledTwoFactor());

        // Manager juga wajib 2FA; CS tidak wajib.
        $managerRole = Role::query()->where('slug', Role::SLUG_MANAGER)->firstOrFail();
        $manager = User::factory()->create([
            'name' => 'Manager 2FA',
            'email' => 'manager.2fa@example.test',
            'role_id' => $managerRole->id,
            'password' => Hash::make('PasswordManager123'),
            'password_set_at' => now(),
            'two_factor_method' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->post(route('logout'));
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => $manager->email,
            'password' => 'PasswordManager123',
        ])
            ->assertRedirect(route('security.edit'))
            ->assertSessionHas('info', EnsureTwoFactorIsConfigured::REQUIRED_MESSAGE);
        $this->assertAuthenticatedAs($manager);

        $this->get(route('admin.history.index'))
            ->assertRedirect(route('security.edit'));

        $this->post(route('logout'));
        $this->assertGuest();

        $cs = $this->makeCs('CS Tanpa 2FA', 'cs.no2fa@example.test');
        // Password makeCs adalah PasswordCs123.
        $this->loginWithPassword($cs);
        $this->assertAuthenticatedAs($cs);
        $this->get(route('forms.index'))->assertOk();

        // Admin yang sudah mengaktifkan 2FA dapat mengakses area admin.
        $this->post(route('logout'));
        $this->assertGuest();
        $this->loginWithPassword($admin, 'PasswordAdmin123')->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), [
            'code' => (string) app(Google2FA::class)->getCurrentOtp($secret),
        ])->assertRedirect(route('forms.index'));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.forms.index'))->assertOk();
    }

    public function test_switching_methods_disable_and_regenerate_recovery_codes(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-23 09:00:00', 'UTC'));

        try {
            $user = $this->makeCs('CS Switch', 'cs.switch@example.test');
            $totp = $this->setupTotp($user);
            $secret = $totp['secret'];
            $oldRecoveryCode = $totp['recovery_codes'][0];

            // Ganti metode wajib password + kode aktif (validasi).
            $this->actingAs($user)
                ->postJson(route('settings.two-factor.setup'), ['method' => 'email'])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['current_password', 'current_code']);

            $this->actingAs($user)
                ->postJson(route('settings.two-factor.setup'), [
                    'method' => 'email',
                    'current_password' => 'salah',
                    'current_code' => '123456',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['current_password']);

            $validTotpCode = (string) app(Google2FA::class)->getCurrentOtp($secret);
            $wrongTotpCode = $validTotpCode === '000000' ? '111111' : '000000';

            $this->actingAs($user)
                ->postJson(route('settings.two-factor.setup'), [
                    'method' => 'email',
                    'current_password' => 'PasswordCs123',
                    'current_code' => $wrongTotpCode,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['code']);

            // Mulai switch ke email dengan kode TOTP valid.
            $totpCode = (string) app(Google2FA::class)->getCurrentOtp($secret);

            $switchStart = $this->actingAs($user)
                ->postJson(route('settings.two-factor.setup'), [
                    'method' => 'email',
                    'current_password' => 'PasswordCs123',
                    'current_code' => $totpCode,
                ])
                ->assertOk()
                ->assertJsonPath('data.method', 'email');

            $this->assertSame(60, $switchStart->json('data.resend_after_seconds'));

            // Metode aktif tetap TOTP sampai kode email dikonfirmasi.
            $this->assertSame('totp', $user->refresh()->two_factor_method);
            $this->assertSame('email', $user->two_factor_pending_method);

            $mail = $this->lastTwoFactorMail('Aktivasi OTP Email');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $mail);

            $switched = $this->actingAs($user)
                ->postJson(route('settings.two-factor.confirm'), ['code' => $mail->code])
                ->assertOk()
                ->assertJsonPath('data.method', 'email');

            /** @var list<string> $newCodes */
            $newCodes = $switched->json('data.recovery_codes');
            $this->assertCount(8, $newCodes);
            $this->assertNotContains($oldRecoveryCode, $newCodes);

            $user->refresh();
            $this->assertSame('email', $user->two_factor_method);
            $this->assertNull($user->two_factor_secret);
            $this->assertNull($user->two_factor_pending_method);

            $switchLog = $this->logsFor('two_factor_switched');
            $this->assertCount(1, $switchLog);
            $this->assertMetadataSame([
                'user_id' => $user->id,
                'method' => 'email',
                'previous_method' => 'totp',
            ], $switchLog[0]->metadata);

            // Untuk metode email aktif, minta kode email sebelum verifikasi.
            $this->actingAs($user)
                ->postJson(route('settings.two-factor.recovery-codes'), [
                    'current_password' => 'PasswordCs123',
                    'code' => '000000',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['code']);

            Carbon::setTestNow(Carbon::parse('2026-12-23 09:02:00', 'UTC'));

            $this->actingAs($user)
                ->postJson(route('settings.two-factor.email-code'))
                ->assertOk();

            $verifyMail = $this->lastTwoFactorMail('Verifikasi keamanan akun');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $verifyMail);

            $regen = $this->actingAs($user)
                ->postJson(route('settings.two-factor.recovery-codes'), [
                    'current_password' => 'PasswordCs123',
                    'code' => $verifyMail->code,
                ])
                ->assertOk();

            /** @var list<string> $regeneratedCodes */
            $regeneratedCodes = $regen->json('data.recovery_codes');
            $this->assertCount(8, $regeneratedCodes);
            $this->assertCount(1, $this->logsFor('two_factor_recovery_regenerated'));

            // Nonaktifkan 2FA (role opsional): minta kode email verifikasi dulu.
            Carbon::setTestNow(Carbon::parse('2026-12-23 09:04:00', 'UTC'));
            $this->actingAs($user)->postJson(route('settings.two-factor.email-code'))->assertOk();

            $disableMail = $this->lastTwoFactorMail('Verifikasi keamanan akun');
            $this->assertInstanceOf(TwoFactorCodeMail::class, $disableMail);

            $this->actingAs($user)
                ->postJson(route('settings.two-factor.disable'), [
                    'current_password' => 'PasswordCs123',
                    'code' => $disableMail->code,
                ])
                ->assertOk()
                ->assertJsonPath('data.enabled', false);

            $user->refresh();
            $this->assertFalse($user->hasEnabledTwoFactor());
            $this->assertNull($user->two_factor_method);
            $this->assertNull($user->two_factor_secret);
            $this->assertNull($user->two_factor_confirmed_at);
            $this->assertNull($user->two_factor_recovery_codes);
            $this->assertCount(1, $this->logsFor('two_factor_disabled'));

            // Setelah dinonaktifkan, login tidak meminta 2FA.
            $this->post(route('logout'));
            $this->loginWithPassword($user);
            $this->assertAuthenticatedAs($user);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_can_reset_other_user_two_factor_but_not_self_and_history_records_it(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin('Admin Reset 2FA', 'admin.reset2fa@example.test');
        $target = $this->makeCs('CS Target Reset', 'cs.reset2fa@example.test');
        $this->setupTotp($target);
        $target->refresh();
        $this->assertTrue($target->hasEnabledTwoFactor());

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.two-factor.reset', $target))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Autentikasi dua langkah pengguna berhasil direset.');

        $target->refresh();
        $this->assertFalse($target->hasEnabledTwoFactor());
        $this->assertNull($target->two_factor_method);
        $this->assertNull($target->two_factor_confirmed_at);
        $this->assertNull($target->two_factor_secret);
        $this->assertNull($target->two_factor_recovery_codes);

        $logs = $this->logsFor('two_factor_reset');
        $this->assertCount(1, $logs);
        $this->assertSame($admin->id, $logs[0]->user_id);
        $this->assertSame($target->id, $logs[0]->subject_id);
        $this->assertMetadataSame([
            'user_id' => $target->id,
            'previous_method' => 'totp',
        ], $logs[0]->metadata);
        $this->assertMetadataHasNoPii($logs[0]->metadata, [$target->email, $target->name]);

        // Reset diri sendiri ditolak lewat menu Pengguna.
        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.two-factor.reset', $admin))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error', 'Gunakan menu Keamanan untuk mengubah autentikasi dua langkah akun Anda sendiri.');
        $this->assertTrue($admin->refresh()->hasEnabledTwoFactor());

        // CS tanpa users.manage ditolak.
        $this->actingAs($target)
            ->post(route('admin.users.two-factor.reset', $admin))
            ->assertForbidden();

        // Riwayat menampilkan aktivitas 2FA dengan label aman.
        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'two_factor_reset']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.meta.total', 1)
                ->where('activities.data.0.action_label', 'Mereset 2FA pengguna')
                ->where('activities.data.0.summary', '2FA pengguna direset oleh Admin.')
                ->where('activities.data.0.subject_type', 'user')
            );

        // Halaman Pengguna memuat status 2FA.
        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users', 2)
                ->where('users.0.two_factor_enabled', true)
            );
    }

    public function test_guest_routes_and_expired_pending_challenge(): void
    {
        $this->postJson(route('settings.two-factor.setup'), ['method' => 'totp'])
            ->assertUnauthorized();

        $this->get(route('two-factor.challenge'))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-23 10:00:00', 'UTC'));

        try {
            $user = $this->makeCs('CS Expired', 'cs.expired2fa@example.test');
            $this->setupTotp($user);
            $this->post(route('logout'));
            $this->assertGuest();

            $this->loginWithPassword($user)->assertRedirect(route('two-factor.challenge'));
            $this->assertGuest();

            Carbon::setTestNow(Carbon::parse('2026-12-23 10:11:00', 'UTC'));

            $this->get(route('two-factor.challenge'))
                ->assertRedirect(route('login'))
                ->assertSessionHas('error');
            $this->assertGuest();
        } finally {
            Carbon::setTestNow();
        }
    }
}
