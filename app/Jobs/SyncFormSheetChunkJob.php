<?php

namespace App\Jobs;

use App\Models\FormSheetIntegration;
use App\Services\GoogleSheetSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SyncFormSheetChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $integrationId,
        public readonly int $afterId = 0,
    ) {}

    public function handle(GoogleSheetSyncService $service): void
    {
        $integration = FormSheetIntegration::query()->find($this->integrationId);

        if ($integration === null || ! $integration->is_active) {
            return;
        }

        try {
            $result = $service->processChunk($this->integrationId, $this->afterId);

            if ($result['has_more'] && $result['next_after_id'] !== null) {
                self::dispatch($this->integrationId, $result['next_after_id']);
            }
        } catch (Throwable $exception) {
            $service->recordFailure($this->integrationId, $exception, true);
        }
    }
}
