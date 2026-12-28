<?php

namespace App\Services;

use App\Support\N8nWebhookUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

final class N8nWebhookClient
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: int|null, error: string|null, retryable: bool}
     */
    public function send(string $url, string $secret, array $payload): array
    {
        if (! N8nWebhookUrl::isValid($url)) {
            return [
                'ok' => false,
                'status' => null,
                'error' => 'URL webhook n8n tidak valid.',
                'retryable' => false,
            ];
        }

        try {
            $response = Http::withoutRedirecting()
                ->timeout(10)
                ->connectTimeout(5)
                ->acceptJson()
                ->withHeaders([
                    'X-Almira-Token' => $secret,
                    'User-Agent' => 'FormBuilderAlmira-N8n/1.0',
                ])
                ->post($url, $payload);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'status' => null,
                'error' => 'Tidak dapat terhubung ke webhook n8n (timeout atau koneksi gagal).',
                'retryable' => true,
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'status' => null,
                'error' => 'Gagal mengirim permintaan ke webhook n8n.',
                'retryable' => true,
            ];
        }

        $status = $response->status();

        if ($status >= 200 && $status < 300) {
            return [
                'ok' => true,
                'status' => $status,
                'error' => null,
                'retryable' => false,
            ];
        }

        return [
            'ok' => false,
            'status' => $status,
            'error' => 'Webhook n8n mengembalikan HTTP '.$status.'.',
            'retryable' => $status === 408 || $status === 429 || $status >= 500,
        ];
    }
}
