<?php

namespace App\Services;

use App\Mail\TwoFactorCodeMail;
use App\Models\User;
use App\Support\Iso8601;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

final class TwoFactorService
{
    public const METHOD_TOTP = 'totp';

    public const METHOD_EMAIL = 'email';

    public const PURPOSE_LOGIN = 'login';

    public const PURPOSE_SETUP_EMAIL = 'setup_email';

    public const PURPOSE_VERIFY = 'verify';

    public const CODE_TTL_MINUTES = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_EMAIL_ATTEMPTS = 5;

    public const RECOVERY_CODE_COUNT = 8;

    private const EMAIL_CODE_RATE_LIMIT = 5;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly TwoFactorAuthenticationProvider $provider,
        private readonly Google2FA $google2fa,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function stateFor(User $user): array
    {
        $pendingTotp = null;

        if (
            $user->two_factor_pending_method === self::METHOD_TOTP
            && is_string($user->two_factor_pending_secret)
            && $user->two_factor_pending_secret !== ''
        ) {
            $url = $this->otpauthUrl($user, $user->two_factor_pending_secret);
            $pendingTotp = [
                'secret' => $user->two_factor_pending_secret,
                'otpauth_url' => $url,
                'qr_svg' => $this->qrCodeSvg($url),
            ];
        }

        $recoveryCodes = $user->two_factor_recovery_codes;

        return [
            'enabled' => $user->hasEnabledTwoFactor(),
            'method' => $user->two_factor_method,
            'method_label' => $this->methodLabel($user->two_factor_method),
            'confirmed_at' => Iso8601::utc($user->two_factor_confirmed_at),
            'required' => $user->requiresTwoFactor(),
            'pending_method' => $user->two_factor_pending_method,
            'pending_label' => $this->methodLabel($user->two_factor_pending_method),
            'pending_totp' => $pendingTotp,
            'recovery_codes_remaining' => is_array($recoveryCodes) ? count($recoveryCodes) : 0,
            'masked_email' => $this->maskEmail($user->email),
            'resend_after_seconds' => $this->resendAfterSeconds($user),
        ];
    }

    /**
     * @return array{method: string, secret: string, otpauth_url: string, qr_svg: string}
     */
    public function startTotpSetup(User $user): array
    {
        $secret = (string) $this->google2fa->generateSecretKey(32);
        $url = $this->otpauthUrl($user, $secret);

        $user->forceFill([
            'two_factor_pending_method' => self::METHOD_TOTP,
            'two_factor_pending_secret' => $secret,
            'two_factor_email_code_hash' => null,
            'two_factor_email_code_expires_at' => null,
            'two_factor_email_code_sent_at' => null,
            'two_factor_email_code_attempts' => 0,
        ])->save();

        return [
            'method' => self::METHOD_TOTP,
            'secret' => $secret,
            'otpauth_url' => $url,
            'qr_svg' => $this->qrCodeSvg($url),
        ];
    }

    /**
     * @return array{method: string, masked_email: string, resend_after_seconds: int}
     */
    public function startEmailSetup(User $user, ?User $actor = null): array
    {
        $user->forceFill([
            'two_factor_pending_method' => self::METHOD_EMAIL,
            'two_factor_pending_secret' => null,
        ])->save();

        $this->sendEmailCode($user, self::PURPOSE_SETUP_EMAIL, $actor, false);

        return [
            'method' => self::METHOD_EMAIL,
            'masked_email' => $this->maskEmail($user->email),
            'resend_after_seconds' => $this->resendAfterSeconds($user),
        ];
    }

    /**
     * @return array{method: string, recovery_codes: list<string>}
     *
     * @throws ValidationException
     */
    public function confirmSetup(User $user, string $code, ?string $ipAddress = null): array
    {
        $pendingMethod = $user->two_factor_pending_method;

        if (! in_array($pendingMethod, [self::METHOD_TOTP, self::METHOD_EMAIL], true)) {
            throw ValidationException::withMessages([
                'code' => ['Tidak ada proses aktivasi 2FA yang sedang berjalan.'],
            ]);
        }

        $normalized = trim($code);

        if ($pendingMethod === self::METHOD_TOTP) {
            $secret = $user->two_factor_pending_secret;

            if (
                ! is_string($secret)
                || $secret === ''
                || preg_match('/^\d{6}$/', $normalized) !== 1
                || ! $this->google2fa->verifyKey($secret, $normalized)
            ) {
                throw ValidationException::withMessages([
                    'code' => ['Kode verifikasi Google Authenticator tidak valid.'],
                ]);
            }
        } elseif (! $this->verifyEmailCode($user, $normalized)) {
            throw ValidationException::withMessages([
                'code' => ['Kode verifikasi email tidak valid atau sudah kedaluwarsa.'],
            ]);
        }

        $previousMethod = $user->hasEnabledTwoFactor() ? $user->two_factor_method : null;
        $recoveryCodes = $this->generateRecoveryCodes();

        $user->refresh();

        $user->forceFill([
            'two_factor_method' => $pendingMethod,
            'two_factor_secret' => $pendingMethod === self::METHOD_TOTP ? $user->two_factor_pending_secret : null,
            'two_factor_confirmed_at' => Carbon::now('UTC'),
            'two_factor_pending_method' => null,
            'two_factor_pending_secret' => null,
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($recoveryCodes),
            'two_factor_email_code_hash' => null,
            'two_factor_email_code_expires_at' => null,
            'two_factor_email_code_sent_at' => null,
            'two_factor_email_code_attempts' => 0,
        ])->save();

        $metadata = [
            'user_id' => $user->id,
            'method' => $pendingMethod,
        ];

        if ($previousMethod !== null) {
            $metadata['previous_method'] = $previousMethod;
        }

        $this->safeAudit(
            $user,
            $previousMethod !== null ? 'two_factor_switched' : 'two_factor_enabled',
            $user,
            $metadata,
            $ipAddress,
        );

        return [
            'method' => $pendingMethod,
            'recovery_codes' => $recoveryCodes,
        ];
    }

