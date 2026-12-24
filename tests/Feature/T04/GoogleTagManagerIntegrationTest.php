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

class GoogleTagManagerIntegrationTest extends T04TestCase
{
    private function makeFormWithGtm(User $admin, string $name = 'Form GTM Publik'): Form
    {
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], $name);

        $form->forceFill([
            'gtm_enabled' => true,
            'gtm_container_id' => 'GTM-AB12CD3',
        ])->save();

        return $form->refresh();
    }

    private function guestSubmit(Form $form, array $answers, string $guestToken, string $key): TestResponse
    {
        return $this->post(route('forms.submit', $form), [
            'answers' => $answers,
            'idempotency_key' => $key,
            'guest_token' => $guestToken,
        ]);
    }

    public function test_admin_can_configure_gtm_with_permission_validation_and_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form GTM Admin');

        $url = "/admin/forms/{$form->slug}/integrations/google-tag-manager";

        $this->assertContains(
            PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE,
            Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail()->permissionKeys(),
        );
        $this->assertNotContains(
            PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE,
            Role::query()->where('slug', Role::SLUG_CS)->firstOrFail()->permissionKeys(),
        );

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($cs)->get($url)->assertForbidden();
        $this->actingAs($cs)
            ->put($url, ['enabled' => true, 'container_id' => 'GTM-AB12CD3'])
            ->assertForbidden();
        $this->assertDatabaseHas('forms', [
            'id' => $form->id,
            'gtm_enabled' => false,
            'gtm_container_id' => null,
        ]);

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/google-tag-manager')
                ->where('form.id', $form->id)
                ->where('form.slug', $form->slug)
                ->where('form.name', 'Form GTM Admin')
                ->where('form.status', 'published')
                ->where('gtm.enabled', false)
                ->where('gtm.container_id', null)
                ->where('auth.can.manageGoogleTagManager', true)
            );

        // Container ID wajib saat integrasi diaktifkan.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'container_id' => ''])
            ->assertSessionHasErrors('container_id');

        foreach (['GTM-ABC123', 'GTM-AB12CD34', 'GTM-AB12CD!', 'XYZ-AB12CD3', 'GTM-AB12-CD'] as $invalid) {
            $this->actingAs($admin)
                ->from($url)
                ->put($url, ['enabled' => true, 'container_id' => $invalid])
                ->assertSessionHasErrors('container_id');
        }

        $this->assertDatabaseHas('forms', [
            'id' => $form->id,
            'gtm_enabled' => false,
            'gtm_container_id' => null,
        ]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_gtm_updated')->count());

        // ID dinormalisasi ke huruf kapital dan disimpan saat aktif.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => true, 'container_id' => ' gtm-ab12cd3 '])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi Google Tag Manager diaktifkan.');

        $form->refresh();
        $this->assertTrue($form->gtm_enabled);
        $this->assertSame('GTM-AB12CD3', $form->gtm_container_id);

        $firstLog = ActivityLog::query()
            ->where('action', 'form_gtm_updated')
            ->orderBy('id')
            ->firstOrFail();
        $this->assertSame($admin->id, $firstLog->user_id);
        $this->assertSame($form->id, $firstLog->subject_id);
        $this->assertSame([
            'form_id' => $form->id,
            'gtm_enabled' => true,
            'gtm_container_id' => 'GTM-AB12CD3',
        ], $firstLog->metadata);

        // Nonaktifkan: ID boleh tetap disimpan; validasi tetap berlaku untuk ID berisi.
        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => false, 'container_id' => 'gtm-ab12cd3'])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Integrasi Google Tag Manager disimpan (nonaktif).');

        $form->refresh();
        $this->assertFalse($form->gtm_enabled);
        $this->assertSame('GTM-AB12CD3', $form->gtm_container_id);

        $this->actingAs($admin)
            ->from($url)
            ->put($url, ['enabled' => false, 'container_id' => ''])
            ->assertRedirect($url)
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertFalse($form->gtm_enabled);
        $this->assertNull($form->gtm_container_id);

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_gtm_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.meta.total', 3)
                ->where('activities.data.0.action_label', 'Memperbarui integrasi Google Tag Manager')
                ->where('activities.data.0.summary', 'Integrasi Google Tag Manager dinonaktifkan.')
                ->where('activities.data.0.subject_type', 'form')
                ->where('activities.data.0.subject_url', '/admin/forms/'.$form->slug.'/builder')
            );
    }

    public function test_public_fill_has_gtm_snippet_and_safe_page_view_event_only_for_guest(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeFormWithGtm($admin, 'Form GTM Halaman');
        $expectedPageUrl = route('forms.fill', ['form' => $form->slug]);

        $guestResponse = $this->get($expectedPageUrl.'?utm_source=newsletter&utm_campaign=test');

        $guestResponse
            ->assertOk()
            ->assertSee('googletagmanager.com/gtm.js?id=', false)
            ->assertSee('googletagmanager.com/ns.html?id=GTM-AB12CD3', false)
            ->assertSee('GTM-AB12CD3', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', false)
                ->where('gtm.enabled', true)
                ->where('gtm.container_id', 'GTM-AB12CD3')
                ->where('gtm.submitted_event', null)
                ->where('gtm.page_view', function ($event) use ($form, $expectedPageUrl): bool {
                    $event = $event instanceof Collection ? $event->all() : $event;

                    if (! is_array($event) || array_keys($event) !== [
                        'event', 'event_id', 'form_id', 'form_slug', 'form_name', 'page_url',
                    ]) {
                        return false;
                    }

                    return $event['event'] === 'Almira.FormPageView'
                        && is_string($event['event_id'])
                        && Str::isUuid($event['event_id'])
                        && $event['form_id'] === $form->id
                        && $event['form_slug'] === $form->slug
                        && $event['form_name'] === 'Form GTM Halaman'
                        && $event['page_url'] === $expectedPageUrl
                        && ! str_contains($event['page_url'], '?');
                })
            );

        // Pengguna internal yang login tidak memuat snippet/event GTM.
        $this->actingAs($cs)
            ->get(route('forms.fill', $form))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('gtm', null)
            );

        // Halaman internal tidak memuat snippet GTM.
        $this->actingAs($admin)->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', false);
        $this->actingAs($admin)->get(route('admin.forms.preview', $form))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', false);
        $this->actingAs($admin)->get(route('admin.forms.index'))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', false);

        // Form dengan GTM nonaktif tidak memuat snippet dan tidak mengirim page view.
        $form->forceFill(['gtm_enabled' => false])->save();

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('gtm', null)
            );

        auth()->logout();

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('googletagmanager.com', false);
    }

    public function test_guest_submitted_event_is_emitted_once_only_for_created_submission_and_never_for_internal_user(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form GTM Submit');

        $guestToken = (string) Str::uuid();

        // GTM nonaktif: submission berhasil tetapi tidak ada event.
        $this->guestSubmit($form, ['fld_nama' => 'Rahasia Awal'], $guestToken, (string) Str::uuid())
            ->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertSessionMissing('gtm_submitted_event');

        $form->forceFill([
            'gtm_enabled' => true,
            'gtm_container_id' => 'GTM-AB12CD3',
        ])->save();

        // Validasi gagal: tidak ada event.
        $this->guestSubmit($form, [], $guestToken, (string) Str::uuid())
            ->assertSessionHasErrors('answers.fld_nama')
            ->assertSessionMissing('gtm_submitted_event');

        $key = (string) Str::uuid();

        $submitResponse = $this->guestSubmit($form, ['fld_nama' => 'Nama Rahasia'], $guestToken, $key)
            ->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form berhasil dikirim.')
            ->assertSessionHas('gtm_submitted_event');

        /** @var array<string, mixed>|null $flashedEvent */
        $flashedEvent = $this->app['session.store']->get('gtm_submitted_event');
        $this->assertIsArray($flashedEvent);
        $this->assertSame([
            'event', 'event_id', 'form_id', 'form_slug', 'form_name', 'page_url',
        ], array_keys($flashedEvent));
        $this->assertSame('Almira.FormSubmitted', $flashedEvent['event']);
        $this->assertIsString($flashedEvent['event_id']);
        $this->assertTrue(Str::isUuid($flashedEvent['event_id']));
        $this->assertSame($form->id, $flashedEvent['form_id']);
        $this->assertSame($form->slug, $flashedEvent['form_slug']);
        $this->assertSame('Form GTM Submit', $flashedEvent['form_name']);
        $this->assertSame(route('forms.fill', ['form' => $form->slug]), $flashedEvent['page_url']);
        $this->assertStringNotContainsString('Rahasia', json_encode($flashedEvent, JSON_THROW_ON_ERROR));

        $eventId = $flashedEvent['event_id'];

        // Halaman sukses memuat container GTM untuk memproses event, tanpa page view baru.
        $successUrl = route('forms.fill', ['form' => $form, 'submitted' => 1]);

        $this->get($successUrl)
            ->assertOk()
            ->assertSee('googletagmanager.com/gtm.js?id=', false)
            ->assertSee('GTM-AB12CD3', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('gtm.enabled', true)
                ->where('gtm.container_id', 'GTM-AB12CD3')
                ->where('gtm.page_view', null)
                ->where('gtm.submitted_event', function ($event) use ($eventId, $form): bool {
                    $event = $event instanceof Collection ? $event->all() : $event;

                    return is_array($event)
                        && array_keys($event) === ['event', 'event_id', 'form_id', 'form_slug', 'form_name', 'page_url']
                        && $event['event'] === 'Almira.FormSubmitted'
                        && $event['event_id'] === $eventId
                        && $event['form_id'] === $form->id
                        && $event['form_slug'] === $form->slug
                        && $event['form_name'] === 'Form GTM Submit'
                        && $event['page_url'] === route('forms.fill', ['form' => $form->slug]);
                })
            );

        // Reload halaman sukses tidak mengirim ulang event.
        $this->get($successUrl)
            ->assertOk()
            ->assertDontSee($eventId, false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('gtm.page_view', null)
                ->where('gtm.submitted_event', null)
            );

        // Retry idempotent (status existing) tidak mengirim event.
        $this->guestSubmit($form, ['fld_nama' => 'Nama Rahasia'], $guestToken, $key)
            ->assertRedirect($successUrl)
            ->assertSessionHas('info', 'Form ini sudah dikirim sebelumnya.')
            ->assertSessionMissing('gtm_submitted_event');

        // Pengguna login yang submit tidak mengirim event GTM.
        $this->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Nama CS'],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionMissing('gtm_submitted_event');

        $this->assertSame(3, Submission::query()->count());
    }

    public function test_gtm_settings_are_not_in_form_schema_or_copied_from_template(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeFormWithGtm($admin, 'Form GTM Template');

        $schemaJson = json_encode($form->currentVersion()->firstOrFail()->schema, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('gtm_enabled', $schemaJson);
        $this->assertStringNotContainsString('gtm_container_id', $schemaJson);

        $templates = app(FormTemplateService::class);
        $template = $templates->createFromForm($form, $admin, 'Template GTM');
        $newForm = $templates->createFormFromTemplate($template, $admin, 'Form Baru Dari GTM');

        $this->assertFalse($newForm->gtm_enabled);
        $this->assertNull($newForm->gtm_container_id);
    }
}
