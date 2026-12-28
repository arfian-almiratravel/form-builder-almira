<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateFormN8nRequest;
use App\Models\Form;
use App\Models\N8nDelivery;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\N8nPayloadBuilder;
use App\Services\N8nWebhookClient;
use App\Services\N8nWebhookDispatcher;
use App\Support\Iso8601;
use App\Support\N8nWebhookUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FormN8nController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly N8nWebhookClient $client,
        private readonly N8nPayloadBuilder $builder,
        private readonly N8nWebhookDispatcher $dispatcher,
    ) {}

    public function edit(Request $request, Form $form): Response
    {
        $secret = is_string($form->n8n_secret) ? trim($form->n8n_secret) : '';
        $secretOnce = $request->session()->pull('n8n_secret_once');

        $deliveries = N8nDelivery::query()
            ->where('form_id', $form->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(static fn (N8nDelivery $delivery): array => [
                'id' => $delivery->id,
                'submission_id' => $delivery->submission_id,
                'event' => $delivery->event,
                'event_id' => $delivery->event_id,
                'status' => $delivery->status,
                'attempts' => $delivery->attempts,
                'response_status' => $delivery->response_status,
                'error_message' => $delivery->error_message,
                'sent_at' => Iso8601::utc($delivery->sent_at),
                'created_at' => Iso8601::utc($delivery->created_at),
            ])
            ->all();

        return Inertia::render('admin/forms/n8n', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
            ],
            'n8n' => [
                'enabled' => (bool) $form->n8n_enabled,
                'webhook_url' => $form->n8n_webhook_url,
                'webhook_configured' => N8nWebhookUrl::isValid($form->n8n_webhook_url),
                'secret_configured' => $secret !== '',
                'secret_hint' => $secret !== '' ? '••••••'.substr($secret, -4) : null,
                'secret_once' => is_string($secretOnce) && $secretOnce !== '' ? $secretOnce : null,
            ],
            'deliveries' => $deliveries,
        ]);
    }

    public function update(UpdateFormN8nRequest $request, Form $form): RedirectResponse
    {
        $validated = $request->validated();
        $enabled = (bool) $validated['enabled'];
        $url = N8nWebhookUrl::normalize($validated['webhook_url'] ?? null);
        $secret = is_string($form->n8n_secret) ? trim($form->n8n_secret) : '';
        $secretOnce = null;
        $secretGenerated = false;

        if (($enabled || $url !== null) && $secret === '') {
            $secretOnce = $this->generateSecret();
            $form->n8n_secret = $secretOnce;
            $secretGenerated = true;
        }

        $form->n8n_enabled = $enabled;
        $form->n8n_webhook_url = $url;
        $form->save();

        if (! $enabled) {
            $this->dispatcher->cancelPending($form, 'Integrasi n8n dinonaktifkan.');
        }

        $actor = $request->user();

        if ($actor instanceof User) {
            $this->activityLogger->log($actor, 'form_n8n_updated', $form, [
                'form_id' => $form->id,
                'n8n_enabled' => $enabled,
                'webhook_configured' => $url !== null,
                'secret_generated' => $secretGenerated,
            ], $request->ip());
        }

        $redirect = redirect()
            ->route('admin.forms.n8n.edit', $form)
            ->with(
                'success',
                $enabled
                    ? 'Integrasi n8n diaktifkan.'
                    : 'Integrasi n8n disimpan (nonaktif).',
            );

        if ($secretOnce !== null) {
            $redirect->with('n8n_secret_once', $secretOnce);
        }

        return $redirect;
    }

    public function regenerateSecret(Request $request, Form $form): JsonResponse
    {
        $secret = $this->generateSecret();
        $form->n8n_secret = $secret;
        $form->save();

        $actor = $request->user();

        if ($actor instanceof User) {
            $this->activityLogger->log($actor, 'form_n8n_updated', $form, [
                'form_id' => $form->id,
                'n8n_enabled' => (bool) $form->n8n_enabled,
                'webhook_configured' => N8nWebhookUrl::isValid($form->n8n_webhook_url),
                'secret_rotated' => true,
            ], $request->ip());
        }

        return response()->json([
            'data' => [
                'secret' => $secret,
                'secret_hint' => '••••••'.substr($secret, -4),
            ],
        ]);
    }

    public function test(Request $request, Form $form): JsonResponse
    {
        $url = N8nWebhookUrl::normalize($form->n8n_webhook_url);

        if ($url === null || ! N8nWebhookUrl::isValid($url)) {
            throw ValidationException::withMessages([
                'webhook_url' => ['URL webhook n8n belum diatur atau tidak valid.'],
            ]);
        }

        $secret = is_string($form->n8n_secret) ? trim($form->n8n_secret) : '';

        if ($secret === '') {
            throw ValidationException::withMessages([
                'secret' => ['Secret webhook n8n belum dibuat. Simpan pengaturan atau buat ulang secret terlebih dahulu.'],
            ]);
        }

        $result = $this->client->send($url, $secret, $this->builder->ping($form, (string) Str::uuid()));

        return response()->json([
            'data' => [
                'ok' => $result['ok'],
                'status' => $result['status'],
                'error' => $result['error'],
            ],
        ]);
    }

    public function resend(Form $form, N8nDelivery $delivery): RedirectResponse
    {
        if ($delivery->form_id !== $form->id) {
            abort(404);
        }

        if (! $form->n8n_enabled || ! $this->dispatcher->hasWebhookConfig($form)) {
            return redirect()
                ->route('admin.forms.n8n.edit', $form)
                ->with('error', 'Aktifkan integrasi n8n dan pastikan URL webhook sudah diisi sebelum mengirim ulang.');
        }

        if ($delivery->submission_id === null) {
            abort(404);
        }

        $newDelivery = $this->dispatcher->dispatchResend($delivery);

        if ($newDelivery === null) {
            return redirect()
                ->route('admin.forms.n8n.edit', $form)
                ->with('error', 'Pengiriman ulang gagal dijadwalkan.');
        }

        return redirect()
            ->route('admin.forms.n8n.edit', $form)
            ->with('success', 'Pengiriman ulang webhook n8n dijadwalkan.');
    }

    private function generateSecret(): string
    {
        return bin2hex(random_bytes(24));
    }
}
