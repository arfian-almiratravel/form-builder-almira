<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TestFormSheetConnectionRequest;
use App\Http\Requests\Admin\UpdateFormSheetIntegrationRequest;
use App\Models\Form;
use App\Models\FormSheetIntegration;
use App\Models\User;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheetSyncService;
use App\Support\Iso8601;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class FormGoogleSheetController extends Controller
{
    public function __construct(private readonly GoogleSheetSyncService $service) {}

    public function edit(Form $form): Response
    {
        $integration = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->first();

        return Inertia::render('admin/forms/google-sheet', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
            ],
            'integration' => $integration !== null ? $this->integrationPayload($integration) : null,
            'credentialsConfigured' => $this->service->gatewayConfigured(),
        ]);
    }

    public function update(UpdateFormSheetIntegrationRequest $request, Form $form): RedirectResponse
    {
        $user = $this->actor($request);
        $validated = $request->validated();

        /** @var string $spreadsheetId */
        $spreadsheetId = $validated['spreadsheet_id'];
        /** @var string $sheetName */
        $sheetName = $validated['sheet_name'];
        $isActive = (bool) ($validated['is_active'] ?? false);

        /** @var FormSheetIntegration|null $existing */
        $existing = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->first();
        $configChanged = $existing === null
            || $existing->spreadsheet_id !== $spreadsheetId
            || $existing->sheet_name !== $sheetName;

        if ($isActive) {
            try {
                $this->service->testConnection($spreadsheetId, $sheetName, $form);
            } catch (Throwable $exception) {
                throw ValidationException::withMessages([
                    'spreadsheet_id' => [$this->safeMessage($exception)],
                ]);
            }
        }

        $integration = $existing ?? new FormSheetIntegration([
            'form_id' => $form->id,
            'created_by' => $user->id,
        ]);

        if ($configChanged) {
            $integration->fill([
                'spreadsheet_id' => $spreadsheetId,
                'sheet_name' => $sheetName,
                'is_active' => false,
                'sheet_id' => null,
                'field_columns' => null,
                'app_columns_count' => 0,
                'last_synced_at' => null,
                'sync_status' => FormSheetIntegration::STATUS_IDLE,
                'sync_total' => 0,
                'sync_processed' => 0,
                'sync_started_at' => null,
                'sync_finished_at' => null,
                'last_error' => null,
                'last_error_at' => null,
                'updated_by' => $user->id,
            ]);
        } else {
            $integration->fill([
                'spreadsheet_id' => $spreadsheetId,
                'sheet_name' => $sheetName,
                'updated_by' => $user->id,
            ]);

            if (! $isActive) {
                $integration->is_active = false;
            }
        }

        $integration->save();

        if ($isActive) {
            try {
                $integration = $this->service->syncHeader($form, $integration);
            } catch (Throwable $exception) {
                throw ValidationException::withMessages([
                    'spreadsheet_id' => [$this->safeMessage($exception)],
                ]);
            }

            $integration->forceFill(['is_active' => true])->save();
        }

        return redirect()
            ->back()
            ->with('success', 'Pengaturan integrasi Google Sheets disimpan.');
    }

    public function test(TestFormSheetConnectionRequest $request, Form $form): JsonResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->service->testConnection(
                (string) $validated['spreadsheet_id'],
                (string) $validated['sheet_name'],
                $form,
            );
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'spreadsheet_id' => [$this->safeMessage($exception)],
            ]);
        }

        return response()->json(['data' => $result]);
    }

    public function sync(Request $request, Form $form): RedirectResponse
    {
        /** @var FormSheetIntegration|null $integration */
        $integration = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->first();

        if ($integration === null || ! $integration->is_active) {
            return redirect()
                ->back()
                ->with('error', 'Aktifkan integrasi Google Sheets terlebih dahulu.');
        }

        if ($integration->isSyncing()) {
            return redirect()
                ->back()
                ->with('info', 'Sinkronisasi semua submission sedang berjalan.');
        }

        try {
            $this->service->startSyncAll($integration);
        } catch (Throwable $exception) {
            return redirect()
                ->back()
                ->with('error', $this->safeMessage($exception));
        }

        return redirect()
            ->back()
            ->with('success', 'Sinkronisasi semua submission dijadwalkan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function integrationPayload(FormSheetIntegration $integration): array
    {
        return [
            'id' => $integration->id,
            'spreadsheet_id' => $integration->spreadsheet_id,
            'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/'.$integration->spreadsheet_id.'/edit',
            'sheet_name' => $integration->sheet_name,
            'is_active' => $integration->is_active,
            'app_columns_count' => $integration->app_columns_count,
            'last_synced_at' => Iso8601::utc($integration->last_synced_at),
            'sync_status' => $integration->sync_status,
            'sync_total' => $integration->sync_total,
            'sync_processed' => $integration->sync_processed,
            'sync_started_at' => Iso8601::utc($integration->sync_started_at),
            'sync_finished_at' => Iso8601::utc($integration->sync_finished_at),
            'last_error' => $integration->last_error,
            'last_error_at' => Iso8601::utc($integration->last_error_at),
            'updated_at' => Iso8601::utcRequired($integration->updated_at ?? Carbon::now('UTC')),
        ];
    }

    private function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof GoogleSheetsException) {
            return $exception->getMessage();
        }

        return 'Gagal menghubungi Google Sheets. Coba lagi beberapa saat.';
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
