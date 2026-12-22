<?php

namespace App\Jobs;

use App\Models\FormSheetIntegration;
use App\Models\Submission;
use App\Services\GoogleSheetSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SyncFormSheetSubmissionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $submissionId) {}

    public function handle(GoogleSheetSyncService $service): void
    {
        $submission = Submission::withTrashed()->find($this->submissionId);

        if ($submission === null) {
            return;
        }

        $integration = FormSheetIntegration::query()
            ->where('form_id', $submission->form_id)
            ->where('is_active', true)
            ->first();

        if ($integration === null) {
            return;
        }

        try {
            $service->syncSubmission($submission);
        } catch (Throwable $exception) {
            $service->recordFailureForForm($submission->form_id, $exception);
            throw $exception;
        }
    }
}
