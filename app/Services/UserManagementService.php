<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserManagementService
{
    public const SELF_DEACTIVATE_MESSAGE = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';

    public const SELF_DEMOTE_MESSAGE = 'Anda tidak dapat menurunkan role akun Anda sendiri.';

    public const LAST_ADMIN_DEACTIVATE_MESSAGE = 'Tidak dapat menonaktifkan Admin aktif terakhir.';

    public const LAST_ADMIN_DEMOTE_MESSAGE = 'Tidak dapat menurunkan role Admin aktif terakhir.';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function create(
        User $actor,
        string $name,
        string $email,
        string $password,
        Role $role,
        bool $isActive,
        ?string $ipAddress = null,
    ): User {
        return DB::transaction(function () use ($actor, $name, $email, $password, $role, $isActive, $ipAddress): User {
            $user = User::query()->create([
                'name' => trim($name),
                'email' => Str::lower(trim($email)),
                'password' => $password,
                'role' => $role,
                'is_active' => $isActive,
            ]);

            $this->activityLogger->log(
                $actor,
                'user_created',
                $user,
                [
                    'user_id' => $user->id,
                    'role' => $role->value,
                    'is_active' => $isActive,
                ],
                $ipAddress,
            );

            return $user;
        });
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
        Role $role,
        bool $isActive,
        ?string $password = null,
        ?string $ipAddress = null,
    ): User {
        return DB::transaction(function () use ($target, $actor, $name, $email, $role, $isActive, $password, $ipAddress): User {
            $name = trim($name);
            $email = Str::lower(trim($email));

            // Lock all active admins first (deterministic id order) so two
            // concurrent demotions/deactivations cannot both observe another
            // active admin and leave no active Admin behind.
            $activeAdmins = User::query()
                ->where('role', Role::Admin->value)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            /** @var User $locked */
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            $wasActive = (bool) $locked->is_active;
            $wasRole = $locked->role;
            $wasActiveAdmin = $wasRole === Role::Admin && $wasActive;
            $willBeActiveAdmin = $role === Role::Admin && $isActive;

            $errors = [];

            if ($actor->id === $locked->id) {
                if (! $isActive) {
                    $errors['is_active'] = self::SELF_DEACTIVATE_MESSAGE;
                }

                if ($role !== Role::Admin) {
                    $errors['role'] = self::SELF_DEMOTE_MESSAGE;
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

                    if ($role !== Role::Admin && ! isset($errors['role'])) {
                        $errors['role'] = self::LAST_ADMIN_DEMOTE_MESSAGE;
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

            if ($locked->role !== $role) {
                $locked->role = $role;
                $changed[] = 'role';
            }

            if ($wasActive !== $isActive) {
                $locked->is_active = $isActive;
                $changed[] = 'is_active';
            }

            if ($password !== null && $password !== '') {
                $locked->password = $password;
                $changed[] = 'password';
            }

            if ($locked->isDirty()) {
                $locked->save();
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

            return $locked;
        });
    }
}
