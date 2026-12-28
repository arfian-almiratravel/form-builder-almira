<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TestTelegramNotificationRequest;
use App\Http\Requests\Admin\UpdateFormTelegramRequest;
use App\Models\Form;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TelegramApiClient;
use App\Services\TelegramApiException;
use App\Services\TelegramSubmissionNotifier;
use App\Support\Iso8601;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FormTelegramController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly TelegramSubmissionNotifier $notifier,
    ) {}

    public function edit(Form $form): Response
    {
        $setting = TelegramBotSetting::current();
        $recipients = [];

        foreach (is_array($form->telegram_recipients) ? $form->telegram_recipients : [] as $recipient) {
            if (! is_array($recipient) || ! is_string($recipient['chat_id'] ?? null)) {
                continue;
            }

            $recipients[] = [
                'chat_id' => $recipient['chat_id'],
                'title' => is_string($recipient['title'] ?? null) ? $recipient['title'] : null,
                'type' => is_string($recipient['type'] ?? null) ? $recipient['type'] : null,
            ];
        }

        $logs = TelegramNotificationLog::query()
            ->where('form_id', $form->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(static fn (TelegramNotificationLog $log): array => [
                'id' => $log->id,
                'submission_id' => $log->submission_id,
                'chat_id' => $log->chat_id,
                'chat_title' => $log->chat_title,
                'status' => $log->status,
                'attempts' => $log->attempts,
                'error_message' => $log->error_message,
                'sent_at' => Iso8601::utc($log->sent_at),
                'created_at' => Iso8601::utc($log->created_at),
            ])
            ->all();

        return Inertia::render('admin/forms/telegram', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
            ],
            'telegram' => [
                'enabled' => (bool) $form->telegram_enabled,
                'recipients' => $recipients,
                'bot' => [
                    'configured' => $setting->hasToken(),
                    'active' => $setting->canSend(),
                    'username' => $setting->bot_username,
                    'name' => $setting->bot_name,
                ],
            ],
            'logs' => $logs,
        ]);
    }

    public function update(UpdateFormTelegramRequest $request, Form $form): RedirectResponse
    {
        $validated = $request->validated();
        $enabled = (bool) $validated['enabled'];
        $recipients = [];

        foreach (is_array($validated['recipients'] ?? null) ? $validated['recipients'] : [] as $recipient) {
            if (! is_array($recipient)) {
                continue;
            }

            $chatId = is_string($recipient['chat_id'] ?? null) ? trim($recipient['chat_id']) : '';

            if ($chatId === '') {
                continue;
            }

            $title = is_string($recipient['title'] ?? null) && trim($recipient['title']) !== ''
                ? mb_substr(trim($recipient['title']), 0, 255, 'UTF-8')
                : null;
            $type = is_string($recipient['type'] ?? null) && in_array($recipient['type'], ['private', 'group', 'supergroup', 'channel'], true)
                ? $recipient['type']
                : null;

            $recipients[] = [
                'chat_id' => $chatId,
                'title' => $title,
                'type' => $type,
            ];
        }

        $form->telegram_enabled = $enabled;
        $form->telegram_recipients = $recipients === [] ? null : $recipients;
        $form->save();

        $actor = $request->user();

        if ($actor instanceof User) {
            $this->activityLogger->log($actor, 'form_telegram_updated', $form, [
                'form_id' => $form->id,
                'telegram_enabled' => $enabled,
                'recipients_count' => count($recipients),
            ], $request->ip());
        }

        return redirect()
            ->route('admin.forms.telegram.edit', $form)
            ->with(
                'success',
                $enabled
                    ? 'Integrasi Telegram diaktifkan.'
                    : 'Integrasi Telegram disimpan (nonaktif).',
            );
    }

    public function discover(Request $request, Form $form, TelegramApiClient $api): JsonResponse
    {
        $setting = TelegramBotSetting::current();

        if (! $setting->hasToken()) {
            return response()->json([
                'message' => 'Token bot Telegram belum dikonfigurasi.',
                'errors' => ['bot_token' => ['Token bot Telegram belum dikonfigurasi.']],
            ], 422);
        }

        if (! $setting->isEnabled()) {
            return response()->json([
                'message' => 'Bot Telegram sedang dinonaktifkan. Aktifkan bot terlebih dahulu.',
                'errors' => ['telegram' => ['Bot Telegram sedang dinonaktifkan. Aktifkan bot terlebih dahulu.']],
            ], 422);
        }

        try {
            $chats = $api->discoverChats((string) $setting->bot_token);
        } catch (TelegramApiException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['telegram' => [$exception->getMessage()]],
            ], 422);
        }

        return response()->json([
            'data' => [
                'chats' => $chats,
            ],
        ]);
    }

    public function test(TestTelegramNotificationRequest $request, Form $form): JsonResponse
    {
        $validated = $request->validated();
        $recipients = [];

        foreach (is_array($validated['recipients'] ?? null) ? $validated['recipients'] : [] as $recipient) {
            if (! is_array($recipient) || ! is_string($recipient['chat_id'] ?? null)) {
                continue;
            }

            $recipients[] = [
                'chat_id' => trim($recipient['chat_id']),
                'title' => is_string($recipient['title'] ?? null) ? trim($recipient['title']) : null,
            ];
        }

        try {
            $results = $this->notifier->sendTestMessages($form, $recipients);
        } catch (TelegramApiException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['telegram' => [$exception->getMessage()]],
            ], 422);
        }

        return response()->json([
            'data' => [
                'results' => $results,
            ],
        ]);
    }
}
