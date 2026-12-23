<?php

namespace App\Http\Controllers;

use App\Services\UserInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function show(Request $request, string $token, UserInvitationService $invitations): Response
    {
        $invitation = $invitations->findValid($token);

        if ($invitation === null) {
            return Inertia::render('auth/accept-invitation', [
                'valid' => false,
                'token' => '',
                'name' => null,
                'email' => null,
                'role_name' => null,
                'message' => UserInvitationService::INVALID_MESSAGE,
            ]);
        }

        $invitation->loadMissing('user.role');

        return Inertia::render('auth/accept-invitation', [
            'valid' => true,
            'token' => $token,
            'name' => $invitation->user->name,
            'email' => $invitation->user->email,
            'role_name' => $invitation->user->role->name ?? 'Pengguna',
            'message' => null,
        ]);
    }

    public function store(Request $request, string $token, UserInvitationService $invitations): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $invitations->accept($token, (string) $validated['password'], $request->ip());

        return redirect()
            ->route('login')
            ->with('success', 'Password berhasil dibuat. Silakan masuk dengan email '.$user->email.'.');
    }
}
