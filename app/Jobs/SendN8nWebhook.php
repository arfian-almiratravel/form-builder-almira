<?php

namespace App\Jobs;

use App\Models\Form;
use App\Models\N8nDelivery;
use App\Models\Submission;
use App\Services\N8nPayloadBuilder;
use App\Services\N8nWebhookClient;
use App\Support\N8nWebhookUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

class SendN8nWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(public readonly int $deliveryId) {}

    public function handle(N8nWebhookClient $client, N8nPayloadBuilder $builder): void
    {
        $delivery = N8nDelivery::query()->find($this->deliveryId);

        if ($delivery === null
            || in_array($delivery->status, [N8nDelivery::STATUS_SENT, N8nDelivery::STATUS_CANCELLED], true)
            || $delivery->attempts >= $this->tries) {
            return;
        }

        $form = Form::query()->find($delivery->form_id);

        if ($form === null || ! $form->n8n_enabled) {
            $this->markCancelled($delivery, 'Integrasi n8n dinonaktifkan.');

            return;
        }

        $url = N8nWebhookUrl::normalize($form->n8n_webhook_url);
        $secret = is_string($form->n8n_secret) ? trim($form->n8n_secret) : '';

        if ($url === null || ! N8nWebhookUrl::isValid($url) || $secret === '') {
            $this->markCancelled($delivery, 'Konfigurasi webhook n8n belum lengkap.');

            return;
        }

        $submission = $delivery->submission_id !== null
            ? Submission::withTrashed()
                ->with(['form', 'formVersion', 'creator'])
                ->find($delivery->submission_id)
            : null;

        if ($submission === null) {
            $this->markFailed($delivery, 'Submission tidak ditemukan.');

            return;
        }

        try {
            $payload = $builder->submissionCreated($submission, $delivery->event_id);
        } catch (Throwable) {
            $this->markFailed($delivery, 'Gagal menyiapkan payload webhook n8n.');

            return;
        }

        $result = $client->send($url, $secret, $payload);
        $attempts = $delivery->attempts + 1;

        if ($result['ok']) {
            $delivery->forceFill([
                'status' => N8nDelivery::STATUS_SENT,
                'attempts' => $attempts,
                'response_status' => $result['status'],
                'error_message' => null,
                'sent_at' => now(),
            ])->save();

            return;
        }

        $delivery->forceFill([
            'status' => N8nDelivery::STATUS_FAILED,
            'attempts' => $attempts,
            'response_status' => $result['status'],
            'error_message' => $result['error'],
        ])->save();

        if ($result['retryable'] && $attempts < $this->tries) {
            throw new RuntimeException('Pengiriman webhook n8n gagal sementara dan akan dicoba ulang.');
        }
    }

    private function markCancelled(N8nDelivery $delivery, string $message): void
    {
        $delivery->forceFill([
            'status' => N8nDelivery::STATUS_CANCELLED,
            'error_message' => $message,
            'response_status' => null,
        ])->save();
    }

    private function markFailed(N8nDelivery $delivery, string $message): void
    {
        $delivery->forceFill([
            'status' => N8nDelivery::STATUS_FAILED,
            'attempts' => $delivery->attempts + 1,
            'error_message' => $message,
        ])->save();
    }
}
