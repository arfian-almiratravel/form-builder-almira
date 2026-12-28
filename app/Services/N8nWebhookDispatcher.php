<?php

namespace App\Services;

use App\Jobs\SendN8nWebhook;
use App\Models\Form;
use App\Models\N8nDelivery;
use App\Models\Submission;
use App\Support\N8nWebhookUrl;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class N8nWebhookDispatcher
{
    public function hasWebhookConfig(Form $form): bool
    {
        $url = N8nWebhookUrl::normalize($form->n8n_webhook_url);
        $secret = is_string($form->n8n_secret) ? trim($form->n8n_secret) : '';

        return $url !== null && N8nWebhookUrl::isValid($url) && $secret !== '';
    }

    public function dispatchForSubmission(Submission $submission): void
    {
        try {
            $form = Form::query()->find($submission->form_id);

            if ($form === null || ! $form->n8n_enabled || ! $this->hasWebhookConfig($form)) {
                return;
            }

            $delivery = N8nDelivery::query()->create([
                'form_id' => $form->id,
                'submission_id' => $submission->id,
                'event' => 'submission.created',
                'event_id' => (string) Str::uuid(),
                'status' => N8nDelivery::STATUS_PENDING,
                'attempts' => 0,
            ]);

            SendN8nWebhook::dispatch($delivery->id);
        } catch (Throwable $exception) {
            Log::warning('n8n webhook dispatch failed.', [
                'form_id' => $submission->form_id,
                'submission_id' => $submission->id,
                'exception' => $exception::class,
            ]);
        }
    }

    public function dispatchResend(N8nDelivery $original): ?N8nDelivery
    {
        $form = Form::query()->find($original->form_id);

        if ($form === null || ! $form->n8n_enabled || ! $this->hasWebhookConfig($form)) {
            return null;
        }

        if ($original->submission_id === null
            || ! Submission::withTrashed()->whereKey($original->submission_id)->exists()) {
            return null;
        }

        $delivery = N8nDelivery::query()->create([
            'form_id' => $form->id,
            'submission_id' => $original->submission_id,
            'event' => $original->event,
            'event_id' => (string) Str::uuid(),
            'status' => N8nDelivery::STATUS_PENDING,
            'attempts' => 0,
        ]);

        SendN8nWebhook::dispatch($delivery->id);

        return $delivery;
    }

    public function cancelPending(Form $form, string $message): int
    {
        return N8nDelivery::query()
            ->where('form_id', $form->id)
            ->where('status', N8nDelivery::STATUS_PENDING)
            ->update([
                'status' => N8nDelivery::STATUS_CANCELLED,
                'error_message' => $message,
            ]);
    }
}
