<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Services\FormTemplateService;
use App\Support\PermissionCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class MetaPixelIntegrationTest extends T04TestCase
{
    private const PIXEL_ID = '123456789012345';

    private function makeFormWithMetaPixel(User $admin, string $name = 'Form Meta Pixel'): Form
    {
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], $name);

        $form->forceFill([
            'meta_pixel_enabled' => true,
            'meta_pixel_id' => self::PIXEL_ID,
        ])->save();

        return $form->refresh();
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function guestSubmit(Form $form, array $answers, string $guestToken, string $key): TestResponse
    {
        return $this->post(route('forms.submit', $form), [
            'answers' => $answers,
            'idempotency_key' => $key,
            'guest_token' => $guestToken,
        ]);
    }

    public function test_admin_can_configure_meta_pixel_with_permission_validation_and_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Meta Pixel Admin');

        $url = "/admin/forms/{$form->slug}/integrations/meta-pixel";

        $this->assertContains(
            PermissionCatalog::META_PIXEL_MANAGE,
            Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail()->permissionKeys(),
        );
        $this->assertNotContains(
            PermissionCatalog::META_PIXEL_MANAGE,
            Role::query()->where('slug', Role::SLUG_CS)->firstOrFail()->permissionKeys(),
        );

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($cs)->get($url)->assertForbidden();
        $this->actingAs($cs)
            ->put($url, ['enabled' => true, 'pixel_id' => self::PIXEL_ID])
            ->assertForbidden();
        $this->assertDatabaseHas('forms', [
            'id' => $form->id,
            'meta_pixel_enabled' => false,
            'meta_pixel_id' => null,
        ]);

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/meta-pixel')
                ->where('form.id', $form->id)
                ->where('form.slug', $form->slug)
                ->where('form.name', 'Form Meta Pixel Admin')
                ->where('form.status', 'published')
                ->where('metaPixel.enabled', false)
                ->where('metaPixel.pixel_id', null)
                ->where('metaPixel.submit_event', 'Almira.FormSubmitted')
                ->where('auth.can.manageMetaPixel', true)
            );

        // Pixel ID wajib saat aktif.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'pixel_id' => ''])
            ->assertSessionHasErrors('pixel_id');

        foreach (['123', '123456789', '123456789012345678901', '1234567890abc', '12345-67890'] as $invalid) {
            $this->actingAs($admin)
                ->from($url)
                ->put($url, ['enabled' => true, 'pixel_id' => $invalid])
                ->assertSessionHasErrors('pixel_id');
        }

        // Saat nonaktif, Pixel ID yang tidak valid tetap ditolak bila diisi.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => false, 'pixel_id' => 'abc'])
            ->assertSessionHasErrors('pixel_id');

        $this->assertDatabaseHas('forms', [
            'id' => $form->id,
            'meta_pixel_enabled' => false,
            'meta_pixel_id' => null,
        ]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_meta_pixel_updated')->count());

        // Simpan aktif: trim dan simpan digit.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'pixel_id' => ' '.self::PIXEL_ID.' '])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi Meta Pixel diaktifkan.');

        $form->refresh();
        $this->assertTrue($form->meta_pixel_enabled);
        $this->assertSame(self::PIXEL_ID, $form->meta_pixel_id);

        $firstLog = ActivityLog::query()
            ->where('action', 'form_meta_pixel_updated')
            ->orderBy('id')
            ->firstOrFail();
        $this->assertSame($admin->id, $firstLog->user_id);
        $this->assertSame($form->id, $firstLog->subject_id);
        $this->assertEquals([
            'form_id' => $form->id,
            'meta_pixel_enabled' => true,
            'meta_pixel_id' => self::PIXEL_ID,
            'meta_pixel_submit_event' => 'Almira.FormSubmitted',
        ], $firstLog->metadata);

        // Nonaktifkan tetap menyimpan ID valid.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => false, 'pixel_id' => self::PIXEL_ID])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi Meta Pixel disimpan (nonaktif).');

        $form->refresh();
        $this->assertFalse($form->meta_pixel_enabled);
        $this->assertSame(self::PIXEL_ID, $form->meta_pixel_id);

        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => false, 'pixel_id' => ''])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertFalse($form->meta_pixel_enabled);
        $this->assertNull($form->meta_pixel_id);

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_meta_pixel_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.meta.total', 3)
                ->where('activities.data.0.action_label', 'Memperbarui integrasi Meta Pixel')
                ->where('activities.data.0.summary', 'Integrasi Meta Pixel dinonaktifkan.')
                ->where('activities.data.0.subject_type', 'form')
                ->where('activities.data.0.subject_url', '/admin/forms/'.$form->slug.'/builder')
            );
    }

    public function test_public_fill_loads_meta_pixel_only_for_guest_and_page_view_not_on_success(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeFormWithMetaPixel($admin, 'Form Meta Pixel Halaman');
        $publicUrl = route('forms.fill', ['form' => $form->slug]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false);

        $guestResponse = $this->get($publicUrl.'?utm_source=newsletter');

        $guestResponse
            ->assertOk()
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertSee('fbq(\'init\', "'.self::PIXEL_ID.'")', false)
            ->assertSee('facebook.com/tr?id='.self::PIXEL_ID, false)
            ->assertSee('ev=PageView', false)
            ->assertDontSee("fbq('track', 'PageView')", false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', false)
                ->where('metaPixel.enabled', true)
                ->where('metaPixel.pixel_id', self::PIXEL_ID)
                ->where('metaPixel.submit_event', 'Almira.FormSubmitted')
                ->where('metaPixel.page_view', true)
                ->where('metaPixel.submitted_event', null)
            );

        // Pengguna internal login tidak memuat Pixel.
        $this->actingAs($cs)
            ->get(route('forms.fill', $form))
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('metaPixel', null)
            );

        // Halaman internal tidak memuat Pixel.
        $this->actingAs($admin)->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false);
        $this->actingAs($admin)->get(route('admin.forms.preview', $form))
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false);
        $this->actingAs($admin)->get(route('admin.forms.index'))
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false);

        // Integrasi nonaktif tidak memuat Pixel.
        $form->forceFill(['meta_pixel_enabled' => false])->save();
        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertDontSee('connect.facebook.net', false)
            ->assertInertia(fn (Assert $page) => $page->where('metaPixel', null));

        // GTM dan Meta Pixel boleh dimuat berdampingan.
        $form->forceFill([
            'meta_pixel_enabled' => true,
            'meta_pixel_id' => self::PIXEL_ID,
            'gtm_enabled' => true,
            'gtm_container_id' => 'GTM-AB12CD3',
        ])->save();

        auth()->logout();

        $this->get($publicUrl)
            ->assertOk()
            ->assertSee('googletagmanager.com/gtm.js?id=', false)
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertSee('ev=PageView', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('gtm.enabled', true)
                ->where('metaPixel.enabled', true)
                ->where('metaPixel.page_view', true)
            );

        // Halaman sukses tetap memuat base code untuk event submit, tanpa PageView.
        $this->get(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertOk()
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertSee('fbq(\'init\', "'.self::PIXEL_ID.'")', false)
            ->assertDontSee('facebook.com/tr?id='.self::PIXEL_ID, false)
            ->assertDontSee('ev=PageView', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('metaPixel.enabled', true)
                ->where('metaPixel.page_view', false)
                ->where('metaPixel.submitted_event', null)
                ->where('gtm.page_view', null)
            );
    }

    public function test_meta_pixel_submitted_event_is_sent_once_only_for_created_guest_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Meta Pixel Submit');
        $guestToken = (string) Str::uuid();

        // Integrasi nonaktif: submit sukses tetapi tidak ada event.
        $this->guestSubmit($form, ['fld_nama' => 'Rahasia Awal'], $guestToken, (string) Str::uuid())
            ->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertSessionMissing('meta_pixel_submitted_event')
            ->assertSessionMissing('gtm_submitted_event');

        $form->forceFill([
            'meta_pixel_enabled' => true,
            'meta_pixel_id' => self::PIXEL_ID,
            'gtm_enabled' => true,
            'gtm_container_id' => 'GTM-AB12CD3',
        ])->save();

        // Validasi gagal tidak mengirim event.
        $this->guestSubmit($form, [], $guestToken, (string) Str::uuid())
            ->assertSessionHasErrors('answers.fld_nama')
            ->assertSessionMissing('meta_pixel_submitted_event')
            ->assertSessionMissing('gtm_submitted_event');

        $key = (string) Str::uuid();
        $submitResponse = $this->guestSubmit($form, ['fld_nama' => 'Nama Rahasia'], $guestToken, $key)
            ->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('gtm_submitted_event')
            ->assertSessionHas('meta_pixel_submitted_event');

        /** @var array<string, mixed>|null $flashedEvent */
        $flashedEvent = $this->app['session.store']->get('meta_pixel_submitted_event');
        $this->assertIsArray($flashedEvent);
        $this->assertSame([
            'event', 'event_id', 'form_id', 'form_slug', 'form_name',
        ], array_keys($flashedEvent));
        $this->assertSame('Almira.FormSubmitted', $flashedEvent['event']);
        $this->assertIsString($flashedEvent['event_id']);
        $this->assertTrue(Str::isUuid($flashedEvent['event_id']));
        $this->assertSame($form->id, $flashedEvent['form_id']);
        $this->assertSame($form->slug, $flashedEvent['form_slug']);
        $this->assertSame('Form Meta Pixel Submit', $flashedEvent['form_name']);
        $this->assertStringNotContainsString('Rahasia', json_encode($flashedEvent, JSON_THROW_ON_ERROR));

        /** @var array<string, mixed>|null $gtmFlashed */
        $gtmFlashed = $this->app['session.store']->get('gtm_submitted_event');
        $this->assertIsArray($gtmFlashed);
        $this->assertNotSame($gtmFlashed['event_id'], $flashedEvent['event_id']);

        $eventId = $flashedEvent['event_id'];
        $successUrl = route('forms.fill', ['form' => $form, 'submitted' => 1]);

        $this->get($successUrl)
            ->assertOk()
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertDontSee('ev=PageView', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('metaPixel.enabled', true)
                ->where('metaPixel.pixel_id', self::PIXEL_ID)
                ->where('metaPixel.page_view', false)
                ->where('metaPixel.submitted_event', function ($event) use ($eventId, $form): bool {
                    $event = $event instanceof Collection ? $event->all() : $event;

                    return is_array($event)
                        && array_keys($event) === ['event', 'event_id', 'form_id', 'form_slug', 'form_name']
                        && $event['event'] === 'Almira.FormSubmitted'
                        && $event['event_id'] === $eventId
                        && $event['form_id'] === $form->id
                        && $event['form_slug'] === $form->slug
                        && $event['form_name'] === 'Form Meta Pixel Submit';
                })
                ->where('gtm.page_view', null)
                ->where('gtm.submitted_event.event', 'Almira.FormSubmitted')
            );

        // Reload halaman sukses tidak mengirim ulang event.
        $this->get($successUrl)
            ->assertOk()
            ->assertDontSee($eventId, false)
            ->assertDontSee('ev=PageView', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('metaPixel.page_view', false)
                ->where('metaPixel.submitted_event', null)
                ->where('gtm.submitted_event', null)
            );

        // Retry idempotent tidak mengirim event.
        $this->guestSubmit($form, ['fld_nama' => 'Nama Rahasia'], $guestToken, $key)
            ->assertRedirect($successUrl)
            ->assertSessionHas('info', 'Form ini sudah dikirim sebelumnya.')
            ->assertSessionMissing('meta_pixel_submitted_event')
            ->assertSessionMissing('gtm_submitted_event');

        // Submit user login tidak mengirim event.
        $this->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Nama CS'],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()
            ->assertSessionMissing('meta_pixel_submitted_event')
            ->assertSessionMissing('gtm_submitted_event');

        $this->assertSame(3, Submission::query()->count());
    }

    public function test_meta_pixel_settings_are_not_in_form_schema_or_copied_from_template(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeFormWithMetaPixel($admin, 'Form Meta Pixel Template');

        $schemaJson = json_encode($form->currentVersion()->firstOrFail()->schema, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('meta_pixel_enabled', $schemaJson);
        $this->assertStringNotContainsString('meta_pixel_id', $schemaJson);
        $this->assertStringNotContainsString('meta_pixel_submit_event', $schemaJson);

        $templates = app(FormTemplateService::class);
        $template = $templates->createFromForm($form, $admin, 'Template Meta Pixel');
        $newForm = $templates->createFormFromTemplate($template, $admin, 'Form Baru Dari Meta Pixel');

        $this->assertFalse($newForm->meta_pixel_enabled);
        $this->assertNull($newForm->meta_pixel_id);
        $this->assertSame('Almira.FormSubmitted', $newForm->fresh()?->meta_pixel_submit_event);
    }

    public function test_meta_pixel_submit_event_selection_validation_and_props(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeFormWithMetaPixel($admin, 'Form Meta Pixel Event');
        $url = "/admin/forms/{$form->slug}/integrations/meta-pixel";

        $this->assertSame('Almira.FormSubmitted', $form->meta_pixel_submit_event);

        foreach (['PageView', 'NotAnEvent', 'lead'] as $invalid) {
            $this->actingAs($admin)
                ->from($url)
                ->put($url, [
                    'enabled' => true,
                    'pixel_id' => self::PIXEL_ID,
                    'submit_event' => $invalid,
                ])
                ->assertSessionHasErrors('submit_event');
        }

        $this->actingAs($admin)
            ->from($url)
            ->put($url, [
                'enabled' => true,
                'pixel_id' => self::PIXEL_ID,
                'submit_event' => 'Lead',
            ])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertSame('Lead', $form->meta_pixel_submit_event);

        $log = ActivityLog::query()
            ->where('action', 'form_meta_pixel_updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertEquals([
            'form_id' => $form->id,
            'meta_pixel_enabled' => true,
            'meta_pixel_id' => self::PIXEL_ID,
            'meta_pixel_submit_event' => 'Lead',
        ], $log->metadata);

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_meta_pixel_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.summary', 'Integrasi Meta Pixel diaktifkan (ID '.self::PIXEL_ID.', event Lead).')
            );

        // Form yang sudah menyimpan event Lead mengirim prop submit_event ke halaman publik.
        auth()->logout();
        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('metaPixel.enabled', true)
                ->where('metaPixel.submit_event', 'Lead')
                ->where('metaPixel.page_view', true)
            );

        // Mengirim PUT tanpa submit_event mempertahankan event tersimpan.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, [
                'enabled' => false,
                'pixel_id' => self::PIXEL_ID,
            ])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertSame('Lead', $form->meta_pixel_submit_event);
        $this->assertFalse($form->meta_pixel_enabled);

        // Event standar non-submit yang tersedia di Opsi B juga valid.
        foreach (['Purchase', 'AddPaymentInfo', 'CompleteRegistration', 'Subscribe'] as $event) {
            $this->actingAs($admin)
                ->from($url)
                ->put($url, [
                    'enabled' => true,
                    'pixel_id' => self::PIXEL_ID,
                    'submit_event' => $event,
                ])
                ->assertRedirect($url)
                ->assertSessionHasNoErrors();

            $this->assertSame($event, $form->refresh()->meta_pixel_submit_event);
        }

        $this->actingAs($admin)
            ->from($url)
            ->put($url, [
                'enabled' => true,
                'pixel_id' => self::PIXEL_ID,
                'submit_event' => 'Almira.FormSubmitted',
            ])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors();

        $this->assertSame('Almira.FormSubmitted', $form->refresh()->meta_pixel_submit_event);
    }
}