    public function cancelPendingSetup(User $user): void
    {
        if (! $user->hasPendingTwoFactorSetup()) {
            return;
        }

        $user->forceFill([
            'two_factor_pending_method' => null,
            'two_factor_pending_secret' => null,
            ...$this->clearedEmailCodeAttributes(),
        ])->save();
    }

    /**
     * @throws ValidationException
     */
    public function sendEmailCode(
        User $user,
        string $purpose,
        ?User $actor = null,
        bool $enforceCooldown = true,
    ): void {
        $now = Carbon::now('UTC');

        if ($enforceCooldown) {
            $remaining = $this->resendAfterSeconds($user);

            if ($remaining > 0) {
                throw ValidationException::withMessages([
                    'code' => ["Tunggu {$remaining} detik sebelum meminta kode baru."],
                ]);
            }
        }

        $rateKey = 'two-factor-email:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateKey, self::EMAIL_CODE_RATE_LIMIT)) {
            $seconds = RateLimiter::availableIn($rateKey);

            throw ValidationException::withMessages([
                'code' => ["Terlalu banyak permintaan kode. Coba lagi dalam {$seconds} detik."],
            ]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = $now->copy()->addMinutes(self::CODE_TTL_MINUTES);

        $user->forceFill([
            'two_factor_email_code_hash' => Hash::make($code),
            'two_factor_email_code_expires_at' => $expiresAt,
            'two_factor_email_code_sent_at' => $now,
            'two_factor_email_code_attempts' => 0,
        ])->save();

        try {
            $expiresWib = $expiresAt->copy()
                ->timezone('Asia/Jakarta')
                ->format('d-m-Y H:i').' WIB';

            Mail::to($user->email)->queue(new TwoFactorCodeMail(
                userName: $user->name,
                code: $code,
                expiresAt: $expiresWib,
                purposeLabel: $this->purposeLabel($purpose),
            ));
        } catch (Throwable $exception) {
            Log::warning('Two-factor email code failed to queue.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);

            $user->forceFill($this->clearedEmailCodeAttributes())->save();
            $this->safeAudit($actor, 'two_factor_email_failed', $user, ['user_id' => $user->id]);

            throw ValidationException::withMessages([
                'code' => ['Gagal mengirim kode ke email. Silakan coba lagi.'],
            ]);
        }

        RateLimiter::hit($rateKey, 3600);
    }

    public function resendAfterSeconds(User $user): int
    {
        if ($user->two_factor_email_code_sent_at === null) {
            return 0;
        }

        $availableAt = $user->two_factor_email_code_sent_at->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS);

        return max(0, $availableAt->getTimestamp() - Carbon::now('UTC')->getTimestamp());
    }

    public function hasValidEmailCode(User $user): bool
    {
        return is_string($user->two_factor_email_code_hash)
            && $user->two_factor_email_code_hash !== ''
            && $user->two_factor_email_code_expires_at !== null
            && $user->two_factor_email_code_expires_at->isFuture()
            && (int) $user->two_factor_email_code_attempts < self::MAX_EMAIL_ATTEMPTS;
    }

    public function verifyActiveFactor(User $user, string $code, ?string $ipAddress = null): bool
    {
        if (! $user->hasEnabledTwoFactor()) {
            return false;
        }

        $normalized = trim($code);

        if (preg_match('/^\d{6}$/', $normalized) === 1) {
            if ($user->two_factor_method === self::METHOD_TOTP) {
                $secret = $user->two_factor_secret;

                return is_string($secret)
                    && $secret !== ''
                    && $this->provider->verify($secret, $normalized);
            }

            if ($user->two_factor_method === self::METHOD_EMAIL) {
                return $this->verifyEmailCode($user, $normalized);
            }
        }

        if ($this->consumeRecoveryCode($user, $normalized)) {
            $this->safeAudit($user, 'two_factor_recovery_used', $user, [
                'user_id' => $user->id,
            ], $ipAddress);

            return true;
        }

        return false;
    }

    /**
     * @throws ValidationException
     */
    public function disableTwoFactor(User $user, ?string $ipAddress = null): void
    {
        if ($user->requiresTwoFactor()) {
            throw ValidationException::withMessages([
                'two_factor' => ['Role Anda wajib menggunakan autentikasi dua langkah.'],
            ]);
        }

        $previousMethod = $user->two_factor_method;
        $this->clearTwoFactorState($user);

        $metadata = ['user_id' => $user->id];

        if (is_string($previousMethod) && $previousMethod !== '') {
            $metadata['previous_method'] = $previousMethod;
        }

        $this->safeAudit($user, 'two_factor_disabled', $user, $metadata, $ipAddress);
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user, ?string $ipAddress = null): array
    {
        $codes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($codes),
        ])->save();

