<?php

namespace App\Services;

use App\Jobs\SyncFormSheetHeaderJob;
use App\Jobs\SyncFormSheetSubmissionJob;
use App\Models\FormSheetIntegration;
use App\Models\FormSheetSyncLog;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GoogleSheetSyncDispatcher
{
    public function dispatchSubmission(int $formId, int $submissionId): void
    {
        try {
            $integrationIds = FormSheetIntegration::query()
                ->where('form_id', $formId)
                ->where('is_active', true)
                ->pluck('id');

            foreach ($integrationIds as $integrationId) {
                $id = (int) $integrationId;
                $this->markPendingLog($id, $submissionId);
                SyncFormSheetSubmissionJob::dispatch($id, $submissionId);
            }
        } catch (Throwable $exception) {
            Log::warning('Google Sheets submission sync dispatch failed.', [
                'form_id' => $formId,
                'submission_id' => $submissionId,
                'exception' => $exception::class,
            ]);
        }
    }

    public function dispatchHeader(int $formId): void
    {
        try {
            $integrationIds = FormSheetIntegration::query()
                ->where('form_id', $formId)
                ->where('is_active', true)
                ->pluck('id');

            foreach ($integrationIds as $integrationId) {
                SyncFormSheetHeaderJob::dispatch((int) $integrationId);
            }
        } catch (Throwable $exception) {
            Log::warning('Google Sheets header sync dispatch failed.', [
                'form_id' => $formId,
                'exception' => $exception::class,
            ]);
        }
    }

    private function markPendingLog(int $integrationId, int $submissionId): void
    {
        try {
            /** @var FormSheetSyncLog $log */
            $log = FormSheetSyncLog::query()->firstOrNew([
                'form_sheet_integration_id' => $integrationId,
                'submission_id' => $submissionId,
            ]);

            $log->forceFill([
                'status' => FormSheetSyncLog::STATUS_PENDING,
                'last_error' => null,
                'delivered_at' => null,
            ])->save();
        } catch (Throwable $exception) {
            Log::warning('Google Sheets pending log could not be saved.', [
                'integration_id' => $integrationId,
                'submission_id' => $submissionId,
                'exception' => $exception::class,
            ]);
        }
    }
}
