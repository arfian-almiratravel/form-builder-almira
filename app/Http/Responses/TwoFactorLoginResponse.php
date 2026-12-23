<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;
use Throwable;

class TwoFactorLoginResponse implements LoginResponse
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function toResponse($request): JsonResponse|RedirectResponse
    {
        /** @var Request $request */
        $user = $request->user();

        if (! $user instanceof User) {
            return $request->wantsJson()
                ? response()->json(['two_factor' => false])
                : redirect()->intended(Fortify::redirects('login'));
        }

        if ($user->hasEnabledTwoFactor()) {
            $method = $user->two_factor_method;
            $remember = $request->boolean('remember');

            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->put('two_factor_pending', [
                    'user_id' => $user->id,
                    'remember' => $remember,
                    'expires_at' => now()->addMinutes(10)->timestamp,
                ]);
            }

            if ($method === TwoFactorService::METHOD_EMAIL) {
                try {
                    $this->twoFactor->sendEmailCode($user, TwoFactorService::PURPOSE_LOGIN, null, false);
                } catch (Throwable) {
                    // The challenge page akan mencoba mengirim ulang kode.
                }
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'two_factor' => true,
                    'method' => $method,
                    'redirect' => route('two-factor.challenge'),
                ]);
            }

            return redirect()->route('two-factor.challenge');
        }

        if ($user->requiresTwoFactorSetup()) {
            $message = 'Role Anda wajib menggunakan autentikasi dua langkah. Aktifkan sekarang.';

            if ($request->wantsJson()) {
                return response()->json([
                    'two_factor' => false,
                    'setup_required' => true,
                    'message' => $message,
                    'redirect' => route('security.edit'),
                ]);
            }

            return redirect()->route('security.edit')->with('info', $message);
        }

        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        return redirect()->intended(Fortify::redirects('login'));
    }
}