        $this->safeAudit($user, 'two_factor_recovery_regenerated', $user, [
            'user_id' => $user->id,
        ], $ipAddress);

        return $codes;
    }

    public function resetForUser(User $target, User $actor, ?string $ipAddress = null): bool
    {
        $hadState = $target->hasEnabledTwoFactor()
            || $target->hasPendingTwoFactorSetup()
            || $target->two_factor_email_code_hash !== null;

        if (! $hadState) {
            return false;
        }

        $previousMethod = $target->two_factor_method;
        $this->clearTwoFactorState($target);

        $metadata = ['user_id' => $target->id];

        if (is_string($previousMethod) && $previousMethod !== '') {
            $metadata['previous_method'] = $previousMethod;
        }

        $this->safeAudit($actor, 'two_factor_reset', $target, $metadata, $ipAddress);

        return true;
    }

    public function methodLabel(?string $method): ?string
    {
        return match ($method) {
            self::METHOD_TOTP => 'Google Authenticator',
            self::METHOD_EMAIL => 'OTP Email',
            default => null,
        };
    }

    public function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);

        if (count($parts) !== 2) {
            return '***';
        }

        $local = $parts[0];
        $length = mb_strlen($local);

        if ($length > 2) {
            $maskedLocal = mb_substr($local, 0, 2).str_repeat('*', max(2, $length - 2));
        } else {
            $maskedLocal = str_repeat('*', max(2, $length));
        }

        return $maskedLocal.'@'.$parts[1];
    }

    private function verifyEmailCode(User $user, string $code): bool
    {
        if (preg_match('/^\d{6}$/', $code) !== 1 || ! $this->hasValidEmailCode($user)) {
            return false;
        }

        $hash = $user->two_factor_email_code_hash;

        if (! is_string($hash) || $hash === '') {
            return false;
        }

        if (! Hash::check($code, $hash)) {
            $user->forceFill([
                'two_factor_email_code_attempts' => (int) $user->two_factor_email_code_attempts + 1,
            ])->save();

            return false;
        }

        $user->forceFill($this->clearedEmailCodeAttributes())->save();

        return true;
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes;

        if (! is_array($codes)) {
            return false;
        }

        $normalized = strtoupper(trim($code));

        if ($normalized === '') {
            return false;
        }

        foreach ($codes as $index => $hash) {
            if ($hash !== '' && Hash::check($normalized, $hash)) {
                unset($codes[$index]);
                $user->forceFill([
                    'two_factor_recovery_codes' => array_values($codes),
                ])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = strtoupper(Str::random(5)).'-'.strtoupper(Str::random(5));
        }

        return $codes;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function hashRecoveryCodes(array $codes): array
    {
        return array_map(static fn (string $code): string => Hash::make($code), $codes);
    }

    /**
     * @return array<string, null|int>
     */
    private function clearedEmailCodeAttributes(): array
    {
        return [
            'two_factor_email_code_hash' => null,
            'two_factor_email_code_expires_at' => null,
            'two_factor_email_code_sent_at' => null,
            'two_factor_email_code_attempts' => 0,
        ];
    }

    private function clearTwoFactorState(User $user): void
    {
        $user->forceFill([
            'two_factor_method' => null,
            'two_factor_secret' => null,
            'two_factor_pending_method' => null,
            'two_factor_pending_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            ...$this->clearedEmailCodeAttributes(),
        ])->save();
    }

    private function otpauthUrl(User $user, string $secret): string
    {
        return (string) $this->provider->qrCodeUrl('Form Builder Almira', $user->email, $secret);
    }

    private function qrCodeSvg(string $url): string
    {
        $svg = (new Writer(
            new ImageRenderer(
                new RendererStyle(220, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(11, 59, 96))),
                new SvgImageBackEnd,
            ),
        ))->writeString($url);

        $newlinePosition = strpos($svg, "\n");

        return trim($newlinePosition === false ? $svg : substr($svg, $newlinePosition + 1));
    }

    private function purposeLabel(string $purpose): string
    {
        return match ($purpose) {
            self::PURPOSE_SETUP_EMAIL => 'Aktivasi OTP Email',
            self::PURPOSE_VERIFY => 'Verifikasi keamanan akun',
            default => 'Masuk ke aplikasi',
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function safeAudit(
        ?User $actor,
        string $action,
        User $subject,
        array $metadata,
        ?string $ipAddress = null,
    ): void {
        try {
            $this->activityLogger->log($actor, $action, $subject, $metadata, $ipAddress);
        } catch (Throwable) {
            // Audit logging must not block authentication or account security.
        }
    }
}
