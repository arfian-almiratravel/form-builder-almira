<?php

namespace App\Jobs;

use App\Services\GoogleSheetSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SyncFormSheetHeaderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $integrationId) {}

    public function handle(GoogleSheetSyncService $service): void
    {
        try {
            $service->syncHeaderForIntegration($this->integrationId);
        } catch (Throwable $exception) {
            $service->recordFailure($this->integrationId, $exception);
            throw $exception;
        }
    }
}
