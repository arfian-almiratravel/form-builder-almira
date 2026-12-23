<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFormSheetIntegrationRequest;
use App\Http\Requests\Admin\TestFormSheetConnectionRequest;
use App\Http\Requests\Admin\UpdateFormSheetIntegrationRequest;
use App\Jobs\SyncFormSheetSubmissionJob;
use App\Models\Form;
use App\Models\FormSheetIntegration;
use App\Models\FormSheetSyncLog;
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

    public function edit(Request $request, Form $form): Response
    {
        $integrations = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->orderBy('id')
            ->get();

        $requestedId = (int) $request->query('connection', 0);
        $selected = null;

        if ($requestedId > 0) {
            $selected = $integrations->firstWhere('id', $requestedId);
        }

        $selected ??= $integrations->first();

        $logs = [];

        if ($selected !== null) {
            $logs = FormSheetSyncLog::query()
                ->where('form_sheet_integration_id', $selected->id)
                ->with(['submission' => static function ($query): void {
                    $query->withTrashed()->with('creator');
                }])
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (FormSheetSyncLog $log): array => $this->logPayload($log))
                ->all();
        }

        return Inertia::render('admin/forms/google-sheet', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
            ],
            'integrations' => $integrations
                ->map(fn (FormSheetIntegration $integration): array => $this->integrationPayload($integration))
                ->all(),
            'selectedConnectionId' => $selected?->id,
            'logs' => $logs,
            'credentialsConfigured' => $this->service->gatewayConfigured(),
        ]);
    }

    public function store(StoreFormSheetIntegrationRequest $request, Form $form): RedirectResponse
    {
        $user = $this->actor($request);
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        /** @var string $spreadsheetId */
        $spreadsheetId = $validated['spreadsheet_id'];
        /** @var string $sheetName */
        $sheetName = $validated['sheet_name'];
        $isActive = (bool) ($validated['is_active'] ?? false);
        $exportExisting = (bool) ($validated['export_existing'] ?? true);

        $this->ensureUniqueConnection($form, null, $spreadsheetId, $sheetName);

        if ($isActive) {
            try {
                $this->service->testConnection($spreadsheetId, $sheetName, $form);
            } catch (Throwable $exception) {
                throw ValidationException::withMessages([
                    'spreadsheet_id' => [$this->safeMessage($exception)],
                ]);
            }
        }

        $integration = new FormSheetIntegration([
            'form_id' => $form->id,
            'name' => $name,
            'spreadsheet_id' => $spreadsheetId,
            'sheet_name' => $sheetName,
            'is_active' => false,
            'export_existing' => $exportExisting,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $integration->save();

        $backfillStarted = false;

        if ($isActive) {
            try {
                $integration = $this->service->syncHeader($form, $integration);
            } catch (Throwable $exception) {
                $integration->delete();

                throw ValidationException::withMessages([
                    'spreadsheet_id' => [$this->safeMessage($exception)],
                ]);
            }

            $integration->forceFill(['is_active' => true])->save();

            if ($exportExisting) {
                try {
                    $this->service->startSyncAll($integration);
                    $backfillStarted = true;
                } catch (Throwable $exception) {
                    return $this->redirectToConnection($form, $integration, 'Koneksi Google Sheets disimpan.', $this->safeMessage($exception));
                }
            }
        }

        return $this->redirectToConnection(
            $form,
            $integration,
            $backfillStarted
                ? 'Koneksi Google Sheets disimpan. Sinkronisasi submission lama dijadwalkan.'
                : 'Koneksi Google Sheets disimpan.',
        );
    }

    public function update(
        UpdateFormSheetIntegrationRequest $request,
        Form $form,
        FormSheetIntegration $integration,
    ): RedirectResponse {
        $this->ensureBelongs($form, $integration);

        $user = $this->actor($request);
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        /** @var string $spreadsheetId */
        $spreadsheetId = $validated['spreadsheet_id'];
        /** @var string $sheetName */
        $sheetName = $validated['sheet_name'];
        $isActive = (bool) ($validated['is_active'] ?? false);
        $exportExisting = (bool) ($validated['export_existing'] ?? true);

        $this->ensureUniqueConnection($form, $integration->id, $spreadsheetId, $sheetName);

        $wasActive = $integration->is_active;
        $configChanged = $integration->spreadsheet_id !== $spreadsheetId
            || $integration->sheet_name !== $sheetName;

        if ($isActive) {
            try {
                $this->service->testConnection($spreadsheetId, $sheetName, $form);
            } catch (Throwable $exception) {
                throw ValidationException::withMessages([
                    'spreadsheet_id' => [$this->safeMessage($exception)],
                ]);
            }
        }

        $attributes = [
            'name' => $name,
            'spreadsheet_id' => $spreadsheetId,
            'sheet_name' => $sheetName,
            'export_existing' => $exportExisting,
            'updated_by' => $user->id,
        ];

        if ($configChanged) {
            $attributes = array_merge($attributes, [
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
            ]);
        } elseif (! $isActive) {
            $attributes['is_active'] = false;
        }

        $integration->fill($attributes);
        $integration->save();

        $backfillStarted = false;

        if ($isActive) {
            try {
                $integration = $this->service->syncHeader($form, $integration);
            } catch (Throwable $exception) {
                throw ValidationException::withMessages([
                    'spreadsheet_id' => [$this->safeMessage($exception)],
                ]);
            }

            $integration->forceFill(['is_active' => true])->save();

            if ($exportExisting && (! $wasActive || $configChanged)) {
                try {
                    $this->service->startSyncAll($integration);
                    $backfillStarted = true;
                } catch (Throwable $exception) {
                    return $this->redirectToConnection($form, $integration, 'Koneksi Google Sheets disimpan.', $this->safeMessage($exception));
                }
            }
        }

        return $this->redirectToConnection(
            $form,
            $integration,
            $backfillStarted
                ? 'Koneksi Google Sheets disimpan. Sinkronisasi submission lama dijadwalkan.'
                : 'Koneksi Google Sheets disimpan.',
        );
    }

    public function destroy(Form $form, FormSheetIntegration $integration): RedirectResponse
    {
        $this->ensureBelongs($form, $integration);

        $integration->delete();

        return redirect()
            ->route('admin.forms.google-sheet.edit', ['form' => $form->slug])
            ->with('success', 'Koneksi Google Sheets dihapus. Spreadsheet tidak ikut terhapus.');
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

    public function sync(Form $form, FormSheetIntegration $integration): RedirectResponse
    {
        $this->ensureBelongs($form, $integration);

        if (! $integration->is_active) {
            return redirect()
                ->back()
                ->with('error', 'Aktifkan koneksi Google Sheets terlebih dahulu.');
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

    public function resend(
        Form $form,
        FormSheetIntegration $integration,
        FormSheetSyncLog $log,
    ): RedirectResponse {
        $this->ensureBelongs($form, $integration);

        if ($log->form_sheet_integration_id !== $integration->id) {
            abort(404);
        }

        if (! $integration->is_active) {
            return redirect()
                ->back()
                ->with('error', 'Aktifkan koneksi Google Sheets terlebih dahulu.');
        }

        $log->forceFill([
            'status' => FormSheetSyncLog::STATUS_PENDING,
            'last_error' => null,
            'last_attempt_at' => Carbon::now('UTC'),
            'delivered_at' => null,
        ])->save();

        try {
            SyncFormSheetSubmissionJob::dispatch($integration->id, $log->submission_id);
        } catch (Throwable $exception) {
            $log->forceFill([
                'status' => FormSheetSyncLog::STATUS_FAILED,
                'last_error' => $this->safeMessage($exception),
            ])->save();

            return redirect()
                ->back()
                ->with('error', $this->safeMessage($exception));
        }

        return redirect()
            ->back()
            ->with('success', 'Pengiriman ulang submission dijadwalkan.');
    }

    private function ensureBelongs(Form $form, FormSheetIntegration $integration): void
    {
        if ($integration->form_id !== $form->id) {
            abort(404);
        }
    }

    private function ensureUniqueConnection(
        Form $form,
        ?int $ignoreId,
        string $spreadsheetId,
        string $sheetName,
    ): void {
        $query = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->where('spreadsheet_id', $spreadsheetId)
            ->where('sheet_name', $sheetName);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'spreadsheet_id' => ['Koneksi ke spreadsheet dan tab ini sudah ada untuk form ini.'],
            ]);
        }
    }

    private function redirectToConnection(
        Form $form,
        FormSheetIntegration $integration,
        string $success,
        ?string $error = null,
    ): RedirectResponse {
        $redirect = redirect()->route('admin.forms.google-sheet.edit', [
            'form' => $form->slug,
            'connection' => $integration->id,
        ])->with('success', $success);

        if ($error !== null) {
            $redirect->with('error', $error);
        }

        return $redirect;
    }

    /**
     * @return array<string, mixed>
     */
    private function integrationPayload(FormSheetIntegration $integration): array
    {
        return [
            'id' => $integration->id,
            'name' => $integration->displayName(),
            'spreadsheet_id' => $integration->spreadsheet_id,
            'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/'.$integration->spreadsheet_id.'/edit',
            'sheet_name' => $integration->sheet_name,
            'is_active' => $integration->is_active,
            'export_existing' => $integration->export_existing,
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

    /**
     * @return array<string, mixed>
     */
    private function logPayload(FormSheetSyncLog $log): array
    {
        $submission = $log->submission;

        return [
            'id' => $log->id,
            'submission_id' => $log->submission_id,
            'respondent' => $submission?->respondentDisplayName() ?? 'Publik',
            'submitted_at' => $submission !== null ? Iso8601::utc($submission->submitted_at) : null,
            'is_deleted' => $submission?->trashed() ?? false,
            'status' => $log->status,
            'attempts' => $log->attempts,
            'last_error' => $log->last_error,
            'last_attempt_at' => Iso8601::utc($log->last_attempt_at),
            'delivered_at' => Iso8601::utc($log->delivered_at),
            'updated_at' => Iso8601::utcRequired($log->updated_at ?? Carbon::now('UTC')),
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
