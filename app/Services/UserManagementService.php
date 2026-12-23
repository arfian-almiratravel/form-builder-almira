<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserManagementService
{
    public const SELF_DEACTIVATE_MESSAGE = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';

    public const SELF_DEMOTE_MESSAGE = 'Anda tidak dapat mengubah role akun sendiri.';

    public const LAST_ADMIN_DEACTIVATE_MESSAGE = 'Tidak dapat menonaktifkan Admin aktif terakhir.';

    public const LAST_ADMIN_DEMOTE_MESSAGE = 'Tidak dapat menurunkan role Admin aktif terakhir.';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly UserInvitationService $invitations,
    ) {}

    public function create(
        User $actor,
        string $name,
        string $email,
        int $roleId,
        bool $isActive,
        ?string $ipAddress = null,
    ): User {
        $role = Role::query()->find($roleId);

        if ($role === null) {
            throw ValidationException::withMessages([
                'role_id' => ['Role tidak ditemukan.'],
            ]);
        }

        $result = DB::transaction(function () use ($actor, $name, $email, $role, $isActive, $ipAddress): array {
            $user = User::query()->create([
                'name' => trim($name),
                'email' => Str::lower(trim($email)),
                'password' => Str::password(32),
                'role_id' => $role->id,
                'password_set_at' => null,
                'is_active' => $isActive,
            ]);

            $invitation = null;
            $token = null;

            if ($isActive) {
                $created = $this->invitations->createInvitation($user, $actor);
                $invitation = $created['invitation'];
                $token = $created['token'];
            }

            $this->activityLogger->log(
                $actor,
                'user_created',
                $user,
                [
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'role' => $role->slug,
                    'is_active' => $isActive,
                    'invited' => $invitation !== null,
                ],
                $ipAddress,
            );

            return [
                'user' => $user,
                'invitation' => $invitation,
                'token' => $token,
            ];
        });

        /** @var User $user */
        $user = $result['user'];
        /** @var UserInvitation|null $invitation */
        $invitation = $result['invitation'];
        /** @var string|null $token */
        $token = $result['token'];

        if ($invitation !== null && $token !== null) {
            $this->invitations->sendInvitation(
                $user,
                $invitation,
                $token,
                $actor,
                'user_invitation_sent',
                $ipAddress,
            );
        }

        return $user->refresh();
    }

    /**
     * Update a managed user with transactional self/last-active-admin guards.
     *
     * @throws ValidationException
     */
    public function update(
        User $target,
        User $actor,
        string $name,
        string $email,
        int $roleId,
        bool $isActive,
        ?string $ipAddress = null,
    ): User {
        $role = Role::query()->find($roleId);

        if ($role === null) {
            throw ValidationException::withMessages([
                'role_id' => ['Role tidak ditemukan.'],
            ]);
        }

        $adminRoleId = (int) Role::query()->where('slug', Role::SLUG_ADMIN)->value('id');

        $result = DB::transaction(function () use (
            $target,
            $actor,
            $name,
            $email,
            $role,
            $isActive,
            $adminRoleId,
            $ipAddress,
        ): array {
            $name = trim($name);
            $email = Str::lower(trim($email));

            // Lock all active admins first (deterministic id order) so two
            // concurrent demotions/deactivations cannot both observe another
            // active admin and leave no active Admin behind.
            $activeAdmins = User::query()
                ->where('role_id', $adminRoleId)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            /** @var User $locked */
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            $wasActive = (bool) $locked->is_active;
            $wasRoleId = $locked->role_id;
            $wasEmail = $locked->email;
            $wasActiveAdmin = $wasRoleId === $adminRoleId && $wasActive;
            $willBeActiveAdmin = $role->id === $adminRoleId && $isActive;

            $errors = [];

            if ($actor->id === $locked->id) {
                if (! $isActive) {
                    $errors['is_active'] = self::SELF_DEACTIVATE_MESSAGE;
                }

                if ($role->id !== $wasRoleId) {
                    $errors['role_id'] = self::SELF_DEMOTE_MESSAGE;
                }
            }

            if ($wasActiveAdmin && ! $willBeActiveAdmin) {
                $otherActiveAdmins = $activeAdmins
                    ->filter(static fn (User $admin): bool => $admin->id !== $locked->id)
                    ->count();

                if ($otherActiveAdmins === 0) {
                    if (! $isActive && ! isset($errors['is_active'])) {
                        $errors['is_active'] = self::LAST_ADMIN_DEACTIVATE_MESSAGE;
                    }

                    if ($role->id !== $adminRoleId && ! isset($errors['role_id'])) {
                        $errors['role_id'] = self::LAST_ADMIN_DEMOTE_MESSAGE;
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $changed = [];

            if ($locked->name !== $name) {
                $locked->name = $name;
                $changed[] = 'name';
            }

            if ($locked->email !== $email) {
                $locked->email = $email;
                $changed[] = 'email';
            }

            $roleChanged = $locked->role_id !== $role->id;

            if ($roleChanged) {
                $locked->role_id = $role->id;
                $changed[] = 'role';
            }

            $activeChanged = $wasActive !== $isActive;

            if ($activeChanged) {
                $locked->is_active = $isActive;
                $changed[] = 'is_active';
            }

            if ($locked->isDirty()) {
                $locked->save();
            }

            $emailChanged = $wasEmail !== $email;
            $needsInvitation = false;
            $invitationAction = 'user_invitation_sent';
            $cancelledInvitations = false;

            if (! $locked->hasSetPassword()) {
                if (! $isActive) {
                    $cancelledInvitations = UserInvitation::query()
                        ->where('user_id', $locked->id)
                        ->whereNull('accepted_at')
                        ->delete() > 0;
                } elseif (! $wasActive || $emailChanged || $roleChanged) {
                    $needsInvitation = true;
                    $invitationAction = $wasActive ? 'user_invitation_resent' : 'user_invitation_sent';
                }
            }

            $invitation = null;
            $token = null;

            if ($needsInvitation) {
                $created = $this->invitations->createInvitation($locked, $actor);
                $invitation = $created['invitation'];
                $token = $created['token'];
            }

            $this->activityLogger->log(
                $actor,
                'user_updated',
                $locked,
                [
                    'user_id' => $locked->id,
                    'changed_fields' => $changed,
                ],
                $ipAddress,
            );

            if ($wasActive && ! $isActive) {
                $this->activityLogger->log(
                    $actor,
                    'user_deactivated',
                    $locked,
                    [
                        'user_id' => $locked->id,
                    ],
                    $ipAddress,
                );
            }

            if ($cancelledInvitations) {
                $this->activityLogger->log(
                    $actor,
                    'user_invitation_cancelled',
                    $locked,
                    [
                        'user_id' => $locked->id,
                    ],
                    $ipAddress,
                );
            }

            return [
                'user' => $locked,
                'invitation' => $invitation,
                'token' => $token,
                'invitation_action' => $invitationAction,
            ];
        });

        /** @var User $user */
        $user = $result['user'];
        /** @var UserInvitation|null $invitation */
        $invitation = $result['invitation'];
        /** @var string|null $token */
        $token = $result['token'];
        /** @var string $invitationAction */
        $invitationAction = $result['invitation_action'];

        if ($invitation !== null && $token !== null) {
            $this->invitations->sendInvitation(
                $user,
                $invitation,
                $token,
                $actor,
                $invitationAction,
                $ipAddress,
            );
        }

        return $user->refresh();
    }
}
