<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Services\Google\GoogleOAuthService;
use App\Services\GoogleSheets\GoogleSheetsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class GoogleOAuthController extends Controller
{
    public function __construct(private readonly GoogleOAuthService $oauth) {}

    public function connect(Request $request, Form $form): RedirectResponse
    {
        $editUrl = route('admin.forms.google-sheet.edit', ['form' => $form->slug]);

        if (! $this->oauth->isConfigured()) {
            return redirect()->to($editUrl)->with('error', 'OAuth Google belum dikonfigurasi di server.');
        }

        $state = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_oauth_verifier', $verifier);
        $request->session()->put('google_oauth_return', $editUrl);

        return redirect()->away($this->oauth->authorizationUrl($state, $challenge));
    }

    public function callback(Request $request): RedirectResponse
    {
        $user = $this->actor($request);
        $returnTo = $request->session()->pull('google_oauth_return');
        $fallback = route('admin.forms.index');
        $redirectUrl = is_string($returnTo) && str_starts_with($returnTo, url('/')) ? $returnTo : $fallback;

        $storedState = $request->session()->pull('google_oauth_state');
        $verifier = $request->session()->pull('google_oauth_verifier');

        if ($request->query('error') !== null) {
            return redirect()->to($redirectUrl)->with('error', 'Izin Google dibatalkan atau gagal.');
        }

        $state = $request->query('state');
        $code = $request->query('code');

        if (
            ! is_string($storedState)
            || $storedState === ''
            || ! is_string($state)
            || ! hash_equals($storedState, $state)
            || ! is_string($code)
            || $code === ''
        ) {
            return redirect()->to($redirectUrl)->with('error', 'Sesi OAuth Google tidak valid. Coba hubungkan ulang akun Google.');
        }

        try {
            $result = $this->oauth->exchangeCode($code, is_string($verifier) ? $verifier : null);
            $account = $this->oauth->storeAccount($user, $result['token'], $result['user']);
        } catch (Throwable $exception) {
            return redirect()->to($redirectUrl)->with('error', $this->safeMessage($exception));
        }

        return redirect()->to($redirectUrl)->with('success', "Akun Google {$account->email} terhubung.");
    }

    public function disconnect(Request $request, GoogleAccount $account): RedirectResponse
    {
        $user = $this->actor($request);

        if ($account->user_id !== $user->id) {
            abort(403);
        }

        $email = $account->email;
        $this->oauth->disconnectAccount($account);

        return redirect()
            ->back()
            ->with('success', "Akun Google {$email} diputuskan.");
    }

    private function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof GoogleSheetsException) {
            return $exception->getMessage();
        }

        return 'Gagal menghubungkan akun Google. Coba lagi beberapa saat.';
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
