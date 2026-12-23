<?php

namespace Tests\Feature\T04;

use App\Models\FormSheetIntegration;
use App\Models\GoogleAccount;
use App\Models\Submission;
use App\Models\User;
use App\Services\Google\GoogleOAuthService;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheets\GoogleSheetsGateway;
use App\Services\GoogleSheetSyncService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeGoogleSheetsGateway;

class GoogleOAuthIntegrationTest extends T04TestCase
{
    private const SPREADSHEET_ID = '1AbCdEfGhIjKlMnOpQrStUvWxYz1234567890';

    private FakeGoogleSheetsGateway $sheets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sheets = new FakeGoogleSheetsGateway;
        $this->app->instance(GoogleSheetsGateway::class, $this->sheets);
    }

    private function configureGoogle(): void
    {
        config([
            'services.google_oauth.client_id' => 'test-client-id.apps.googleusercontent.com',
            'services.google_oauth.client_secret' => 'test-client-secret',
            'services.google_oauth.redirect_uri' => 'https://daftar.almiratravel.co.id/admin/integrations/google/callback',
            'services.google_picker.api_key' => 'test-picker-key',
            'services.google_picker.app_id' => '59186794490',
        ]);
    }

    private function createGoogleAccount(User $user, array $overrides = []): GoogleAccount
    {
        return GoogleAccount::query()->create(array_merge([
            'user_id' => $user->id,
            'google_user_id' => 'google-user-'.$user->id,
            'email' => 'admin-google@almiratravel.com',
            'name' => 'Admin Google',
            'access_token' => 'access-token-123',
            'refresh_token' => 'refresh-token-123',
            'token_expires_at' => Carbon::now('UTC')->addHour(),
            'scopes' => 'openid email profile https://www.googleapis.com/auth/spreadsheets https://www.googleapis.com/auth/drive.file',
            'last_used_at' => Carbon::now('UTC'),
        ], $overrides));
    }

    public function test_admin_can_connect_google_account_via_oauth_and_disconnect(): void
    {
        $this->configureGoogle();

        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form OAuth Sheet');

        $pageUrl = "/admin/forms/{$form->slug}/integrations/google-sheets";
        $connectUrl = "/admin/forms/{$form->slug}/integrations/google/connect";

        $this->get($connectUrl)->assertRedirect(route('login'));
        $this->actingAs($cs)->get($connectUrl)->assertForbidden();
        $this->actingAs($cs)->get('/admin/integrations/google/callback?state=x&code=y')->assertForbidden();

        $response = $this->actingAs($admin)->get($connectUrl);
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com', $location);
        $this->assertStringContainsString('client_id=test-client-id.apps.googleusercontent.com', $location);
        $this->assertStringContainsString('code_challenge=', $location);
        $this->assertStringContainsString('code_challenge_method=S256', $location);
        $this->assertStringContainsString('state=', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/drive.file'), $location);
        $this->assertSame(40, strlen((string) session('google_oauth_state')));
        $this->assertSame(64, strlen((string) session('google_oauth_verifier')));
        $this->assertSame(url($pageUrl), session('google_oauth_return'));

        // Callback valid menukar code dan menyimpan token terenkripsi.
        $this->app->instance(GoogleOAuthService::class, new class extends GoogleOAuthService
        {
            /**
             * @return array{
             *     token: array<string, mixed>,
             *     user: array{id: string, email: string, name: string|null, picture: string|null}
             * }
             */
            public function exchangeCode(string $code, ?string $codeVerifier = null): array
            {
                return [
                    'token' => [
                        'access_token' => 'access-123',
                        'refresh_token' => 'refresh-123',
                        'expires_in' => 3600,
                        'scope' => 'openid email profile https://www.googleapis.com/auth/spreadsheets https://www.googleapis.com/auth/drive.file',
                    ],
                    'user' => [
                        'id' => 'google-user-123',
                        'email' => 'admin@almiratravel.com',
                        'name' => 'Admin Almira',
                        'picture' => 'https://example.com/avatar.png',
                    ],
                ];
            }
        });

        // Callback dengan state salah ditolak.
        $this->actingAs($admin)
            ->withSession([
                'google_oauth_state' => 'expected-state',
                'google_oauth_verifier' => 'verifier',
                'google_oauth_return' => url($pageUrl),
            ])
            ->get('/admin/integrations/google/callback?state=wrong-state&code=code-123')
            ->assertRedirect(url($pageUrl))
            ->assertSessionHas('error');
        $this->assertSame(0, GoogleAccount::query()->count());

        $this->actingAs($admin)
            ->withSession([
                'google_oauth_state' => 'valid-state',
                'google_oauth_verifier' => 'verifier',
                'google_oauth_return' => url($pageUrl),
            ])
            ->get('/admin/integrations/google/callback?state=valid-state&code=code-123')
            ->assertRedirect(url($pageUrl))
            ->assertSessionHas('success', 'Akun Google admin@almiratravel.com terhubung.');

        $account = GoogleAccount::query()->firstOrFail();
        $this->assertSame($admin->id, $account->user_id);
        $this->assertSame('google-user-123', $account->google_user_id);
        $this->assertSame('admin@almiratravel.com', $account->email);
        $this->assertSame('access-123', $account->access_token);
        $this->assertSame('refresh-123', $account->refresh_token);
        $this->assertNull($account->needs_reconnect_at);

        // Token terenkripsi di database (bukan plaintext).
        $rawAccess = (string) DB::table('google_accounts')->where('id', $account->id)->value('access_token');
        $this->assertNotSame('access-123', $rawAccess);
        $this->assertNotSame('refresh-123', (string) DB::table('google_accounts')->where('id', $account->id)->value('refresh_token'));

        // Halaman integrasi memuat akun Google + konfigurasi OAuth/Picker.
        $this->actingAs($admin)
            ->get($pageUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/forms/google-sheet')
                ->where('oauthConfigured', true)
                ->where('pickerConfigured', true)
                ->has('googleAccounts', 1)
                ->where('googleAccounts.0.email', 'admin@almiratravel.com')
                ->where('googleAccounts.0.can_disconnect', true)
            );

        // Putuskan akun: akun terhapus, koneksi OAuth yang memakainya dinonaktifkan.
        $integration = FormSheetIntegration::query()->create([
            'form_id' => $form->id,
            'name' => 'OAuth Connection',
            'auth_type' => FormSheetIntegration::AUTH_OAUTH,
            'google_account_id' => $account->id,
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => 'Submission',
            'is_active' => true,
            'export_existing' => false,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        $this->actingAs($cs)
            ->delete("/admin/integrations/google/accounts/{$account->id}")
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete("/admin/integrations/google/accounts/{$account->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('google_accounts', ['id' => $account->id]);
        $integration->refresh();
        $this->assertFalse($integration->is_active);
        $this->assertNull($integration->google_account_id);
        $this->assertStringContainsString('terputus', (string) $integration->last_error);
    }

    public function test_oauth_service_refreshes_token_metadata_and_handles_expired_account(): void
    {
        $this->configureGoogle();
        $admin = User::factory()->admin()->create();
        $service = app(GoogleOAuthService::class);

        $account = $service->storeAccount($admin, [
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'expires_in' => 3600,
        ], [
            'id' => 'google-user-1',
            'email' => 'admin@almiratravel.com',
            'name' => 'Admin',
            'picture' => null,
        ]);

        $this->assertSame('access-1', $account->access_token);
        $this->assertSame('refresh-1', $account->refresh_token);

        // Re-consent tanpa refresh_token baru tetap mempertahankan refresh token lama.
        $same = $service->storeAccount($admin, [
            'access_token' => 'access-2',
            'expires_in' => 3600,
        ], [
            'id' => 'google-user-1',
            'email' => 'admin@almiratravel.com',
            'name' => 'Admin',
            'picture' => null,
        ]);

        $this->assertSame($account->id, $same->id);
        $this->assertSame('access-2', $same->access_token);
        $this->assertSame('refresh-1', $same->refresh_token);

        // Token kedaluwarsa tanpa refresh token -> perlu hubungkan ulang.
        $expired = $this->createGoogleAccount($admin, [
            'google_user_id' => 'google-user-expired',
            'email' => 'expired@almiratravel.com',
            'access_token' => 'old-access',
            'refresh_token' => null,
            'token_expires_at' => Carbon::now('UTC')->subMinute(),
        ]);

        try {
            $service->validAccessToken($expired);
            $this->fail('Token kedaluwarsa tanpa refresh token seharusnya gagal.');
        } catch (GoogleSheetsException $exception) {
            $this->assertStringContainsString('perlu dihubungkan ulang', $exception->getMessage());
        }

        $this->assertNotNull($expired->fresh()->needs_reconnect_at);
    }

    public function test_picker_endpoints_use_connected_google_account(): void
    {
        $this->configureGoogle();

        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $account = $this->createGoogleAccount($admin);
        $this->sheets->seedSpreadsheet(self::SPREADSHEET_ID);
        $this->sheets->seedSheet(self::SPREADSHEET_ID, 'Sheet1', []);
        $this->sheets->seedSheet(self::SPREADSHEET_ID, 'Submission', []);

        $this->actingAs($cs)
            ->postJson("/admin/integrations/google/accounts/{$account->id}/picker-token")
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson("/admin/integrations/google/accounts/{$account->id}/picker-token")
            ->assertOk()
            ->assertJsonPath('data.access_token', 'access-token-123')
            ->assertJsonPath('data.api_key', 'test-picker-key')
            ->assertJsonPath('data.app_id', '59186794490');

        $this->actingAs($admin)
            ->getJson("/admin/integrations/google/accounts/{$account->id}/spreadsheets/".self::SPREADSHEET_ID.'/sheets')
            ->assertOk()
            ->assertJsonPath('data.sheets.0.title', 'Sheet1')
            ->assertJsonPath('data.sheets.1.title', 'Submission');
        $this->assertSame($account->id, $this->sheets->lastAccountId);

        $created = $this->actingAs($admin)
            ->postJson("/admin/integrations/google/accounts/{$account->id}/spreadsheets", [
                'title' => 'Spreadsheet Baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.sheets.0.title', 'Sheet1');
        $createdId = (string) $created->json('data.spreadsheet_id');
        $this->assertStringStartsWith('https://docs.google.com/spreadsheets/d/', (string) $created->json('data.spreadsheet_url'));
        $this->assertArrayHasKey($createdId, $this->sheets->spreadsheets);

        $this->actingAs($admin)
            ->getJson("/admin/integrations/google/accounts/{$account->id}/spreadsheets/invalid/sheets")
            ->assertStatus(422);
    }

    public function test_oauth_connection_uses_google_account_and_syncs_rows(): void
    {
        $this->configureGoogle();

        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS OAuth']);
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form OAuth Sync');
        $account = $this->createGoogleAccount($admin);
        $this->sheets->seedSpreadsheet(self::SPREADSHEET_ID);

        $pageUrl = "/admin/forms/{$form->slug}/integrations/google-sheets";

        // OAuth tanpa akun Google ditolak validasi.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Tanpa Akun',
                'auth_type' => 'oauth',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => false,
                'export_existing' => false,
            ])
            ->assertSessionHasErrors('google_account_id');

        // Akun milik CS ditolak.
        $csAccount = $this->createGoogleAccount($cs, [
            'google_user_id' => 'google-user-cs',
            'email' => 'cs@almiratravel.com',
        ]);
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Akun CS',
                'auth_type' => 'oauth',
                'google_account_id' => $csAccount->id,
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => false,
                'export_existing' => false,
            ])
            ->assertSessionHasErrors('google_account_id');

        Queue::fake();
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'OAuth Utama',
                'auth_type' => 'oauth',
                'google_account_id' => $account->id,
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => true,
                'export_existing' => false,
            ])
            ->assertSessionHasNoErrors();

        $integration = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->where('name', 'OAuth Utama')
            ->firstOrFail();
        $this->assertSame(FormSheetIntegration::AUTH_OAUTH, $integration->auth_type);
        $this->assertSame($account->id, $integration->google_account_id);
        $this->assertTrue($integration->is_active);
        $this->assertSame($account->id, $this->sheets->lastAccountId);
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at', 'Nama',
        ], $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission')[0] ?? []);

        // Test koneksi memakai akun OAuth yang dipilih.
        $this->actingAs($admin)
            ->postJson("{$pageUrl}/test", [
                'auth_type' => 'oauth',
                'google_account_id' => $account->id,
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
            ])
            ->assertOk();
        $this->assertSame($account->id, $this->sheets->lastAccountId);

        // Sync submission memakai akun OAuth dan menulis baris.
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Budi OAuth']);
        app(GoogleSheetSyncService::class)->syncSubmissionForIntegration($integration->id, $submission->id);

        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertCount(2, $rows);
        $this->assertSame('Budi OAuth', $rows[1][7]);
        $this->assertSame($account->id, $this->sheets->lastAccountId);
        $this->assertDatabaseHas('form_sheet_sync_logs', [
            'form_sheet_integration_id' => $integration->id,
            'submission_id' => $submission->id,
            'status' => 'delivered',
        ]);
    }
}
