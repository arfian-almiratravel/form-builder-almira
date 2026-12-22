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

class SyncFormSheetHeaderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $formId) {}

    public function handle(GoogleSheetSyncService $service): void
    {
        $integration = FormSheetIntegration::query()
            ->where('form_id', $this->formId)
            ->where('is_active', true)
            ->first();

        if ($integration === null) {
            return;
        }

        try {
            $service->syncHeaderForForm($this->formId);
        } catch (Throwable $exception) {
            $service->recordFailureForForm($this->formId, $exception);
            throw $exception;
        }
    }
}
