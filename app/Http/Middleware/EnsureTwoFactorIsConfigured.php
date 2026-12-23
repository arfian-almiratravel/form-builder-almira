<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorIsConfigured
{
    public const REQUIRED_MESSAGE = 'Role Anda wajib menggunakan autentikasi dua langkah. Aktifkan sekarang.';

    /**
     * Pengguna dengan role wajib 2FA (Admin/Manager) yang belum mengaktifkan
     * 2FA diarahkan ke halaman Keamanan sampai aktivasi selesai.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->requiresTwoFactorSetup()) {
            return $next($request);
        }

        if ($request->routeIs(
            'logout',
            'security.edit',
            'settings.two-factor.*',
            'user-password.update',
            'password.confirm',
            'password.confirm.store',
            'password.confirmation',
        )) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => self::REQUIRED_MESSAGE,
                'setup_required' => true,
                'redirect' => route('security.edit'),
            ], 403);
        }

        return redirect()->route('security.edit')->with('info', self::REQUIRED_MESSAGE);
    }
}
