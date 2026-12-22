<?php

namespace App\Services;

use App\Jobs\SyncFormSheetHeaderJob;
use App\Jobs\SyncFormSheetSubmissionJob;
use App\Models\FormSheetIntegration;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GoogleSheetSyncDispatcher
{
    public function dispatchSubmission(int $formId, int $submissionId): void
    {
        try {
            $active = FormSheetIntegration::query()
                ->where('form_id', $formId)
                ->where('is_active', true)
                ->exists();

            if ($active) {
                SyncFormSheetSubmissionJob::dispatch($submissionId);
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
            $active = FormSheetIntegration::query()
                ->where('form_id', $formId)
                ->where('is_active', true)
                ->exists();

            if ($active) {
                SyncFormSheetHeaderJob::dispatch($formId);
            }
        } catch (Throwable $exception) {
            Log::warning('Google Sheets header sync dispatch failed.', [
                'form_id' => $formId,
                'exception' => $exception::class,
            ]);
        }
    }
}
