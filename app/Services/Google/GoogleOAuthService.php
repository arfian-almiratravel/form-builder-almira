<?php

namespace App\Services\Google;

use App\Models\FormSheetIntegration;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Services\GoogleSheets\GoogleSheetsException;
use Carbon\CarbonInterface;
use Google\Client;
use Google\Service\Oauth2;
use Google\Service\Sheets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class GoogleOAuthService
{
    public function isConfigured(): bool
    {
        return $this->configString('services.google_oauth.client_id') !== null
            && $this->configString('services.google_oauth.client_secret') !== null
            && $this->configString('services.google_oauth.redirect_uri') !== null;
    }

    public function isPickerConfigured(): bool
    {
        return $this->configString('services.google_picker.api_key') !== null
            && $this->configString('services.google_picker.app_id') !== null;
    }

    /**
     * @return array{api_key: string, app_id: string}
     */
    public function pickerConfig(): array
    {
        $apiKey = $this->configString('services.google_picker.api_key');
        $appId = $this->configString('services.google_picker.app_id');

        if ($apiKey === null || $appId === null) {
            throw new GoogleSheetsException('Google Picker belum dikonfigurasi di server.');
        }

        return ['api_key' => $apiKey, 'app_id' => $appId];
    }

    public function authorizationUrl(string $state, string $codeChallenge): string
    {
        $client = $this->client();
        $client->setState($state);

        return $client->createAuthUrl(null, [
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @return array{
     *     token: array<string, mixed>,
     *     user: array{id: string, email: string, name: string|null, picture: string|null}
     * }
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        try {
            $client = $this->client();
            $token = $client->fetchAccessTokenWithAuthCode($code, $codeVerifier);
        } catch (Throwable $exception) {
            throw new GoogleSheetsException('Gagal masuk dengan Google. Coba lagi.', 0, $exception);
        }

        if (isset($token['error']) || ! isset($token['access_token']) || ! is_string($token['access_token'])) {
            throw new GoogleSheetsException('Gagal masuk dengan Google. Coba lagi.');
        }

        try {
            $client->setAccessToken($token);
            $oauth2 = new Oauth2($client);
            $userinfo = $oauth2->userinfo->get();
        } catch (Throwable $exception) {
            throw new GoogleSheetsException('Gagal membaca profil akun Google. Coba lagi.', 0, $exception);
        }

        $googleUserId = (string) $userinfo->getId();
        $email = (string) $userinfo->getEmail();

        if ($googleUserId === '' || $email === '') {
            throw new GoogleSheetsException('Data akun Google tidak lengkap. Coba lagi.');
        }

        return [
            'token' => $token,
            'user' => [
                'id' => $googleUserId,
                'email' => $email,
                'name' => $userinfo->getName(),
                'picture' => $userinfo->getPicture(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $token
     * @param  array{id: string, email: string, name: string|null, picture: string|null}  $userinfo
     */
    public function storeAccount(User $user, array $token, array $userinfo): GoogleAccount
    {
        $accessToken = $token['access_token'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new GoogleSheetsException('Token Google tidak valid. Coba hubungkan ulang.');
        }

        $expiresIn = isset($token['expires_in']) && is_numeric($token['expires_in'])
            ? (int) $token['expires_in']
            : 3600;
        $refreshToken = isset($token['refresh_token']) && is_string($token['refresh_token']) && $token['refresh_token'] !== ''
            ? $token['refresh_token']
            : null;

        /** @var GoogleAccount $account */
        $account = GoogleAccount::query()->firstOrNew([
            'user_id' => $user->id,
            'google_user_id' => $userinfo['id'],
        ]);

        $account->fill([
            'email' => $userinfo['email'],
            'name' => $userinfo['name'],
            'avatar_url' => $userinfo['picture'],
            'access_token' => $accessToken,
            'token_expires_at' => Carbon::now('UTC')->addSeconds(max(60, $expiresIn)),
            'scopes' => is_string($token['scope'] ?? null) ? $token['scope'] : null,
            'needs_reconnect_at' => null,
            'last_used_at' => Carbon::now('UTC'),
        ]);

        if ($refreshToken !== null) {
            $account->refresh_token = $refreshToken;
        }

        $account->save();

        return $account->refresh();
    }

    public function validAccessToken(GoogleAccount $account): string
    {
        if ($account->needsReconnect()) {
            throw new GoogleSheetsException(
                "Akun Google {$account->email} perlu dihubungkan ulang. Buka halaman integrasi lalu klik Hubungkan Akun Google.",
            );
        }

        $accessToken = $account->access_token;
        $expiresAt = $account->token_expires_at;

        if (
            is_string($accessToken)
            && $accessToken !== ''
            && $expiresAt instanceof CarbonInterface
            && $expiresAt->gt(Carbon::now('UTC')->addSeconds(60))
        ) {
            return $accessToken;
        }

        if (! $account->hasRefreshToken()) {
            $this->markNeedsReconnect($account);

            throw new GoogleSheetsException(
                "Akun Google {$account->email} perlu dihubungkan ulang. Buka halaman integrasi lalu klik Hubungkan Akun Google.",
            );
        }

        $refreshToken = (string) $account->refresh_token;

        try {
            $client = $this->client();
            $client->setAccessToken([
                'access_token' => is_string($accessToken) ? $accessToken : '',
                'refresh_token' => $refreshToken,
                'expires_in' => 0,
                'created' => time() - 3600,
            ]);
            $token = $client->fetchAccessTokenWithRefreshToken($refreshToken);
        } catch (Throwable $exception) {
            $this->markNeedsReconnect($account);

            throw new GoogleSheetsException(
                "Akun Google {$account->email} perlu dihubungkan ulang. Buka halaman integrasi lalu klik Hubungkan Akun Google.",
                0,
                $exception,
            );
        }

        $newAccessToken = $token['access_token'] ?? null;

        if (isset($token['error']) || ! is_string($newAccessToken) || $newAccessToken === '') {
            $this->markNeedsReconnect($account);

            throw new GoogleSheetsException(
                "Akun Google {$account->email} perlu dihubungkan ulang. Buka halaman integrasi lalu klik Hubungkan Akun Google.",
            );
        }

        $expiresIn = isset($token['expires_in']) && is_numeric($token['expires_in'])
            ? (int) $token['expires_in']
            : 3600;
        $newRefreshToken = isset($token['refresh_token']) && is_string($token['refresh_token']) && $token['refresh_token'] !== ''
            ? $token['refresh_token']
            : $refreshToken;

        $account->forceFill([
            'access_token' => $newAccessToken,
            'refresh_token' => $newRefreshToken,
            'token_expires_at' => Carbon::now('UTC')->addSeconds(max(60, $expiresIn)),
            'needs_reconnect_at' => null,
            'last_used_at' => Carbon::now('UTC'),
        ])->save();

        return $newAccessToken;
    }

    public function disconnectAccount(GoogleAccount $account): void
    {
        $token = $account->refresh_token ?? $account->access_token;
        $email = $account->email;

        DB::transaction(function () use ($account, $email): void {
            $now = Carbon::now('UTC');

            FormSheetIntegration::query()
                ->where('google_account_id', $account->id)
                ->update([
                    'is_active' => false,
                    'last_error' => "Akun Google {$email} terputus. Hubungkan ulang akun Google lalu aktifkan kembali koneksi ini.",
                    'last_error_at' => $now,
                    'updated_at' => $now,
                ]);

            $account->delete();
        });

        if (is_string($token) && $token !== '') {
            try {
                $this->client()->revokeToken($token);
            } catch (Throwable) {
                // Revoking is best effort; the local account has already been disconnected.
            }
        }
    }

    private function markNeedsReconnect(GoogleAccount $account): void
    {
        $account->forceFill([
            'needs_reconnect_at' => Carbon::now('UTC'),
        ])->save();
    }

    private function client(): Client
    {
        $clientId = $this->configString('services.google_oauth.client_id');
        $clientSecret = $this->configString('services.google_oauth.client_secret');
        $redirectUri = $this->configString('services.google_oauth.redirect_uri');

        if ($clientId === null || $clientSecret === null || $redirectUri === null) {
            throw new GoogleSheetsException('OAuth Google belum dikonfigurasi di server.');
        }

        $client = new Client;
        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        $client->setRedirectUri($redirectUri);
        $client->setApplicationName((string) config('app.name', 'Form Builder Almira'));
        $client->setScopes([
            'openid',
            'email',
            'profile',
            Sheets::SPREADSHEETS,
            'https://www.googleapis.com/auth/drive.file',
        ]);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }

    private function configString(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
