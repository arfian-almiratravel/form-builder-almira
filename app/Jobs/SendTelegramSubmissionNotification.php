<?php

namespace App\Jobs;

use App\Models\Submission;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Services\TelegramApiClient;
use App\Services\TelegramSubmissionNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class SendTelegramSubmissionNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(public readonly int $submissionId) {}

    public function handle(TelegramApiClient $api, TelegramSubmissionNotifier $notifier): void
    {
        $submission = Submission::withTrashed()->find($this->submissionId);

        if ($submission === null) {
            return;
        }

        $logs = TelegramNotificationLog::query()
            ->where('submission_id', $submission->id)
            ->orderBy('id')
            ->get();

        if ($logs->isEmpty()) {
            return;
        }

        $setting = TelegramBotSetting::current();

        if (! $setting->canSend()) {
            $reason = $setting->hasToken() && $setting->exists && ! $setting->isEnabled()
                ? 'Bot Telegram dinonaktifkan.'
                : 'Token bot Telegram belum dikonfigurasi.';

            foreach ($logs as $log) {
                if (! in_array($log->status, [
                    TelegramNotificationLog::STATUS_PENDING,
                    TelegramNotificationLog::STATUS_FAILED,
                ], true)) {
                    continue;
                }

                $log->forceFill([
                    'status' => TelegramNotificationLog::STATUS_CANCELLED,
                    'error_message' => $reason,
                ])->save();
            }

            return;
        }

        $token = (string) $setting->bot_token;
        $message = $notifier->formatSubmissionMessage($submission);
        $shouldRetry = false;

        foreach ($logs as $log) {
            if (! in_array($log->status, [
                TelegramNotificationLog::STATUS_PENDING,
                TelegramNotificationLog::STATUS_FAILED,
            ], true)) {
                continue;
            }

            if ($log->attempts >= $this->tries) {
                continue;
            }

            $result = $api->sendMessage($token, $log->chat_id, $message);
            $attempts = $log->attempts + 1;

            if ($result['ok']) {
                $log->forceFill([
                    'status' => TelegramNotificationLog::STATUS_SENT,
                    'attempts' => $attempts,
                    'error_message' => null,
                    'sent_at' => now(),
                ])->save();

                continue;
            }

            $log->forceFill([
                'status' => TelegramNotificationLog::STATUS_FAILED,
                'attempts' => $attempts,
                'error_message' => $result['error'],
            ])->save();

            if ($result['retryable'] && $attempts < $this->tries) {
                $shouldRetry = true;
            }
        }

        if ($shouldRetry) {
            throw new RuntimeException('Sebagian notifikasi Telegram gagal dikirim dan akan dicoba ulang.');
        }
    }
}
