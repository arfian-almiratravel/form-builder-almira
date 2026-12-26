<?php

namespace App\Services;

use App\Jobs\SendTelegramSubmissionNotification;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TelegramSubmissionNotifier
{
    public const MAX_MESSAGE_LENGTH = 3800;

    public const MAX_TEST_RECIPIENTS = 20;

    public function __construct(
        private readonly TelegramApiClient $api,
        private readonly SubmissionDiffService $diff,
        private readonly FormSchemaReader $reader,
    ) {}

    public function botConfigured(): bool
    {
        return TelegramBotSetting::current()->hasToken();
    }

    public function dispatchForSubmission(Submission $submission): void
    {
        try {
            $form = Form::query()->find($submission->form_id);

            if ($form === null || ! $form->telegram_enabled) {
                return;
            }

            $recipients = is_array($form->telegram_recipients) ? $form->telegram_recipients : [];

            if ($recipients === [] || ! $this->botConfigured()) {
                return;
            }

            $created = false;

            foreach ($recipients as $recipient) {
                if (! is_array($recipient)) {
                    continue;
                }

                $chatId = $recipient['chat_id'] ?? null;

                if (! is_string($chatId) || preg_match('/^-?[0-9]{1,25}$/', $chatId) !== 1) {
                    continue;
                }

                $title = $recipient['title'] ?? null;
                $chatTitle = is_string($title) && trim($title) !== ''
                    ? mb_substr(trim($title), 0, 255, 'UTF-8')
                    : null;

                $log = TelegramNotificationLog::query()->firstOrCreate(
                    [
                        'submission_id' => $submission->id,
                        'chat_id' => $chatId,
                    ],
                    [
                        'form_id' => $submission->form_id,
                        'chat_title' => $chatTitle,
                        'status' => TelegramNotificationLog::STATUS_PENDING,
                        'attempts' => 0,
                    ],
                );

                if ($log->wasRecentlyCreated) {
                    $created = true;
                }
            }

            if ($created) {
                SendTelegramSubmissionNotification::dispatch($submission->id);
            }
        } catch (Throwable $exception) {
            Log::warning('Telegram notification dispatch failed.', [
                'form_id' => $submission->form_id,
                'submission_id' => $submission->id,
                'exception' => $exception::class,
            ]);
        }
    }

    public function formatSubmissionMessage(Submission $submission): string
    {
        $submission->loadMissing(['form', 'formVersion', 'creator', 'revisions']);
        $formName = $submission->form->name;
        $submittedAt = $submission->submitted_at
            ->copy()
            ->timezone('Asia/Jakarta')
            ->format('d M Y H:i').' WIB';

        $lines = [
            '<b>'.$this->escape($formName).'</b>',
            'Submission #'.$submission->id,
            'Waktu: '.$this->escape($submittedAt),
            'Pengisi: '.$this->escape($submission->respondentDisplayName()),
            '',
            '<b>Jawaban</b>',
        ];

        $schema = $submission->formVersion->schema;
        $revision = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', $submission->current_revision_no)
            ->first();
        $rawAnswers = $revision !== null ? $revision->answers : [];
        $fields = $this->reader->answerableFields($schema);
        $formatted = $this->diff->formatAnswers($schema, $rawAnswers);

        $answerLines = [];

        foreach ($fields as $fieldId => $field) {
            if (! array_key_exists($fieldId, $formatted)) {
                continue;
            }

            $value = $formatted[$fieldId];

            if (trim($value) === '') {
                continue;
            }

            $labelValue = $field['label'] ?? $field['key'] ?? $fieldId;
            $label = is_string($labelValue) && trim($labelValue) !== '' ? trim($labelValue) : (string) $fieldId;
            $displayValue = mb_strlen($value) > 2000
                ? mb_substr($value, 0, 2000, 'UTF-8').'…'
                : $value;

            $answerLines[] = '• <b>'.$this->escape($label).':</b> '.$this->escape($displayValue);
        }

        if ($answerLines === []) {
            $answerLines[] = 'Tidak ada jawaban.';
        }

        $footer = '<a href="'.$this->escape(url('/submissions/'.$submission->id)).'">Lihat detail submission</a>';
        $body = $lines;
        $truncated = false;

        foreach ($answerLines as $answerLine) {
            $candidate = implode("\n", array_merge($body, [$answerLine]));

            if (mb_strlen($candidate, 'UTF-8') > self::MAX_MESSAGE_LENGTH - mb_strlen($footer, 'UTF-8') - 80) {
                $truncated = true;
                break;
            }

            $body[] = $answerLine;
        }

        if ($truncated) {
            $body[] = '<i>… sebagian jawaban tidak ditampilkan karena batas panjang pesan.</i>';
        }

        $body[] = '';
        $body[] = $footer;

        return implode("\n", $body);
    }

    /**
     * @param  list<array{chat_id: string, title: string|null}>  $recipients
     * @return list<array{chat_id: string, title: string|null, ok: bool, error: string|null}>
     */
    public function sendTestMessages(Form $form, array $recipients): array
    {
        $setting = TelegramBotSetting::current();

        if (! $setting->hasToken()) {
            throw new TelegramApiException('Token bot Telegram belum dikonfigurasi.');
        }

        $token = (string) $setting->bot_token;
        $message = '<b>Form Builder Almira</b>'."\n".'Ini pesan tes notifikasi Telegram untuk form "'.$this->escape($form->name).'".';

        $results = [];

        foreach (array_slice($recipients, 0, self::MAX_TEST_RECIPIENTS) as $recipient) {
            $chatId = trim($recipient['chat_id']);

            if ($chatId === '') {
                continue;
            }

            $title = $recipient['title'];
            $chatTitle = $title !== null && trim($title) !== ''
                ? mb_substr(trim($title), 0, 255, 'UTF-8')
                : null;
            $result = $this->api->sendMessage($token, $chatId, $message);

            $results[] = [
                'chat_id' => $chatId,
                'title' => $chatTitle,
                'ok' => $result['ok'],
                'error' => $result['error'],
            ];
        }

        return $results;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
