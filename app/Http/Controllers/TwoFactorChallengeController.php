<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TwoFactorChallengeController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('forms.index');
        }

        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()
                ->route('login')
                ->with('error', 'Sesi verifikasi dua langkah telah berakhir. Silakan masuk kembali.');
        }

        if ($user->two_factor_method === TwoFactorService::METHOD_EMAIL && ! $this->twoFactor->hasValidEmailCode($user)) {
            try {
                $this->twoFactor->sendEmailCode($user, TwoFactorService::PURPOSE_LOGIN, null, false);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                if (is_string($message)) {
                    $request->session()->flash('error', $message);
                }
            } catch (Throwable) {
                $request->session()->flash('error', 'Gagal mengirim kode ke email. Gunakan recovery code atau coba kirim ulang.');
            }
        }

        $user->refresh();

        return Inertia::render('auth/two-factor-challenge', [
            'method' => $user->two_factor_method,
            'method_label' => $this->twoFactor->methodLabel($user->two_factor_method),
            'masked_email' => $this->twoFactor->maskEmail($user->email),
            'resend_after_seconds' => $this->twoFactor->resendAfterSeconds($user),
            'code_ttl_minutes' => TwoFactorService::CODE_TTL_MINUTES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64'],
        ]);

        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()
                ->route('login')
                ->with('error', 'Sesi verifikasi dua langkah telah berakhir. Silakan masuk kembali.');
        }

        if (! $this->twoFactor->verifyActiveFactor($user, (string) $validated['code'], $request->ip())) {
            throw ValidationException::withMessages([
                'code' => ['Kode verifikasi atau recovery code tidak valid.'],
            ]);
        }

        $pending = $request->session()->pull('two_factor_pending');
        $remember = is_array($pending) && ($pending['remember'] ?? false) === true;

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->intended(route('forms.index'));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()
                ->route('login')
                ->with('error', 'Sesi verifikasi dua langkah telah berakhir. Silakan masuk kembali.');
        }

        if ($user->two_factor_method !== TwoFactorService::METHOD_EMAIL) {
            throw ValidationException::withMessages([
                'code' => ['Metode aktif Anda tidak menggunakan kode email.'],
            ]);
        }

        $this->twoFactor->sendEmailCode($user, TwoFactorService::PURPOSE_LOGIN, null, true);

        return redirect()
            ->route('two-factor.challenge')
            ->with('success', 'Kode verifikasi baru telah dikirim ke email Anda.');
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor_pending');

        if (! is_array($pending)) {
            return null;
        }

        $userId = $pending['user_id'] ?? null;
        $expiresAt = $pending['expires_at'] ?? null;

        if (! is_int($userId) || ! is_int($expiresAt) || $expiresAt < now()->timestamp) {
            $request->session()->forget('two_factor_pending');

            return null;
        }

        $user = User::query()->find($userId);

        if ($user === null || ! $user->is_active || ! $user->hasEnabledTwoFactor()) {
            $request->session()->forget('two_factor_pending');

            return null;
        }

        return $user;
    }
}
