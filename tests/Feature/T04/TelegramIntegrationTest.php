<?php

namespace Tests\Feature\T04;

use App\Jobs\SendTelegramSubmissionNotification;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\Submission;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Models\User;
use App\Services\FormTemplateService;
use App\Services\SubmissionRevisionService;
use App\Services\SubmissionService;
use App\Services\TelegramApiClient;
use App\Services\TelegramSubmissionNotifier;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class TelegramIntegrationTest extends T04TestCase
{
    private const TOKEN = '123456789:AAFakeTokenForTests_abcdefghijklmnop';

    private function configureBot(?string $token = self::TOKEN): TelegramBotSetting
    {
        return TelegramBotSetting::query()->create([
            'bot_token' => $token ?? self::TOKEN,
            'bot_username' => 'almira_form_bot',
            'bot_name' => 'Almira Bot',
        ]);
    }

    /**
     * @param  list<array{chat_id: string, title: string|null, type: string|null}>  $recipients
     */
    private function makeTelegramForm(User $admin, array $recipients, bool $enabled = true, string $name = 'Form Telegram'): Form
    {
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], $name);

        $form->forceFill([
            'telegram_enabled' => $enabled,
            'telegram_recipients' => $recipients === [] ? null : $recipients,
        ])->save();

        return $form->refresh();
    }

    public function test_admin_bot_token_configuration_encrypts_token_and_logs_safely(): void
    {
        $admin = User::factory()->admin()->create();
        $url = route('admin.integrations.telegram.edit');

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/integrations/telegram')
                ->where('telegramBot.token_configured', false)
                ->where('telegramBot.active', false)
                ->where('telegramBot.token_hint', null)
                ->where('telegramBot.bot_username', null)
                ->where('telegramBot.updated_at', null)
                ->where('auth.can.manageTelegram', true)
            );

        $validGetMeCalls = 0;
        Http::fake(function (HttpRequest $request) use (&$validGetMeCalls) {
            if (! str_contains($request->url(), '/getMe')) {
                return Http::response(['ok' => false], 404);
            }

            if (! str_contains($request->url(), '/bot'.self::TOKEN.'/getMe')) {
                return Http::response([
                    'ok' => false,
                    'description' => 'Unauthorized',
                ], 401);
            }

            $validGetMeCalls++;

            return Http::response([
                'ok' => true,
                'result' => [
                    'id' => 123456789,
                    'is_bot' => true,
                    'first_name' => 'Almira Bot',
                    'username' => 'almira_form_bot',
                ],
            ], 200);
        });

        $this->actingAs($admin)
            ->from($url)
            ->put(route('admin.integrations.telegram.update'), ['bot_token' => 'bad-token'])
            ->assertSessionHasErrors('bot_token');

        $this->assertSame(0, TelegramBotSetting::query()->count());
        $this->assertSame(0, ActivityLog::query()->where('action', 'telegram_bot_updated')->count());

        $this->actingAs($admin)
            ->from($url)
            ->put(route('admin.integrations.telegram.update'), ['bot_token' => ' '.self::TOKEN.' '])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Token bot Telegram disimpan.');

        $this->assertSame(1, $validGetMeCalls);
        $this->assertSame(1, TelegramBotSetting::query()->count());

        $rawToken = DB::table('telegram_bot_settings')->value('bot_token');
        $this->assertIsString($rawToken);
        $this->assertNotSame(self::TOKEN, $rawToken);
        $this->assertStringNotContainsString('AAFakeTokenForTests', $rawToken);

        $setting = TelegramBotSetting::current();
        $this->assertSame(self::TOKEN, $setting->bot_token);
        $this->assertSame('almira_form_bot', $setting->bot_username);
        $this->assertSame('Almira Bot', $setting->bot_name);
        $this->assertTrue($setting->is_active);
        $this->assertTrue($setting->canSend());
        $this->assertSame($admin->id, $setting->updated_by);

        $log = ActivityLog::query()->where('action', 'telegram_bot_updated')->firstOrFail();
        $this->assertEquals([
            'bot_username' => 'almira_form_bot',
            'bot_name' => 'Almira Bot',
        ], $log->metadata);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($log->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertDontSee(self::TOKEN, false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/integrations/telegram')
                ->where('telegramBot.token_configured', true)
                ->where('telegramBot.active', true)
                ->where('telegramBot.bot_username', 'almira_form_bot')
                ->where('telegramBot.bot_name', 'Almira Bot')
                ->where('telegramBot.token_hint', function ($hint): bool {
                    return is_string($hint)
                        && str_ends_with($hint, substr(self::TOKEN, -4))
                        && ! str_contains($hint, self::TOKEN);
                })
            );

        // Token gagal diverifikasi tidak menimpa token lama.
        $this->actingAs($admin)
            ->from($url)
            ->put(route('admin.integrations.telegram.update'), ['bot_token' => '987654321:BadNewToken_xxxxxxxxxxxxxxxxxxxx'])
            ->assertSessionHasErrors('bot_token');

        $this->assertSame(self::TOKEN, TelegramBotSetting::current()->bot_token);
        $this->assertSame(1, ActivityLog::query()->where('action', 'telegram_bot_updated')->count());

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'telegram_bot_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.action_label', 'Memperbarui bot Telegram')
                ->where('activities.data.0.summary', 'Token bot Telegram diperbarui (@almira_form_bot).')
            );
    }

    public function test_per_form_telegram_settings_validation_audit_and_template_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeTelegramForm($admin, [], false, 'Form Telegram Validasi');
        $url = "/admin/forms/{$form->slug}/integrations/telegram";

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/telegram')
                ->where('form.id', $form->id)
                ->where('telegram.enabled', false)
                ->where('telegram.recipients', [])
                ->where('telegram.bot.configured', false)
                ->where('telegram.bot.active', false)
                ->where('logs', [])
            );

        $recipients = [
            [
                'chat_id' => '-1001234567890',
                'title' => 'Tim Haji',
                'type' => 'supergroup',
            ],
            [
                'chat_id' => '987654321',
                'title' => 'Admin Pribadi',
                'type' => 'private',
            ],
        ];

        // Belum ada bot global: mengaktifkan ditolak.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'recipients' => $recipients])
            ->assertSessionHasErrors('enabled');

        // Aktif tanpa chat tujuan ditolak.
        $this->configureBot();
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'recipients' => []])
            ->assertSessionHasErrors('recipients');

        // Chat ID tidak valid ditolak.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, [
                'enabled' => true,
                'recipients' => [
                    ['chat_id' => 'abc', 'title' => 'Bad', 'type' => 'group'],
                ],
            ])
            ->assertSessionHasErrors('recipients.0.chat_id');

        $this->actingAs($admin)
            ->from($url)
            ->put($url, [
                'enabled' => true,
                'recipients' => [
                    ['chat_id' => '-1001', 'title' => 'A', 'type' => 'group'],
                    ['chat_id' => '-1001', 'title' => 'B', 'type' => 'group'],
                ],
            ])
            ->assertSessionHasErrors();

        $form->refresh();
        $this->assertFalse($form->telegram_enabled);
        $this->assertNull($form->telegram_recipients);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_telegram_updated')->count());

        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'recipients' => $recipients])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi Telegram diaktifkan.');

        $form->refresh();
        $this->assertTrue($form->telegram_enabled);
        $this->assertEquals($recipients, $form->telegram_recipients);

        $log = ActivityLog::query()->where('action', 'form_telegram_updated')->latest('id')->firstOrFail();
        $this->assertEquals([
            'form_id' => $form->id,
            'telegram_enabled' => true,
            'recipients_count' => 2,
        ], $log->metadata);
        $this->assertStringNotContainsString('-1001234567890', json_encode($log->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_telegram_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.action_label', 'Memperbarui integrasi Telegram')
                ->where('activities.data.0.summary', 'Integrasi Telegram diaktifkan (2 tujuan).')
            );

        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => false, 'recipients' => []])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi Telegram disimpan (nonaktif).');

        $form->refresh();
        $this->assertFalse($form->telegram_enabled);
        $this->assertNull($form->telegram_recipients);

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_telegram_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.summary', 'Integrasi Telegram dinonaktifkan.')
            );

        // Schema/template tidak menyalin konfigurasi Telegram.
        $schemaJson = json_encode($form->currentVersion()->firstOrFail()->schema, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('telegram_enabled', $schemaJson);
        $this->assertStringNotContainsString('telegram_recipients', $schemaJson);

        $form->forceFill(['telegram_enabled' => true, 'telegram_recipients' => $recipients])->save();
        $templates = app(FormTemplateService::class);
        $template = $templates->createFromForm($form, $admin, 'Template Telegram');
        $newForm = $templates->createFormFromTemplate($template, $admin, 'Form Baru Dari Telegram');
        $newForm->refresh();
        $this->assertFalse($newForm->telegram_enabled);
        $this->assertNull($newForm->telegram_recipients);
    }

    public function test_discover_chats_deduplicates_and_handles_errors_without_leaking_token(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeTelegramForm($admin, [], false);
        $url = "/admin/forms/{$form->slug}/integrations/telegram/discover";

        $this->actingAs($admin)
            ->postJson($url)
            ->assertStatus(422)
            ->assertJsonValidationErrors('bot_token');

        $this->configureBot();

        $updates = [
            [
                'update_id' => 1,
                'message' => [
                    'chat' => [
                        'id' => 111,
                        'type' => 'private',
                        'first_name' => 'Budi',
                        'last_name' => 'Santoso',
                        'username' => 'budisantoso',
                    ],
                ],
            ],
            [
                'update_id' => 2,
                'message' => [
                    'chat' => [
                        'id' => -1001234567890,
                        'type' => 'supergroup',
                        'title' => 'Tim Haji',
                    ],
                ],
            ],
            [
                'update_id' => 3,
                'message' => [
                    'chat' => [
                        'id' => 111,
                        'type' => 'private',
                        'first_name' => 'Budi',
                        'username' => 'budisantoso',
                    ],
                ],
            ],
            [
                'update_id' => 4,
                'my_chat_member' => [
                    'chat' => [
                        'id' => -1009876543210,
                        'type' => 'group',
                        'title' => 'Tim Umroh',
                    ],
                ],
            ],
        ];

        $webhookConflict = false;
        Http::fake(function (HttpRequest $request) use ($updates, &$webhookConflict) {
            if (! str_contains($request->url(), '/getUpdates')) {
                return Http::response(['ok' => false], 404);
            }

            if ($webhookConflict) {
                return Http::response([
                    'ok' => false,
                    'description' => 'Conflict: can\'t use getUpdates method while webhook is active',
                ], 409);
            }

            return Http::response([
                'ok' => true,
                'result' => $updates,
            ], 200);
        });

        $response = $this->actingAs($admin)->postJson($url);

        $response->assertOk()
            ->assertJsonCount(3, 'data.chats')
            ->assertJsonPath('data.chats.0.chat_id', '111')
            ->assertJsonPath('data.chats.0.title', 'Budi Santoso')
            ->assertJsonPath('data.chats.0.type', 'private')
            ->assertJsonPath('data.chats.0.username', 'budisantoso')
            ->assertJsonPath('data.chats.1.chat_id', '-1001234567890')
            ->assertJsonPath('data.chats.1.title', 'Tim Haji')
            ->assertJsonPath('data.chats.2.chat_id', '-1009876543210')
            ->assertJsonPath('data.chats.2.title', 'Tim Umroh');
        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());

        $webhookConflict = true;

        $conflict = $this->actingAs($admin)->postJson($url);
        $conflict->assertStatus(422);
        $message = (string) $conflict->json('message');
        $this->assertStringContainsString('webhook', strtolower($message));
        $this->assertStringNotContainsString(self::TOKEN, $conflict->getContent());
    }

    public function test_test_notification_endpoint_uses_saved_token_and_returns_per_chat_results(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeTelegramForm($admin, [], false, 'Form Tes Telegram');
        $url = "/admin/forms/{$form->slug}/integrations/telegram/test";
        $payload = [
            'recipients' => [
                ['chat_id' => '111', 'title' => 'Admin Pribadi'],
                ['chat_id' => '-1001234567890', 'title' => 'Tim Haji'],
            ],
        ];

        $this->actingAs($admin)
            ->postJson($url, $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('telegram');

        $this->configureBot();
        $calls = [];

        Http::fake(function (HttpRequest $request) use (&$calls) {
            if (! str_contains($request->url(), '/sendMessage')) {
                return Http::response(['ok' => false], 404);
            }

            $data = $request->data();
            $calls[] = $data;
            $chatId = (string) ($data['chat_id'] ?? '');

            if ($chatId === '111') {
                return Http::response(['ok' => true, 'result' => ['message_id' => 5]], 200);
            }

            return Http::response([
                'ok' => false,
                'description' => 'Bad Request: chat not found',
            ], 400);
        });

        $response = $this->actingAs($admin)->postJson($url, $payload);

        $response->assertOk()
            ->assertJsonCount(2, 'data.results')
            ->assertJsonPath('data.results.0.chat_id', '111')
            ->assertJsonPath('data.results.0.ok', true)
            ->assertJsonPath('data.results.1.chat_id', '-1001234567890')
            ->assertJsonPath('data.results.1.ok', false);
        $this->assertStringContainsString('chat not found', (string) $response->json('data.results.1.error'));
        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());
        $this->assertCount(2, $calls);
        $this->assertStringContainsString('Form Builder Almira', (string) $calls[0]['text']);
        $this->assertStringContainsString('Form Tes Telegram', (string) $calls[0]['text']);

        $this->actingAs($admin)
            ->postJson($url, ['recipients' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recipients');
    }

    public function test_new_submission_queues_notification_job_and_pending_logs_only_for_created(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeTelegramForm($admin, [], false, 'Form Dispatch Telegram');
        $recipients = [
            ['chat_id' => '111', 'title' => 'Admin Pribadi', 'type' => 'private'],
            ['chat_id' => '-1001234567890', 'title' => 'Tim Haji', 'type' => 'supergroup'],
        ];

        Queue::fake();

        // Nonaktif: tidak ada job/log.
        $submission = app(SubmissionService::class)->submit(
            $form,
            $cs,
            ['fld_nama' => 'Nama Awal'],
            (string) Str::uuid(),
            '127.0.0.1',
        )['submission'];
        Queue::assertNotPushed(SendTelegramSubmissionNotification::class);

        // Aktif tetapi bot belum ada: tidak ada job/log.
        $form->forceFill(['telegram_enabled' => true, 'telegram_recipients' => $recipients])->save();
        app(SubmissionService::class)->submit($form, $cs, ['fld_nama' => 'Nama B'], (string) Str::uuid(), '127.0.0.1');
        Queue::assertNotPushed(SendTelegramSubmissionNotification::class);

        $this->configureBot();

        $key = (string) Str::uuid();
        $created = app(SubmissionService::class)->submit(
            $form,
            null,
            ['fld_nama' => 'Nama Tamu'],
            $key,
            '175.158.42.201',
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'Mozilla/5.0 Test',
            'https://www.umrohalmiratravel.com/diskon-umroh/',
        )['submission'];
        Queue::assertPushed(SendTelegramSubmissionNotification::class, 1);
        Queue::assertPushed(
            SendTelegramSubmissionNotification::class,
            fn (SendTelegramSubmissionNotification $job): bool => $job->submissionId === $created->id,
        );

        $logs = TelegramNotificationLog::query()
            ->where('submission_id', $created->id)
            ->orderBy('chat_id')
            ->get();
        $this->assertCount(2, $logs);
        $this->assertSame(
            ['-1001234567890', '111'],
            $logs->pluck('chat_id')->all(),
        );
        $this->assertSame(
            [TelegramNotificationLog::STATUS_PENDING, TelegramNotificationLog::STATUS_PENDING],
            $logs->pluck('status')->all(),
        );
        $this->assertSame([0, 0], $logs->pluck('attempts')->all());
        $this->assertNotNull($logs->firstWhere('chat_id', '-1001234567890')?->chat_title);

        // Retry idempotent tidak membuat log/job baru.
        app(SubmissionService::class)->submit(
            $form,
            null,
            ['fld_nama' => 'Nama Tamu'],
            $key,
            '175.158.42.201',
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'Mozilla/5.0 Test',
            'https://www.umrohalmiratravel.com/diskon-umroh/',
        );
        Queue::assertPushed(SendTelegramSubmissionNotification::class, 1);
        $this->assertSame(2, TelegramNotificationLog::query()->where('submission_id', $created->id)->count());

        // Edit submission tidak mengirim notifikasi Telegram baru.
        app(SubmissionRevisionService::class)->update($created, $cs, ['fld_nama' => 'Nama Edit'], 1);
        Queue::assertPushed(SendTelegramSubmissionNotification::class, 1);
    }

    public function test_telegram_job_sends_full_answers_and_retries_only_failed_recipients(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Lengkap', 'required' => true]),
            $this->textField('fld_catatan', 'catatan', ['label' => 'Catatan']),
        ], 'Form Isi Pesan Telegram');
        $form->forceFill([
            'telegram_enabled' => true,
            'telegram_recipients' => [
                ['chat_id' => '111', 'title' => 'Admin Pribadi', 'type' => 'private'],
                ['chat_id' => '-1001234567890', 'title' => 'Tim Haji', 'type' => 'supergroup'],
            ],
        ])->save();
        $this->configureBot();

        Queue::fake();
        $submission = app(SubmissionService::class)->submit(
            $form,
            null,
            [
                'fld_nama' => 'Budi <Test> & Co',
                'fld_catatan' => 'Jamaah prioritas',
            ],
            (string) Str::uuid(),
            '175.158.42.201',
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        )['submission'];

        $attemptsByChat = [];
        $sentTexts = [];

        Http::fake(function (HttpRequest $request) use (&$attemptsByChat, &$sentTexts) {
            if (! str_contains($request->url(), '/sendMessage')) {
                return Http::response(['ok' => false], 404);
            }

            $data = $request->data();
            $chatId = (string) ($data['chat_id'] ?? '');
            $attemptsByChat[$chatId] = ($attemptsByChat[$chatId] ?? 0) + 1;
            $sentTexts[$chatId][] = (string) ($data['text'] ?? '');

            if ($chatId === '111') {
                return Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200);
            }

            if (($attemptsByChat[$chatId] ?? 0) === 1) {
                return Http::response([
                    'ok' => false,
                    'description' => 'Internal Server Error',
                ], 500);
            }

            return Http::response(['ok' => true, 'result' => ['message_id' => 11]], 200);
        });

        $job = new SendTelegramSubmissionNotification($submission->id);

        try {
            $job->handle(app(TelegramApiClient::class), app(TelegramSubmissionNotifier::class));
            $this->fail('Job seharusnya melempar exception agar retry untuk kegagalan retryable.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
        }

        $sentLog = TelegramNotificationLog::query()
            ->where('submission_id', $submission->id)
            ->where('chat_id', '111')
            ->firstOrFail();
        $failedLog = TelegramNotificationLog::query()
            ->where('submission_id', $submission->id)
            ->where('chat_id', '-1001234567890')
            ->firstOrFail();

        $this->assertSame(TelegramNotificationLog::STATUS_SENT, $sentLog->status);
        $this->assertSame(1, $sentLog->attempts);
        $this->assertNotNull($sentLog->sent_at);
        $this->assertSame(TelegramNotificationLog::STATUS_FAILED, $failedLog->status);
        $this->assertSame(1, $failedLog->attempts);
        $this->assertStringContainsString('Internal Server Error', (string) $failedLog->error_message);

        $message = $sentTexts['111'][0];
        $this->assertStringContainsString('<b>Form Isi Pesan Telegram</b>', $message);
        $this->assertStringContainsString('Nama Lengkap', $message);
        $this->assertStringContainsString('Budi &lt;Test&gt; &amp; Co', $message);
        $this->assertStringNotContainsString('Budi <Test>', $message);
        $this->assertStringContainsString('Catatan', $message);
        $this->assertStringContainsString('Jamaah prioritas', $message);
        $this->assertStringNotContainsString('/submissions/', $message);
        $this->assertStringNotContainsString('Lihat detail submission', $message);
        $this->assertStringContainsString('Publik', $message);

        // Retry hanya mengirim ulang chat yang gagal.
        $job->handle(app(TelegramApiClient::class), app(TelegramSubmissionNotifier::class));

        $sentLog->refresh();
        $failedLog->refresh();
        $this->assertSame(1, $sentLog->attempts);
        $this->assertSame(TelegramNotificationLog::STATUS_SENT, $failedLog->status);
        $this->assertSame(2, $failedLog->attempts);
        $this->assertNull($failedLog->error_message);
        $this->assertNotNull($failedLog->sent_at);
        $this->assertSame(1, $attemptsByChat['111']);
        $this->assertSame(2, $attemptsByChat['-1001234567890']);
        $this->assertCount(2, $sentTexts['-1001234567890']);
    }

    public function test_admin_can_deactivate_and_reactivate_bot_with_fail_closed_behavior(): void
    {
        $admin = User::factory()->admin()->create();
        $recipients = [
            ['chat_id' => '111', 'title' => 'Admin Pribadi', 'type' => 'private'],
            ['chat_id' => '222', 'title' => 'Tim Haji', 'type' => 'group'],
            ['chat_id' => '333', 'title' => 'Arsip', 'type' => 'group'],
        ];
        $form = $this->makeTelegramForm($admin, $recipients, true, 'Form Toggle Bot');
        $statusUrl = route('admin.integrations.telegram.status');
        $editUrl = route('admin.integrations.telegram.edit');
        $formUrl = "/admin/forms/{$form->slug}/integrations/telegram";

        // Belum ada bot: status tidak dapat diubah.
        $this->actingAs($admin)
            ->from($editUrl)
            ->patch($statusUrl, ['active' => true])
            ->assertSessionHasErrors('active');
        $this->assertSame(0, TelegramBotSetting::query()->count());

        $this->configureBot();

        $this->actingAs($admin)
            ->patchJson($statusUrl, ['active' => 'maybe'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('active');

        Queue::fake();
        $submission = app(SubmissionService::class)->submit(
            $form,
            null,
            ['fld_nama' => 'Nama Awal'],
            (string) Str::uuid(),
            '127.0.0.1',
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        )['submission'];

        $logs = TelegramNotificationLog::query()
            ->where('submission_id', $submission->id)
            ->get()
            ->keyBy('chat_id');
        $this->assertCount(3, $logs);
        $logs['222']->forceFill([
            'status' => TelegramNotificationLog::STATUS_FAILED,
            'attempts' => 1,
            'error_message' => 'Retry sementara',
        ])->save();
        $logs['333']->forceFill([
            'status' => TelegramNotificationLog::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->from($editUrl)
            ->patch($statusUrl, ['active' => false])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Bot Telegram dinonaktifkan.');

        $setting = TelegramBotSetting::current();
        $this->assertFalse($setting->isEnabled());
        $this->assertTrue($setting->hasToken());
        $this->assertFalse($setting->canSend());
        $this->assertSame($admin->id, $setting->updated_by);

        $logs['111']->refresh();
        $logs['222']->refresh();
        $logs['333']->refresh();
        $this->assertSame(TelegramNotificationLog::STATUS_CANCELLED, $logs['111']->status);
        $this->assertSame('Bot Telegram dinonaktifkan.', $logs['111']->error_message);
        $this->assertSame(TelegramNotificationLog::STATUS_CANCELLED, $logs['222']->status);
        $this->assertSame(TelegramNotificationLog::STATUS_SENT, $logs['333']->status);
        $this->assertNull($logs['333']->error_message);

        $activity = ActivityLog::query()
            ->where('action', 'telegram_bot_status_updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertEquals([
            'active' => false,
            'bot_username' => 'almira_form_bot',
        ], $activity->metadata);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($activity->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/integrations/telegram')
                ->where('telegramBot.token_configured', true)
                ->where('telegramBot.active', false)
                ->where('telegramBot.bot_username', 'almira_form_bot')
            );

        $this->actingAs($admin)
            ->get($formUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/telegram')
                ->where('telegram.enabled', true)
                ->where('telegram.bot.configured', true)
                ->where('telegram.bot.active', false)
            );

        $this->actingAs($admin)
            ->postJson("$formUrl/discover")
            ->assertStatus(422)
            ->assertJsonValidationErrors('telegram');
        $this->actingAs($admin)
            ->postJson("$formUrl/test", ['recipients' => [['chat_id' => '111']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('telegram');

        $form->forceFill(['telegram_enabled' => false])->save();
        $this->actingAs($admin)
            ->from($formUrl)
            ->put($formUrl, [
                'enabled' => true,
                'recipients' => [['chat_id' => '111', 'title' => 'Admin Pribadi', 'type' => 'private']],
            ])
            ->assertSessionHasErrors('enabled');

        Queue::fake();
        $inactiveSubmission = app(SubmissionService::class)->submit(
            $form->refresh(),
            null,
            ['fld_nama' => 'Nama Nonaktif'],
            (string) Str::uuid(),
            '127.0.0.1',
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        )['submission'];
        Queue::assertNotPushed(SendTelegramSubmissionNotification::class);
        $this->assertSame(0, TelegramNotificationLog::query()->where('submission_id', $inactiveSubmission->id)->count());

        Http::fake();
        (new SendTelegramSubmissionNotification($submission->id))->handle(
            app(TelegramApiClient::class),
            app(TelegramSubmissionNotifier::class),
        );
        Http::assertNothingSent();
        $logs['111']->refresh();
        $this->assertSame(TelegramNotificationLog::STATUS_CANCELLED, $logs['111']->status);
        $this->assertSame('Bot Telegram dinonaktifkan.', $logs['111']->error_message);

        $this->actingAs($admin)
            ->from($editUrl)
            ->patch($statusUrl, ['active' => false])
            ->assertRedirect($editUrl)
            ->assertSessionHas('info', 'Bot Telegram sudah nonaktif.');
        $this->assertSame(1, ActivityLog::query()->where('action', 'telegram_bot_status_updated')->count());

        $this->actingAs($admin)
            ->from($editUrl)
            ->patch($statusUrl, ['active' => true])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Bot Telegram diaktifkan.');

        $setting->refresh();
        $this->assertTrue($setting->isEnabled());
        $this->assertTrue($setting->canSend());
        $this->assertSame(TelegramNotificationLog::STATUS_CANCELLED, $logs['111']->fresh()->status);

        $form->refresh()->forceFill(['telegram_enabled' => true])->save();
        Queue::fake();
        $activeSubmission = app(SubmissionService::class)->submit(
            $form->refresh(),
            null,
            ['fld_nama' => 'Nama Aktif Kembali'],
            (string) Str::uuid(),
            '127.0.0.1',
            'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
        )['submission'];
        Queue::assertPushed(SendTelegramSubmissionNotification::class, 1);
        $this->assertSame(3, TelegramNotificationLog::query()
            ->where('submission_id', $activeSubmission->id)
            ->where('status', TelegramNotificationLog::STATUS_PENDING)
            ->count());

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'telegram_bot_status_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.action_label', 'Mengubah status bot Telegram')
                ->where('activities.data.0.summary', 'Bot Telegram diaktifkan.')
                ->where('activities.data.1.summary', 'Bot Telegram dinonaktifkan.')
            );
    }

    public function test_admin_can_delete_bot_disables_forms_cancels_unsent_logs_and_keeps_history(): void
    {
        $admin = User::factory()->admin()->create();
        $recipients = [
            ['chat_id' => '111', 'title' => 'Admin Pribadi', 'type' => 'private'],
        ];
        $enabledForm = $this->makeTelegramForm($admin, $recipients, true, 'Form Hapus Bot Aktif');
        $disabledRecipients = [
            ['chat_id' => '222', 'title' => 'Tim Haji', 'type' => 'group'],
        ];
        $disabledForm = $this->makeTelegramForm($admin, $disabledRecipients, false, 'Form Hapus Bot Nonaktif');
        $this->configureBot();

        Queue::fake();
        $firstSubmission = app(SubmissionService::class)->submit(
            $enabledForm,
            null,
            ['fld_nama' => 'Nama Satu'],
            (string) Str::uuid(),
            '127.0.0.1',
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        )['submission'];
        $pendingLog = TelegramNotificationLog::query()
            ->where('submission_id', $firstSubmission->id)
            ->firstOrFail();

        $secondSubmission = app(SubmissionService::class)->submit(
            $enabledForm,
            null,
            ['fld_nama' => 'Nama Dua'],
            (string) Str::uuid(),
            '127.0.0.1',
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        )['submission'];
        $sentLog = TelegramNotificationLog::query()
            ->where('submission_id', $secondSubmission->id)
            ->firstOrFail();
        $sentLog->forceFill([
            'status' => TelegramNotificationLog::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now(),
        ])->save();

        $destroyUrl = route('admin.integrations.telegram.destroy');
        $editUrl = route('admin.integrations.telegram.edit');
        $formUrl = "/admin/forms/{$enabledForm->slug}/integrations/telegram";

        $this->actingAs($admin)
            ->from($editUrl)
            ->delete($destroyUrl, ['confirmation_name' => 'salah'])
            ->assertSessionHasErrors('confirmation_name');
        $this->actingAs($admin)
            ->from($editUrl)
            ->delete($destroyUrl, [])
            ->assertSessionHasErrors('confirmation_name');

        $this->assertSame(1, TelegramBotSetting::query()->count());
        $this->assertTrue($enabledForm->fresh()->telegram_enabled);
        $this->assertSame(TelegramNotificationLog::STATUS_PENDING, $pendingLog->fresh()->status);
        $this->assertSame(0, ActivityLog::query()->where('action', 'telegram_bot_deleted')->count());

        $this->actingAs($admin)
            ->from($editUrl)
            ->delete($destroyUrl, ['confirmation_name' => '@almira_form_bot'])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Bot Telegram dihapus.');

        $this->assertSame(0, TelegramBotSetting::query()->count());

        $enabledForm->refresh();
        $disabledForm->refresh();
        $this->assertFalse($enabledForm->telegram_enabled);
        $this->assertEquals($recipients, $enabledForm->telegram_recipients);
        $this->assertFalse($disabledForm->telegram_enabled);
        $this->assertEquals($disabledRecipients, $disabledForm->telegram_recipients);

        $pendingLog->refresh();
        $sentLog->refresh();
        $this->assertSame(TelegramNotificationLog::STATUS_CANCELLED, $pendingLog->status);
        $this->assertSame('Bot Telegram dihapus.', $pendingLog->error_message);
        $this->assertSame(0, $pendingLog->attempts);
        $this->assertSame(TelegramNotificationLog::STATUS_SENT, $sentLog->status);
        $this->assertNull($sentLog->error_message);

        $activity = ActivityLog::query()
            ->where('action', 'telegram_bot_deleted')
            ->firstOrFail();
        $this->assertEquals([
            'bot_username' => 'almira_form_bot',
            'bot_name' => 'Almira Bot',
            'disabled_forms_count' => 1,
        ], $activity->metadata);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($activity->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'telegram_bot_deleted']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.action_label', 'Menghapus bot Telegram')
                ->where('activities.data.0.summary', 'Bot Telegram dihapus (@almira_form_bot).')
            );

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/integrations/telegram')
                ->where('telegramBot.token_configured', false)
                ->where('telegramBot.active', false)
                ->where('telegramBot.token_hint', null)
                ->where('telegramBot.bot_username', null)
                ->where('telegramBot.bot_name', null)
            );

        $this->actingAs($admin)
            ->get($formUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/telegram')
                ->where('telegram.enabled', false)
                ->where('telegram.recipients.0.chat_id', '111')
                ->where('telegram.bot.configured', false)
                ->where('telegram.bot.active', false)
                ->where('logs.0.status', 'sent')
                ->where('logs.1.status', 'cancelled')
                ->where('logs.1.error_message', 'Bot Telegram dihapus.')
            );

        $this->actingAs($admin)
            ->from($formUrl)
            ->put($formUrl, ['enabled' => true, 'recipients' => $recipients])
            ->assertSessionHasErrors('enabled');

        Http::fake(function (HttpRequest $request) {
            if (! str_contains($request->url(), '/getMe')) {
                return Http::response(['ok' => false], 404);
            }

            return Http::response([
                'ok' => true,
                'result' => [
                    'id' => 123456790,
                    'is_bot' => true,
                    'first_name' => 'New Almira Bot',
                    'username' => 'new_almira_bot',
                ],
            ], 200);
        });

        (new SendTelegramSubmissionNotification($firstSubmission->id))->handle(
            app(TelegramApiClient::class),
            app(TelegramSubmissionNotifier::class),
        );
        Http::assertNothingSent();
        $pendingLog->refresh();
        $this->assertSame(TelegramNotificationLog::STATUS_CANCELLED, $pendingLog->status);
        $this->assertSame('Bot Telegram dihapus.', $pendingLog->error_message);

        Queue::fake();
        $newSubmission = app(SubmissionService::class)->submit(
            $enabledForm->refresh(),
            null,
            ['fld_nama' => 'Nama Setelah Hapus'],
            (string) Str::uuid(),
            '127.0.0.1',
            'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
        )['submission'];
        Queue::assertNotPushed(SendTelegramSubmissionNotification::class);
        $this->assertSame(0, TelegramNotificationLog::query()->where('submission_id', $newSubmission->id)->count());

        $this->actingAs($admin)
            ->from($editUrl)
            ->delete($destroyUrl, ['confirmation_name' => 'almira_form_bot'])
            ->assertSessionHasErrors(['confirmation_name' => 'Belum ada bot Telegram yang dikonfigurasi.']);

        $this->actingAs($admin)
            ->from($editUrl)
            ->put(route('admin.integrations.telegram.update'), ['bot_token' => self::TOKEN])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Token bot Telegram disimpan.');

        $reconfigured = TelegramBotSetting::current();
        $this->assertSame(1, TelegramBotSetting::query()->count());
        $this->assertSame('new_almira_bot', $reconfigured->bot_username);
        $this->assertTrue($reconfigured->is_active);
        $this->assertTrue($reconfigured->canSend());
    }
}
