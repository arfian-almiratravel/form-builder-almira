<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\Services\UserManagementService;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly UserManagementService $userService) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']);

        $payload = $users->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_active' => (bool) $user->is_active,
            'created_at' => Iso8601::utcRequired($user->created_at ?? Carbon::now('UTC')),
        ])->all();

        return Inertia::render('admin/users/index', [
            'users' => $payload,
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
            (string) $validated['password'],
            Role::from((string) $validated['role']),
            $isActive,
            $request->ip(),
        );

        return redirect()->back()->with('success', 'Pengguna dibuat.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $actor = $this->actor($request);
        $validated = $request->validated();

        $passwordValue = $validated['password'] ?? null;
        $password = is_string($passwordValue) && $passwordValue !== '' ? $passwordValue : null;

        $this->userService->update(
            $user,
            $actor,
            (string) $validated['name'],
            (string) $validated['email'],
            Role::from((string) $validated['role']),
            (bool) $validated['is_active'],
            $password,
            $request->ip(),
        );

        return redirect()->back()->with('success', 'Pengguna diperbarui.');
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
