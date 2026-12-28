<?php

namespace Tests\Feature\T04;

use App\Jobs\SendN8nWebhook;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\N8nDelivery;
use App\Models\User;
use App\Services\FormTemplateService;
use App\Services\N8nPayloadBuilder;
use App\Services\N8nWebhookClient;
use App\Services\SubmissionService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class N8nIntegrationTest extends T04TestCase
{
    private const WEBHOOK_URL = 'https://n8n.example.com/webhook/almira-form';

    private function configureN8n(
        Form $form,
        bool $enabled = true,
        ?string $url = self::WEBHOOK_URL,
        ?string $secret = 'secret-n8n-test-token-1234567890',
    ): Form {
        $form->forceFill([
            'n8n_enabled' => $enabled,
            'n8n_webhook_url' => $url,
            'n8n_secret' => $secret,
        ])->save();

        return $form->refresh();
    }

    public function test_admin_configures_n8n_webhook_secret_once_and_validation(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form n8n Config');
        $editUrl = route('admin.forms.n8n.edit', $form);
        $updateUrl = route('admin.forms.n8n.update', $form);

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/n8n')
                ->where('form.slug', $form->slug)
                ->where('n8n.enabled', false)
                ->where('n8n.webhook_url', null)
                ->where('n8n.webhook_configured', false)
                ->where('n8n.secret_configured', false)
                ->where('n8n.secret_hint', null)
                ->where('n8n.secret_once', null)
                ->where('deliveries', [])
            );

        $invalidPayloads = [
            [['enabled' => true, 'webhook_url' => null], 'webhook_url'],
            [['enabled' => true, 'webhook_url' => ''], 'webhook_url'],
            [['enabled' => false, 'webhook_url' => 'http://n8n.example.com/webhook/abc'], 'webhook_url'],
            [['enabled' => true, 'webhook_url' => 'https://localhost/webhook/abc'], 'webhook_url'],
            [['enabled' => true, 'webhook_url' => 'https://127.0.0.1/webhook/abc'], 'webhook_url'],
            [['enabled' => true, 'webhook_url' => 'https://192.168.1.10/webhook/abc'], 'webhook_url'],
            [['enabled' => true, 'webhook_url' => 'https://user:pass@n8n.example.com/webhook/abc'], 'webhook_url'],
            [['enabled' => true, 'webhook_url' => 'https://n8n.example.com/webhook/abc def'], 'webhook_url'],
            [['enabled' => 'ya', 'webhook_url' => self::WEBHOOK_URL], 'enabled'],
        ];

        foreach ($invalidPayloads as [$payload, $errorKey]) {
            $this->actingAs($admin)
                ->from($editUrl)
                ->put($updateUrl, $payload)
                ->assertSessionHasErrors($errorKey);
        }

        $this->assertDatabaseCount('n8n_deliveries', 0);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_n8n_updated')->count());

        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, [
                'enabled' => true,
                'webhook_url' => ' '.self::WEBHOOK_URL.' ',
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi n8n diaktifkan.');

        $form->refresh();
        $this->assertTrue($form->n8n_enabled);
        $this->assertSame(self::WEBHOOK_URL, $form->n8n_webhook_url);
        $secret = $form->n8n_secret;
        $this->assertIsString($secret);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $secret);

        $rawSecret = DB::table('forms')->where('id', $form->id)->value('n8n_secret');
        $this->assertIsString($rawSecret);
        $this->assertNotSame($secret, $rawSecret);
        $this->assertStringNotContainsString($secret, $rawSecret);

        $log = ActivityLog::query()->where('action', 'form_n8n_updated')->firstOrFail();
        $this->assertEquals([
            'form_id' => $form->id,
            'n8n_enabled' => true,
            'webhook_configured' => true,
            'secret_generated' => true,
        ], $log->metadata);
        $this->assertStringNotContainsString($secret, json_encode($log->metadata, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString(self::WEBHOOK_URL, json_encode($log->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/n8n')
                ->where('n8n.enabled', true)
                ->where('n8n.webhook_url', self::WEBHOOK_URL)
                ->where('n8n.webhook_configured', true)
                ->where('n8n.secret_configured', true)
                ->where('n8n.secret_hint', '••••••'.substr($secret, -4))
                ->where('n8n.secret_once', $secret)
            );

        // Secret hanya ditampilkan sekali.
        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertDontSee($secret, false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/n8n')
                ->where('n8n.secret_once', null)
                ->where('n8n.secret_hint', '••••••'.substr($secret, -4))
            );

        // Menyimpan ulang tanpa perubahan tidak membuat secret baru.
        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, [
                'enabled' => true,
                'webhook_url' => self::WEBHOOK_URL,
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Integrasi n8n diaktifkan.');

        $form->refresh();
        $this->assertSame($secret, $form->n8n_secret);
        $latestLog = ActivityLog::query()->where('action', 'form_n8n_updated')->latest('id')->firstOrFail();
        $this->assertFalse($latestLog->metadata['secret_generated'] ?? true);

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_n8n_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.action_label', 'Memperbarui integrasi n8n')
                ->where('activities.data.0.summary', 'Integrasi n8n diaktifkan.')
            );

        // Menonaktifkan integrasi menyimpan URL dan secret, tetapi status nonaktif.
        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, [
                'enabled' => false,
                'webhook_url' => self::WEBHOOK_URL,
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Integrasi n8n disimpan (nonaktif).');

        $form->refresh();
        $this->assertFalse($form->n8n_enabled);
        $this->assertSame(self::WEBHOOK_URL, $form->n8n_webhook_url);
        $this->assertSame($secret, $form->n8n_secret);

        // Buat ulang secret: secret lama diganti dan hanya dikembalikan sekali lewat JSON.
        $rotateResponse = $this->actingAs($admin)
            ->postJson(route('admin.forms.n8n.secret', $form))
            ->assertOk();
        $newSecret = $rotateResponse->json('data.secret');
        $hint = $rotateResponse->json('data.secret_hint');
        $this->assertIsString($newSecret);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $newSecret);
        $this->assertNotSame($secret, $newSecret);
        $this->assertIsString($hint);
        $this->assertSame('••••••'.substr($newSecret, -4), $hint);
        $form->refresh();
        $this->assertSame($newSecret, $form->n8n_secret);
        $rotatedLog = ActivityLog::query()->where('action', 'form_n8n_updated')->latest('id')->firstOrFail();
        $this->assertTrue($rotatedLog->metadata['secret_rotated'] ?? false);
        $this->assertStringNotContainsString($newSecret, json_encode($rotatedLog->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_n8n_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.summary', 'Secret webhook n8n diperbarui.')
                ->where('activities.data.1.summary', 'Integrasi n8n dinonaktifkan.')
            );

        // Konfigurasi n8n tidak ikut tersalin ke form dari template.
        $templates = app(FormTemplateService::class);
        $template = $templates->createFromForm($form, $admin, 'Template n8n');
        $newForm = $templates->createFormFromTemplate($template, $admin, 'Form Dari Template n8n');
        $newForm->refresh();
        $this->assertFalse($newForm->n8n_enabled);
        $this->assertNull($newForm->n8n_webhook_url);
        $this->assertNull($newForm->n8n_secret);

        // Form model tidak membocorkan secret saat diserialisasi.
        $this->assertArrayNotHasKey('n8n_secret', $form->toArray());
    }

    public function test_new_submission_dispatches_n8n_payload_job_and_only_created(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Lengkap', 'required' => true]),
            $this->selectField('fld_paket', 'paket', ['label' => 'Paket']),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'Berkas']),
            $this->textField('fld_tersembunyi', 'tersembunyi', [
                'label' => 'Catatan Khusus',
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [
                        ['fieldId' => 'fld_paket', 'operator' => 'eq', 'value' => 'reguler'],
                    ],
                ],
            ]),
        ], 'Form Payload n8n');
        $version = $this->publishedVersion($form);
        $this->configureN8n($form);
        $file = $this->createStoredFile($version, 'fld_berkas', $cs, 'ktp-jamaah.pdf', 'application/pdf', 54321);

        Queue::fake();
        $key = (string) Str::uuid();
        $submission = app(SubmissionService::class)->submit(
            $form,
            $cs,
            [
                'fld_nama' => 'Budi Santoso',
                'fld_paket' => 'premium',
                'fld_berkas' => [(string) $file->id],
                'fld_tersembunyi' => 'Tidak boleh tampil',
            ],
            $key,
            '175.158.42.201',
            null,
            'Mozilla/5.0 Test',
            'https://daftar.almiratravel.co.id/form-payload-n8n',
        )['submission'];

        Queue::assertPushed(SendN8nWebhook::class, 1);
        $delivery = N8nDelivery::query()->sole();
        $this->assertSame($form->id, $delivery->form_id);
        $this->assertSame($submission->id, $delivery->submission_id);
        $this->assertSame('submission.created', $delivery->event);
        $this->assertSame(N8nDelivery::STATUS_PENDING, $delivery->status);
        $this->assertSame(0, $delivery->attempts);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $delivery->event_id);

        // Retry idempotent tidak membuat delivery/job baru.
        app(SubmissionService::class)->submit(
            $form,
            $cs,
            [
                'fld_nama' => 'Budi Santoso',
                'fld_paket' => 'premium',
                'fld_berkas' => [(string) $file->id],
                'fld_tersembunyi' => 'Tidak boleh tampil',
            ],
            $key,
            '175.158.42.201',
            null,
            'Mozilla/5.0 Test',
            'https://daftar.almiratravel.co.id/form-payload-n8n',
        );
        Queue::assertPushed(SendN8nWebhook::class, 1);
        $this->assertSame(1, N8nDelivery::query()->count());

        $requests = [];
        Http::fake(function (HttpRequest $request) use (&$requests) {
            $requests[] = $request;

            return Http::response(['ok' => true], 200);
        });

        (new SendN8nWebhook($delivery->id))->handle(
            app(N8nWebhookClient::class),
            app(N8nPayloadBuilder::class),
        );

        $delivery->refresh();
        $this->assertSame(N8nDelivery::STATUS_SENT, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(200, $delivery->response_status);
        $this->assertNull($delivery->error_message);
        $this->assertNotNull($delivery->sent_at);

        $this->assertCount(1, $requests);
        $request = $requests[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::WEBHOOK_URL, $request->url());
        $this->assertSame('secret-n8n-test-token-1234567890', $request->header('X-Almira-Token')[0] ?? null);
        $this->assertSame('FormBuilderAlmira-N8n/1.0', $request->header('User-Agent')[0] ?? null);

        $payload = $request->data();
        $this->assertSame('submission.created', $payload['event']);
        $this->assertSame($delivery->event_id, $payload['event_id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $payload['sent_at']);
        $this->assertSame([
            'id' => $form->id,
            'slug' => $form->slug,
            'name' => 'Form Payload n8n',
            'form_version_no' => 1,
        ], $payload['form']);
        $this->assertSame($submission->id, $payload['submission']['id']);
        $this->assertSame(1, $payload['submission']['current_revision_no']);
        $this->assertSame($cs->name, $payload['submission']['respondent']);
        $this->assertSame($cs->id, $payload['submission']['respondent_user_id']);
        $this->assertFalse($payload['submission']['is_guest']);
        $this->assertSame('https://daftar.almiratravel.co.id/form-payload-n8n', $payload['submission']['page_url']);

        $answers = collect($payload['answers'])->keyBy('key');
        $this->assertArrayHasKey('nama', $answers->all());
        $this->assertSame('fld_nama', $answers['nama']['field_id']);
        $this->assertSame('Nama Lengkap', $answers['nama']['label']);
        $this->assertSame('text', $answers['nama']['type']);
        $this->assertSame('Budi Santoso', $answers['nama']['value']);
        $this->assertSame('Budi Santoso', $answers['nama']['display']);
        $this->assertSame('premium', $answers['paket']['value']);
        $this->assertSame('Premium', $answers['paket']['display']);
        $this->assertSame([(string) $file->id], $answers['berkas']['value']);
        $this->assertSame('ktp-jamaah.pdf', $answers['berkas']['display']);
        $this->assertArrayNotHasKey('tersembunyi', $answers->all());
        $this->assertStringNotContainsString('Tidak boleh tampil', json_encode($payload, JSON_THROW_ON_ERROR));

        $this->assertSame([[
            'field_id' => 'fld_berkas',
            'file_id' => $file->id,
            'original_name' => 'ktp-jamaah.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 54321,
        ]], $payload['files']);

        // Tidak ada jawaban/token di activity log.
        $activity = ActivityLog::query()->where('action', 'submission_submitted')->firstOrFail();
        $activityJson = json_encode($activity->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Budi Santoso', $activityJson);
        $this->assertStringNotContainsString('secret-n8n-test-token', $activityJson);
    }

    public function test_n8n_retry_permanent_failure_disable_resend_and_test_ping(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Retry n8n');
        $this->configureN8n($form);
        $editUrl = route('admin.forms.n8n.edit', $form);
        $updateUrl = route('admin.forms.n8n.update', $form);

        $requests = [];
        $statuses = [500, 200, 422];
        Http::fake(function (HttpRequest $request) use (&$requests, &$statuses) {
            $requests[] = [
                'url' => $request->url(),
                'token' => $request->header('X-Almira-Token')[0] ?? null,
                'payload' => $request->data(),
            ];

            $status = array_shift($statuses) ?? 200;

            return Http::response(['ok' => $status >= 200 && $status < 300], $status);
        });

        Queue::fake();
        $first = app(SubmissionService::class)->submit(
            $form,
            null,
            ['fld_nama' => 'Nama Satu'],
            (string) Str::uuid(),
            '127.0.0.1',
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        )['submission'];
        $firstDelivery = N8nDelivery::query()->where('submission_id', $first->id)->sole();

        try {
            (new SendN8nWebhook($firstDelivery->id))->handle(
                app(N8nWebhookClient::class),
                app(N8nPayloadBuilder::class),
            );
            $this->fail('Kegagalan 500 seharusnya dilempar agar queue retry.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('secret-n8n-test-token', $exception->getMessage());
        }

        $firstDelivery->refresh();
        $this->assertSame(N8nDelivery::STATUS_FAILED, $firstDelivery->status);
        $this->assertSame(1, $firstDelivery->attempts);
        $this->assertSame(500, $firstDelivery->response_status);
        $this->assertSame('Webhook n8n mengembalikan HTTP 500.', $firstDelivery->error_message);

        (new SendN8nWebhook($firstDelivery->id))->handle(
            app(N8nWebhookClient::class),
            app(N8nPayloadBuilder::class),
        );
        $firstDelivery->refresh();
        $this->assertSame(N8nDelivery::STATUS_SENT, $firstDelivery->status);
        $this->assertSame(2, $firstDelivery->attempts);
        $this->assertSame(200, $firstDelivery->response_status);
        $this->assertNull($firstDelivery->error_message);
        $this->assertNotNull($firstDelivery->sent_at);
        $this->assertCount(2, $requests);
        $this->assertSame($requests[0]['payload']['event_id'], $requests[1]['payload']['event_id']);

        // 4xx permanen tidak di-retry.
        $second = app(SubmissionService::class)->submit(
            $form,
            null,
            ['fld_nama' => 'Nama Dua'],
            (string) Str::uuid(),
            '127.0.0.1',
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        )['submission'];
        $secondDelivery = N8nDelivery::query()->where('submission_id', $second->id)->sole();
        (new SendN8nWebhook($secondDelivery->id))->handle(
            app(N8nWebhookClient::class),
            app(N8nPayloadBuilder::class),
        );
        $secondDelivery->refresh();
        $this->assertSame(N8nDelivery::STATUS_FAILED, $secondDelivery->status);
        $this->assertSame(1, $secondDelivery->attempts);
        $this->assertSame(422, $secondDelivery->response_status);
        $this->assertSame('Webhook n8n mengembalikan HTTP 422.', $secondDelivery->error_message);
        $this->assertCount(3, $requests);

        // Nonaktifkan integrasi membatalkan delivery pending dan job tidak mengirim.
        $third = app(SubmissionService::class)->submit(
            $form,
            null,
            ['fld_nama' => 'Nama Tiga'],
            (string) Str::uuid(),
            '127.0.0.1',
            'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
        )['submission'];
        $thirdDelivery = N8nDelivery::query()->where('submission_id', $third->id)->sole();
        $this->assertSame(N8nDelivery::STATUS_PENDING, $thirdDelivery->status);

        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, ['enabled' => false, 'webhook_url' => self::WEBHOOK_URL])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Integrasi n8n disimpan (nonaktif).');

        $thirdDelivery->refresh();
        $this->assertSame(N8nDelivery::STATUS_CANCELLED, $thirdDelivery->status);
        $this->assertSame('Integrasi n8n dinonaktifkan.', $thirdDelivery->error_message);

        (new SendN8nWebhook($thirdDelivery->id))->handle(
            app(N8nWebhookClient::class),
            app(N8nPayloadBuilder::class),
        );
        $this->assertCount(3, $requests);

        // Resend saat nonaktif ditolak.
        $this->actingAs($admin)
            ->from($editUrl)
            ->post(route('admin.forms.n8n.resend', [$form, $firstDelivery]))
            ->assertRedirect($editUrl)
            ->assertSessionHas('error');
        $this->assertSame(3, N8nDelivery::query()->count());

        // Aktifkan kembali lalu kirim ulang manual: delivery baru + event_id baru.
        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, ['enabled' => true, 'webhook_url' => self::WEBHOOK_URL])
            ->assertRedirect($editUrl);

        Queue::fake();
        $this->actingAs($admin)
            ->from($editUrl)
            ->post(route('admin.forms.n8n.resend', [$form, $firstDelivery]))
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Pengiriman ulang webhook n8n dijadwalkan.');

        Queue::assertPushed(SendN8nWebhook::class, 1);
        $resent = N8nDelivery::query()->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($firstDelivery->id, $resent->id);
        $this->assertSame($first->id, $resent->submission_id);
        $this->assertSame('submission.created', $resent->event);
        $this->assertNotSame($firstDelivery->event_id, $resent->event_id);
        $this->assertSame(N8nDelivery::STATUS_PENDING, $resent->status);
        $this->assertSame(4, N8nDelivery::query()->count());

        // Test ping memakai secret dan mengembalikan hasil; tidak membuat delivery.
        $beforeTestPing = N8nDelivery::query()->count();
        $ping = $this->actingAs($admin)
            ->postJson(route('admin.forms.n8n.test', $form))
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.status', 200)
            ->assertJsonPath('data.error', null);
        $this->assertSame($beforeTestPing, N8nDelivery::query()->count());

        $lastRequest = $requests[array_key_last($requests)];
        $this->assertSame('test.ping', $lastRequest['payload']['event']);
        $this->assertSame($form->id, $lastRequest['payload']['form']['id']);
        $this->assertSame('secret-n8n-test-token-1234567890', $lastRequest['token']);
        $this->assertArrayNotHasKey('answers', $lastRequest['payload']);
        $this->assertStringNotContainsString('secret-n8n-test-token', $ping->getContent());
    }
}
