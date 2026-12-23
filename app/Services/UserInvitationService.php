<?php

namespace App\Services;

use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Iso8601;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UserInvitationService
{
    public const EXPIRES_HOURS = 72;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INVITED = 'invited';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_NOT_INVITED = 'not_invited';

    public const INVALID_MESSAGE = 'Tautan undangan tidak valid atau sudah kedaluwarsa. Minta Admin mengirim ulang undangan.';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * @return array{invitation: UserInvitation, token: string}
     */
    public function createInvitation(User $user, ?User $actor = null): array
    {
        UserInvitation::query()
            ->where('user_id', $user->id)
            ->whereNull('accepted_at')
            ->delete();

        $token = Str::random(64);

        /** @var UserInvitation $invitation */
        $invitation = UserInvitation::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => Carbon::now('UTC')->addHours(self::EXPIRES_HOURS),
            'accepted_at' => null,
            'created_by' => $actor?->id,
        ]);

        return ['invitation' => $invitation, 'token' => $token];
    }

    public function sendInvitation(
        User $user,
        UserInvitation $invitation,
        string $token,
        ?User $actor = null,
        string $action = 'user_invitation_sent',
        ?string $ipAddress = null,
    ): bool {
        $user->loadMissing('role');
        $url = route('invitation.accept', ['token' => $token]);
        $expiresAt = $invitation->expires_at
            ->copy()
            ->timezone('Asia/Jakarta')
            ->format('d-m-Y H:i').' WIB';

        try {
            Mail::to($user->email)->queue(new UserInvitationMail(
                userName: $user->name,
                roleName: $user->role->name ?? 'Pengguna',
                invitationUrl: $url,
                expiresAt: $expiresAt,
            ));
        } catch (Throwable $exception) {
            Log::warning('User invitation email failed to queue.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);

            $this->safeLog($actor, 'user_invitation_email_failed', $user, [
                'user_id' => $user->id,
            ], $ipAddress);

            return false;
        }

        $this->safeLog($actor, $action, $user, [
            'user_id' => $user->id,
            'invitation_expires_at' => Iso8601::utc($invitation->expires_at),
        ], $ipAddress);

        return true;
    }

    public function resendInvitation(User $user, User $actor, ?string $ipAddress = null): bool
    {
        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'invitation' => ['Aktifkan akun terlebih dahulu sebelum mengirim undangan.'],
            ]);
        }

        if ($user->hasSetPassword()) {
            throw ValidationException::withMessages([
                'invitation' => ['Pengguna sudah menentukan password. Gunakan fitur lupa password bila perlu.'],
            ]);
        }

        $created = $this->createInvitation($user, $actor);

        return $this->sendInvitation(
            $user,
            $created['invitation'],
            $created['token'],
            $actor,
            'user_invitation_resent',
            $ipAddress,
        );
    }

    public function findValid(string $token): ?UserInvitation
    {
        if (preg_match('/^[A-Za-z0-9]{40,128}$/', $token) !== 1) {
            return null;
        }

        /** @var UserInvitation|null $invitation */
        $invitation = UserInvitation::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->where('expires_at', '>', Carbon::now('UTC'))
            ->first();

        if ($invitation === null || ! $invitation->user->is_active) {
            return null;
        }

        return $invitation;
    }

    /**
     * @throws ValidationException
     */
    public function accept(string $token, string $password, ?string $ipAddress = null): User
    {
        if (preg_match('/^[A-Za-z0-9]{40,128}$/', $token) !== 1) {
            throw ValidationException::withMessages(['password' => [self::INVALID_MESSAGE]]);
        }

        return DB::transaction(function () use ($token, $password, $ipAddress): User {
            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('accepted_at')
                ->lockForUpdate()
                ->first();

            if ($invitation === null || $invitation->expires_at->isPast()) {
                throw ValidationException::withMessages(['password' => [self::INVALID_MESSAGE]]);
            }

            /** @var User|null $user */
            $user = User::query()->lockForUpdate()->find($invitation->user_id);

            if ($user === null || ! $user->is_active || $user->hasSetPassword()) {
                throw ValidationException::withMessages(['password' => [self::INVALID_MESSAGE]]);
            }

            $now = Carbon::now('UTC');

            $user->forceFill([
                'password' => $password,
                'password_set_at' => $now,
                'email_verified_at' => $user->email_verified_at ?? $now,
            ])->save();

            $invitation->forceFill(['accepted_at' => $now])->save();

            $this->activityLogger->log(
                $user,
                'user_invitation_accepted',
                $user,
                ['user_id' => $user->id],
                $ipAddress,
            );

            return $user;
        });
    }

    public function statusFor(User $user): string
    {
        if ($user->hasSetPassword()) {
            return self::STATUS_ACTIVE;
        }

        $latest = UserInvitation::query()
            ->where('user_id', $user->id)
            ->whereNull('accepted_at')
            ->orderByDesc('id')
            ->first();

        if ($latest === null) {
            return self::STATUS_NOT_INVITED;
        }

        return $latest->expires_at->isPast() ? self::STATUS_EXPIRED : self::STATUS_INVITED;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function safeLog(
        ?User $actor,
        string $action,
        User $subject,
        array $metadata,
        ?string $ipAddress,
    ): void {
        try {
            $this->activityLogger->log($actor, $action, $subject, $metadata, $ipAddress);
        } catch (Throwable) {
            // Audit logging must not fail the invitation flow.
        }
    }
}
