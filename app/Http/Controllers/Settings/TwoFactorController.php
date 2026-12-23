<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function setup(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        $needsCurrentFactor = $user->hasEnabledTwoFactor();

        $validated = $request->validate([
            'method' => ['required', 'string', Rule::in([
                TwoFactorService::METHOD_TOTP,
                TwoFactorService::METHOD_EMAIL,
            ])],
            'current_password' => [$needsCurrentFactor ? 'required' : 'nullable', 'string'],
            'current_code' => [$needsCurrentFactor ? 'required' : 'nullable', 'string', 'max:64'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi untuk mengganti metode 2FA.',
            'current_code.required' => 'Kode verifikasi saat ini wajib diisi untuk mengganti metode 2FA.',
        ]);

        /** @var string $method */
        $method = $validated['method'];

        if ($user->hasEnabledTwoFactor()) {
            if ($user->two_factor_method === $method) {
                throw ValidationException::withMessages([
                    'method' => ['Metode tersebut sudah aktif.'],
                ]);
            }

            $this->verifyCurrentFactor(
                $user,
                (string) $validated['current_password'],
                (string) $validated['current_code'],
                $request->ip(),
            );
        }

        if ($method === TwoFactorService::METHOD_TOTP) {
            return response()->json([
                'data' => $this->twoFactor->startTotpSetup($user),
            ]);
        }

        return response()->json([
            'data' => $this->twoFactor->startEmailSetup($user, $user),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $result = $this->twoFactor->confirmSetup($user, (string) $validated['code'], $request->ip());

        return response()->json([
            'data' => [
                'method' => $result['method'],
                'method_label' => $this->twoFactor->methodLabel($result['method']),
                'recovery_codes' => $result['recovery_codes'],
            ],
        ]);
    }

    public function cancelPending(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $this->twoFactor->cancelPendingSetup($user);

        return response()->json(['data' => ['cancelled' => true]]);
    }

    public function sendEmailCode(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        if ($user->two_factor_pending_method === TwoFactorService::METHOD_EMAIL) {
            $purpose = TwoFactorService::PURPOSE_SETUP_EMAIL;
        } elseif ($user->hasEnabledTwoFactor() && $user->two_factor_method === TwoFactorService::METHOD_EMAIL) {
            $purpose = TwoFactorService::PURPOSE_VERIFY;
        } else {
            throw ValidationException::withMessages([
                'code' => ['Metode OTP Email tidak sedang digunakan atau menunggu verifikasi.'],
            ]);
        }

        $this->twoFactor->sendEmailCode($user, $purpose, $user);

        return response()->json([
            'data' => [
                'masked_email' => $this->twoFactor->maskEmail($user->email),
                'resend_after_seconds' => $this->twoFactor->resendAfterSeconds($user),
                'message' => 'Kode verifikasi telah dikirim ke email Anda.',
            ],
        ]);
    }

    public function disable(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        if ($user->requiresTwoFactor()) {
            throw ValidationException::withMessages([
                'two_factor' => ['Role Anda wajib menggunakan autentikasi dua langkah.'],
            ]);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'code' => ['required', 'string', 'max:64'],
        ]);

        $this->verifyCurrentFactor(
            $user,
            (string) $validated['current_password'],
            (string) $validated['code'],
            $request->ip(),
        );

        $this->twoFactor->disableTwoFactor($user, $request->ip());

        return response()->json([
            'data' => [
                'enabled' => false,
                'message' => 'Autentikasi dua langkah dinonaktifkan.',
            ],
        ]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'code' => ['required', 'string', 'max:64'],
        ]);

        $this->verifyCurrentFactor(
            $user,
            (string) $validated['current_password'],
            (string) $validated['code'],
            $request->ip(),
        );

        $codes = $this->twoFactor->regenerateRecoveryCodes($user, $request->ip());

        return response()->json([
            'data' => [
                'recovery_codes' => $codes,
            ],
        ]);
    }

    private function verifyCurrentFactor(
        User $user,
        string $password,
        string $code,
        ?string $ipAddress,
    ): void {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password saat ini tidak sesuai.'],
            ]);
        }

        if (! $user->hasEnabledTwoFactor()) {
            throw ValidationException::withMessages([
                'code' => ['Autentikasi dua langkah belum aktif.'],
            ]);
        }

        if (! $this->twoFactor->verifyActiveFactor($user, $code, $ipAddress)) {
            throw ValidationException::withMessages([
                'code' => ['Kode verifikasi atau recovery code tidak valid.'],
            ]);
        }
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
