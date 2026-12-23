<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GoogleAccount;
use App\Services\Google\GoogleOAuthService;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheets\GoogleSheetsGateway;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class GooglePickerController extends Controller
{
    public function __construct(
        private readonly GoogleOAuthService $oauth,
        private readonly GoogleSheetsGateway $gateway,
    ) {}

    public function token(GoogleAccount $account): JsonResponse
    {
        $this->ensureAccountOwnerIsAdmin($account);

        try {
            $accessToken = $this->oauth->validAccessToken($account);
            $picker = $this->oauth->pickerConfig();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'account' => [$this->safeMessage($exception)],
            ]);
        }

        return response()->json([
            'data' => [
                'access_token' => $accessToken,
                'api_key' => $picker['api_key'],
                'app_id' => $picker['app_id'],
            ],
        ]);
    }

    public function sheets(GoogleAccount $account, string $spreadsheetId): JsonResponse
    {
        $this->ensureAccountOwnerIsAdmin($account);

        if (preg_match('/^[a-zA-Z0-9_-]{20,}$/', $spreadsheetId) !== 1) {
            throw ValidationException::withMessages([
                'spreadsheet_id' => ['Link atau ID spreadsheet tidak valid.'],
            ]);
        }

        try {
            $sheets = $this->gateway->forAccount($account)->listSheets($spreadsheetId);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'spreadsheet_id' => [$this->safeMessage($exception)],
            ]);
        }

        return response()->json(['data' => ['sheets' => $sheets]]);
    }

    public function storeSpreadsheet(Request $request, GoogleAccount $account): JsonResponse
    {
        $this->ensureAccountOwnerIsAdmin($account);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
        ]);

        try {
            $result = $this->gateway->forAccount($account)->createSpreadsheet((string) $validated['title']);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'title' => [$this->safeMessage($exception)],
            ]);
        }

        return response()->json([
            'data' => [
                'spreadsheet_id' => $result['spreadsheet_id'],
                'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/'.$result['spreadsheet_id'].'/edit',
                'sheets' => $result['sheets'],
            ],
        ]);
    }

    private function ensureAccountOwnerIsAdmin(GoogleAccount $account): void
    {
        $account->loadMissing('user');

        if (
            ! $account->user->is_active
            || ! $account->user->hasPermission(PermissionCatalog::GOOGLE_SHEETS_MANAGE)
        ) {
            abort(404);
        }
    }

    private function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof GoogleSheetsException) {
            return $exception->getMessage();
        }

        return 'Gagal menghubungi Google. Coba lagi beberapa saat.';
    }
}
