<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final class TelegramApiClient
{
    private const BASE_URL = 'https://api.telegram.org';

    /**
     * @return array{id: int, username: string|null, name: string|null}
     */
    public function getMe(string $token): array
    {
        $result = $this->request($token, 'getMe');

        if (! is_array($result)) {
            throw new TelegramApiException('Respons Telegram tidak valid.');
        }

        return [
            'id' => (int) ($result['id'] ?? 0),
            'username' => is_string($result['username'] ?? null) ? $result['username'] : null,
            'name' => is_string($result['first_name'] ?? null) ? $result['first_name'] : null,
        ];
    }

    /**
     * @return list<array{chat_id: string, title: string, type: string|null, username: string|null}>
     */
    public function discoverChats(string $token): array
    {
        $updates = $this->request($token, 'getUpdates', [
            'limit' => 100,
            'timeout' => 0,
            'allowed_updates' => json_encode(['message', 'edited_message', 'my_chat_member'], JSON_THROW_ON_ERROR),
        ]);

        if (! is_array($updates)) {
            return [];
        }

        $chats = [];

        foreach ($updates as $update) {
            if (! is_array($update)) {
                continue;
            }

            $chat = $update['message']['chat']
                ?? $update['edited_message']['chat']
                ?? $update['my_chat_member']['chat']
                ?? null;

            if (! is_array($chat)) {
                continue;
            }

            $rawId = $chat['id'] ?? null;

            if (! is_int($rawId) && ! (is_string($rawId) && preg_match('/^-?[0-9]+$/', $rawId) === 1)) {
                continue;
            }

            $chatId = (string) $rawId;

            if (isset($chats[$chatId])) {
                continue;
            }

            $type = is_string($chat['type'] ?? null) ? $chat['type'] : null;
            $username = is_string($chat['username'] ?? null) && $chat['username'] !== '' ? $chat['username'] : null;
            $title = is_string($chat['title'] ?? null) ? trim($chat['title']) : '';

            if ($title === '') {
                $nameParts = [];

                foreach (['first_name', 'last_name'] as $part) {
                    $value = $chat[$part] ?? null;

                    if (is_string($value) && trim($value) !== '') {
                        $nameParts[] = trim($value);
                    }
                }

                $title = implode(' ', $nameParts);
            }

            if ($title === '') {
                $title = $username !== null ? '@'.$username : 'Chat '.$chatId;
            }

            $chats[$chatId] = [
                'chat_id' => $chatId,
                'title' => mb_substr($title, 0, 255, 'UTF-8'),
                'type' => $type,
                'username' => $username,
            ];
        }

        return array_values($chats);
    }

    /**
     * @return array{ok: bool, error: string|null, retryable: bool}
     */
    public function sendMessage(string $token, string $chatId, string $text): array
    {
        try {
            $response = $this->http()->post($this->url($token, 'sendMessage'), [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'Tidak dapat terhubung ke Telegram.', 'retryable' => true];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Gagal menghubungi Telegram.', 'retryable' => true];
        }

        $json = $this->decodeJson($response);

        if (is_array($json) && ($json['ok'] ?? false) === true) {
            return ['ok' => true, 'error' => null, 'retryable' => false];
        }

        $status = $response->status();
        $description = is_array($json) && is_string($json['description'] ?? null)
            ? $this->sanitize(trim($json['description']), $token)
            : '';

        $error = $description !== ''
            ? 'Telegram: '.mb_substr($description, 0, 300, 'UTF-8')
            : 'Telegram menolak permintaan (HTTP '.$status.').';

        return [
            'ok' => false,
            'error' => $error,
            'retryable' => $status === 429 || $status >= 500,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function request(string $token, string $method, array $query = []): mixed
    {
        try {
            $response = $this->http()->get($this->url($token, $method), $query);
        } catch (ConnectionException) {
            throw new TelegramApiException('Tidak dapat terhubung ke Telegram. Coba lagi.', true);
        } catch (Throwable) {
            throw new TelegramApiException('Gagal menghubungi Telegram. Coba lagi.', true);
        }

        $json = $this->decodeJson($response);

        if (is_array($json) && ($json['ok'] ?? false) === true) {
            return $json['result'] ?? null;
        }

        $status = $response->status();
        $description = is_array($json) && is_string($json['description'] ?? null)
            ? $this->sanitize(trim($json['description']), $token)
            : '';

        if ($status === 401 || $status === 404) {
            throw new TelegramApiException('Token bot Telegram tidak valid.');
        }

        if ($status === 409) {
            throw new TelegramApiException('Telegram menolak getUpdates karena webhook bot aktif atau konflik lain. Nonaktifkan webhook bot lalu coba lagi.');
        }

        if ($status === 429 || $status >= 500) {
            throw new TelegramApiException('Telegram sedang sibuk. Coba lagi beberapa saat.', true);
        }

        $message = $description !== ''
            ? 'Telegram: '.mb_substr($description, 0, 300, 'UTF-8')
            : 'Permintaan ke Telegram gagal (HTTP '.$status.').';

        throw new TelegramApiException($message);
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(15)->connectTimeout(5);
    }

    private function url(string $token, string $method): string
    {
        return self::BASE_URL.'/bot'.trim($token).'/'.$method;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(Response $response): ?array
    {
        try {
            $json = $response->json();
        } catch (Throwable) {
            return null;
        }

        return is_array($json) ? $json : null;
    }

    private function sanitize(string $message, string $token): string
    {
        return $token !== '' ? str_replace($token, '[token]', $message) : $message;
    }
}
