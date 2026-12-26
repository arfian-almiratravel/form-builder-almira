<?php

namespace Tests\Feature\T04;

use App\Models\File;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class FormEmbedTest extends T04TestCase
{
    private const FRAME_POLICY = "frame-ancestors 'self' https://almiratravel.co.id https://*.almiratravel.co.id https://umrohalmiratravel.com https://*.umrohalmiratravel.com";

    /**
     * @return list<array<string, mixed>>
     */
    private function embedFields(): array
    {
        return [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => false,
                'maxFiles' => 1,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
        ];
    }

    private function makeEmbedForm(User $admin, string $name = 'Form Embed Jamaah'): Form
    {
        $form = $this->publishFields($admin, $this->embedFields(), $name);

        $form->forceFill([
            'gtm_enabled' => true,
            'gtm_container_id' => 'GTM-AB12CD3',
            'meta_pixel_enabled' => true,
            'meta_pixel_id' => '123456789012345',
        ])->save();

        return $form->refresh();
    }

    /**
     * @param  array<string, mixed>  $answers
     * @param  array<string, mixed>  $extra
     */
    private function submitEmbed(Form $form, array $answers, string $guestToken, ?string $key = null, array $extra = []): TestResponse
    {
        return $this->post(route('forms.submit', $form), array_merge([
            'answers' => $answers,
            'idempotency_key' => $key ?? (string) Str::uuid(),
            'guest_token' => $guestToken,
            'website' => '',
        ], $extra));
    }

    public function test_embed_page_props_header_and_no_tracking_scripts_for_guest_only(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeEmbedForm($admin);
        $embedUrl = route('forms.fill', ['form' => $form, 'embed' => 1]);

        $embed = $this->get($embedUrl);

        $embed->assertOk()
            ->assertHeader('Content-Security-Policy', self::FRAME_POLICY)
            ->assertHeaderMissing('X-Frame-Options')
            ->assertDontSee('connect.facebook.net', false)
            ->assertDontSee('googletagmanager.com', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('form.slug', $form->slug)
                ->where('submitted', false)
                ->where('draft', null)
                ->where('files', [])
                ->where('upgradeNotice', null)
                ->where('embed.submitted_event', null)
                ->where('embed.meta_submit_event', 'Almira.FormSubmitted')
                ->where('gtm', null)
                ->where('metaPixel', null)
            );

        // Mode standalone tetap memuat integrasi GTM/Meta Pixel seperti sebelumnya.
        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertHeader('Content-Security-Policy', self::FRAME_POLICY)
            ->assertHeaderMissing('X-Frame-Options')
            ->assertSee('googletagmanager.com/gtm.js?id=', false)
            ->assertSee('GTM-AB12CD3', false)
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('embed', null)
                ->where('gtm.enabled', true)
                ->where('metaPixel.enabled', true)
                ->where('metaPixel.submit_event', 'Almira.FormSubmitted')
                ->where('metaPixel.page_view', true)
            );

        // Pilihan event submit (Opsi B) ikut terkirim ke props embed & standalone.
        $form->forceFill(['meta_pixel_submit_event' => 'Lead'])->save();

        $this->get($embedUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('embed.meta_submit_event', 'Lead')
                ->where('metaPixel', null)
            );

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('metaPixel.submit_event', 'Lead')
                ->where('embed', null)
            );

        // Mode embed untuk staf login tetap tamu: tanpa draft dan tanpa integrasi form.
        $this->actingAs($cs)
            ->get($embedUrl)
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false)
            ->assertDontSee('googletagmanager.com', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('draft', null)
                ->where('files', [])
                ->where('embed.submitted_event', null)
                ->where('gtm', null)
                ->where('metaPixel', null)
            );

        // Form draft/arsip tetap 404 di mode embed.
        $draftForm = $this->createFormViaService($admin, 'Form Embed Draft');
        $this->get(route('forms.fill', ['form' => $draftForm, 'embed' => 1]))->assertNotFound();
    }

    public function test_embed_submit_is_always_guest_and_sends_event_once_for_created_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeEmbedForm($admin);
        $guestToken = (string) Str::uuid();
        $successUrl = route('forms.fill', ['form' => $form, 'submitted' => 1, 'embed' => 1]);

        // Validasi gagal tidak membuat submission/event.
        $this->submitEmbed($form, [], $guestToken, null, ['embed' => true])
            ->assertSessionHasErrors('answers.fld_nama')
            ->assertSessionMissing('embed_submitted_event')
            ->assertSessionMissing('gtm_submitted_event')
            ->assertSessionMissing('meta_pixel_submitted_event');

        // Honeypot terisi ditolak tanpa event.
        $this->submitEmbed($form, ['fld_nama' => 'Bot'], $guestToken, null, [
            'embed' => true,
            'website' => 'https://spam.example',
        ])->assertSessionHasErrors('website')
            ->assertSessionMissing('embed_submitted_event');

        // guest_token wajib untuk submit mode embed.
        $this->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Tanpa Token'],
            'idempotency_key' => (string) Str::uuid(),
            'embed' => true,
        ])->assertSessionHasErrors('guest_token');

        $this->assertSame(0, Submission::query()->count());

        // Staf yang login pun tercatat sebagai tamu saat submit mode embed.
        $key = (string) Str::uuid();
        $response = $this->actingAs($cs)->submitEmbed($form, ['fld_nama' => 'Nama Rahasia'], $guestToken, $key, ['embed' => true]);

        $response->assertRedirect($successUrl)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form berhasil dikirim.')
            ->assertSessionHas('embed_submitted_event')
            ->assertSessionMissing('gtm_submitted_event')
            ->assertSessionMissing('meta_pixel_submitted_event');

        $submission = Submission::query()->firstOrFail();
        $this->assertNull($submission->created_by);
        $this->assertSame($guestToken, $submission->guest_token);
        $this->assertSame(1, $submission->current_revision_no);

        /** @var array<string, mixed>|null $flashed */
        $flashed = $this->app['session.store']->get('embed_submitted_event');
        $this->assertIsArray($flashed);
        $this->assertSame(['event', 'event_id', 'form_id', 'form_slug', 'form_name'], array_keys($flashed));
        $this->assertSame('Almira.FormSubmitted', $flashed['event']);
        $this->assertIsString($flashed['event_id']);
        $this->assertTrue(Str::isUuid($flashed['event_id']));
        $this->assertSame($form->id, $flashed['form_id']);
        $this->assertSame($form->slug, $flashed['form_slug']);
        $this->assertSame('Form Embed Jamaah', $flashed['form_name']);
        $this->assertStringNotContainsString('Nama Rahasia', json_encode($flashed, JSON_THROW_ON_ERROR));

        $eventId = $flashed['event_id'];

        // Halaman sukses embed mengonsumsi event sekali, tanpa script tracking iframe.
        $this->get($successUrl)
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false)
            ->assertDontSee('googletagmanager.com', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('gtm', null)
                ->where('metaPixel', null)
                ->where('embed.submitted_event', function ($event) use ($eventId, $form): bool {
                    $event = $event instanceof Collection ? $event->all() : $event;

                    return is_array($event)
                        && $event === [
                            'event' => 'Almira.FormSubmitted',
                            'event_id' => $eventId,
                            'form_id' => $form->id,
                            'form_slug' => $form->slug,
                            'form_name' => 'Form Embed Jamaah',
                        ];
                })
            );

        // Reload halaman sukses tidak membawa event lagi.
        $this->get($successUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('embed.submitted_event', null)
            );

        // Retry idempotent tidak mengirim event baru.
        $this->actingAs($cs)
            ->submitEmbed($form, ['fld_nama' => 'Nama Rahasia'], $guestToken, $key, ['embed' => true])
            ->assertRedirect($successUrl)
            ->assertSessionHas('info', 'Form ini sudah dikirim sebelumnya.')
            ->assertSessionMissing('embed_submitted_event');

        $this->assertSame(1, Submission::query()->count());
    }

    public function test_embed_file_upload_forces_guest_even_when_logged_in(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeEmbedForm($admin);
        $version = $this->publishedVersion($form);
        $guestToken = (string) Str::uuid();

        $embedUpload = $this->actingAs($cs)->post('/files', [
            'file' => $this->makeUploadedJpeg('berkas-embed.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'guest_token' => $guestToken,
            'embed' => '1',
        ], ['Accept' => 'application/json']);

        $embedUpload->assertCreated()
            ->assertJsonPath('data.file.original_name', 'berkas-embed.jpg');

        $file = File::query()->firstOrFail();
        $this->assertNull($file->uploaded_by);
        $this->assertSame($guestToken, $file->guest_token);
        $this->assertStringContainsString('/guest-files/'.$file->id.'?', (string) $embedUpload->json('data.file.preview_url'));

        // Mode embed tanpa guest_token tetap ditolak.
        $this->actingAs($cs)->post('/files', [
            'file' => $this->makeUploadedJpeg('tanpa-token.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'embed' => '1',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guest_token');

        // Upload biasa oleh user login tetap tercatat sebagai milik user.
        $normalUpload = $this->actingAs($cs)->post('/files', [
            'file' => $this->makeUploadedJpeg('berkas-internal.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ], ['Accept' => 'application/json']);

        $normalUpload->assertCreated();
        $normalFile = File::query()->latest('id')->firstOrFail();
        $this->assertSame($cs->id, $normalFile->uploaded_by);
        $this->assertNull($normalFile->guest_token);
    }

    public function test_stateless_embed_submit_and_file_upload_work_for_cross_domain_iframe(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeEmbedForm($admin, 'Form Embed Lintas Domain');
        $version = $this->publishedVersion($form);
        $guestToken = (string) Str::uuid();
        $key = (string) Str::uuid();
        $pageUrl = 'https://www.umrohalmiratravel.com/test-form/';
        $payload = [
            'answers' => ['fld_nama' => 'Nama Lintas Domain'],
            'idempotency_key' => $key,
            'guest_token' => $guestToken,
            'website' => '',
            'page_url' => $pageUrl,
        ];

        // Endpoint stateless: meski ada sesi login, selalu tamu; tanpa flash sesi.
        $response = $this->actingAs($cs)
            ->withServerVariables([
                'REMOTE_ADDR' => '175.158.42.201',
                'HTTP_USER_AGENT' => 'Mozilla/5.0 CrossDomain Test',
            ])
            ->postJson(route('forms.embed.submit', $form), $payload);

        $response->assertOk()
            ->assertJsonPath('data.status', 'created')
            ->assertJsonPath('data.submitted_event.event', 'Almira.FormSubmitted')
            ->assertJsonPath('data.submitted_event.form_id', $form->id)
            ->assertJsonPath('data.submitted_event.form_slug', $form->slug)
            ->assertJsonPath('data.submitted_event.form_name', 'Form Embed Lintas Domain')
            ->assertJsonStructure([
                'data' => [
                    'status',
                    'submission_id',
                    'submitted_event' => ['event', 'event_id', 'form_id', 'form_slug', 'form_name'],
                ],
            ])
            ->assertSessionMissing('embed_submitted_event');

        $this->assertTrue(Str::isUuid((string) $response->json('data.submitted_event.event_id')));
        $this->assertStringNotContainsString('Nama Lintas Domain', $response->getContent());

        $submission = Submission::query()->firstOrFail();
        $this->assertNull($submission->created_by);
        $this->assertSame($guestToken, $submission->guest_token);
        $this->assertSame('175.158.42.201', $submission->submitter_ip);
        $this->assertSame('Mozilla/5.0 CrossDomain Test', $submission->submitter_user_agent);
        $this->assertSame($pageUrl, $submission->submitter_page_url);

        // Retry idempotent mengembalikan existing tanpa event baru.
        $retry = $this->actingAs($cs)->postJson(route('forms.embed.submit', $form), $payload);
        $retry->assertOk()
            ->assertJsonPath('data.status', 'existing')
            ->assertJsonPath('data.submitted_event', null);
        $this->assertSame(1, Submission::query()->count());

        // Validasi gagal/honeypot mengembalikan 422 JSON dan tidak membuat submission.
        $this->postJson(route('forms.embed.submit', $form), [
            'answers' => [],
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors('answers.fld_nama');

        $this->postJson(route('forms.embed.submit', $form), [
            'answers' => ['fld_nama' => 'Bot'],
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => (string) Str::uuid(),
            'website' => 'https://spam.example',
        ])->assertStatus(422)->assertJsonValidationErrors('website');

        $this->postJson(route('forms.embed.submit', $form), [
            'answers' => ['fld_nama' => 'Tanpa Token'],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonValidationErrors('guest_token');

        // Upload file embed stateless: selalu tamu dan mengembalikan signed URL.
        $upload = $this->actingAs($cs)->post(route('files.embed.store'), [
            'file' => $this->makeUploadedJpeg('embed-cross.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'guest_token' => $guestToken,
        ], ['Accept' => 'application/json']);

        $upload->assertCreated();
        $file = File::query()->firstOrFail();
        $this->assertNull($file->uploaded_by);
        $this->assertSame($guestToken, $file->guest_token);
        $this->assertStringContainsString('/guest-files/'.$file->id.'?', (string) $upload->json('data.file.preview_url'));

        $this->post(route('files.embed.store'), [
            'file' => $this->makeUploadedJpeg('tanpa-token.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guest_token');
    }

    public function test_embed_success_ignores_malformed_or_other_form_submitted_event(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeEmbedForm($admin);
        $other = $this->publishFields($admin, $this->embedFields(), 'Form Embed Lain');

        $this->withSession([
            'embed_submitted_event' => [
                'event' => 'Almira.FormSubmitted',
                'event_id' => (string) Str::uuid(),
                'form_id' => $other->id,
                'form_slug' => $other->slug,
                'form_name' => $other->name,
            ],
        ])->get(route('forms.fill', ['form' => $form, 'submitted' => 1, 'embed' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('embed.submitted_event', null)
            );

        $this->withSession([
            'embed_submitted_event' => ['event' => 'Almira.FormSubmitted', 'event_id' => 'bukan-uuid'],
        ])->get(route('forms.fill', ['form' => $form, 'submitted' => 1, 'embed' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('embed.submitted_event', null)
            );
    }
}
