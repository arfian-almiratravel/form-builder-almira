<?php

namespace App\Jobs;

use App\Services\GoogleSheetSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncFormSheetSubmissionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $integrationId,
        public readonly int $submissionId,
    ) {}

    public function handle(GoogleSheetSyncService $service): void
    {
        $service->syncSubmissionForIntegration($this->integrationId, $this->submissionId);
    }
}
