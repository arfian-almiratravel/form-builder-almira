<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Services\UserInvitationService;
use App\Services\UserManagementService;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
        private readonly UserInvitationService $invitations,
        private readonly TwoFactorService $twoFactor,
    ) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->with([
                'role',
                'invitations' => static function ($query): void {
                    $query->whereNull('accepted_at')->orderByDesc('id');
                },
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $payload = $users->map(function (User $user): array {
            $role = $user->role;
            $pending = $user->invitations->first();
            $status = $this->invitations->statusFor($user);

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => [
                    'id' => $role->id,
                    'slug' => $role->slug,
                    'name' => $role->name,
                ],
                'is_active' => (bool) $user->is_active,
                'invitation_status' => $status,
                'invitation_expires_at' => $status === UserInvitationService::STATUS_INVITED && $pending !== null
                    ? Iso8601::utc($pending->expires_at)
                    : null,
                'can_resend_invitation' => ! $user->hasSetPassword() && $user->is_active,
                'two_factor_enabled' => $user->hasEnabledTwoFactor(),
                'two_factor_method' => $user->hasEnabledTwoFactor() ? $user->two_factor_method : null,
                'two_factor_required' => $user->requiresTwoFactor(),
                'created_at' => Iso8601::utcRequired($user->created_at ?? Carbon::now('UTC')),
            ];
        })->all();

        $roles = Role::query()
            ->orderByDesc('is_system')
            ->orderBy('id')
            ->get()
            ->map(static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'is_system' => $role->is_system,
            ])
            ->all();

        return Inertia::render('admin/users/index', [
            'users' => $payload,
            'roles' => $roles,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $actor = $this->actor($request);
        $validated = $request->validated();
        $isActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : true;

        $this->userService->create(
            $actor,
            (string) $validated['name'],
            (string) $validated['email'],
            (int) $validated['role_id'],
            $isActive,
            $request->ip(),
        );

        return redirect()->back()->with(
            'success',
            $isActive
                ? 'Pengguna dibuat. Email undangan dikirim.'
                : 'Pengguna dibuat. Akun nonaktif; aktifkan untuk mengirim undangan.',
        );
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $actor = $this->actor($request);
        $validated = $request->validated();

        $this->userService->update(
            $user,
            $actor,
            (string) $validated['name'],
            (string) $validated['email'],
            (int) $validated['role_id'],
            (bool) $validated['is_active'],
            $request->ip(),
        );

        return redirect()->back()->with('success', 'Pengguna diperbarui.');
    }

    public function resendInvitation(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $actor = $this->actor($request);

        try {
            $sent = $this->invitations->resendInvitation($user, $actor, $request->ip());
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            return redirect()->back()->with(
                'error',
                is_string($message) ? $message : 'Undangan tidak dapat dikirim.',
            );
        }

        return redirect()->back()->with(
            $sent ? 'success' : 'error',
            $sent
                ? 'Undangan dikirim ulang ke email pengguna.'
                : 'Undangan dibuat, tetapi email gagal dijadwalkan. Coba lagi.',
        );
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $actor = $this->actor($request);

        if ($actor->id === $user->id) {
            return redirect()->back()->with(
                'error',
                'Gunakan menu Keamanan untuk mengubah autentikasi dua langkah akun Anda sendiri.',
            );
        }

        $reset = $this->twoFactor->resetForUser($user, $actor, $request->ip());

        return redirect()->back()->with(
            $reset ? 'success' : 'info',
            $reset
                ? 'Autentikasi dua langkah pengguna berhasil direset.'
                : 'Pengguna belum mengaktifkan autentikasi dua langkah.',
        );
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
