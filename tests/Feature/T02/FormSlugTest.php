<?php

namespace Tests\Feature\T02;

use App\Models\Form;
use App\Models\User;
use App\Services\FormPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormSlugTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    public function test_form_slug_is_generated_from_name_and_unique_for_duplicates(): void
    {
        $admin = User::factory()->admin()->create();

        $first = $this->createFormViaService($admin, 'Form Pendaftaran Haji 2026');
        $second = $this->createFormViaService($admin, '  form   pendaftaran haji 2026 ');
        $third = $this->createFormViaService($admin, '!!!');
        $fourth = $this->createFormViaService($admin, '???');

        $this->assertSame('form-pendaftaran-haji-2026', $first->slug);
        $this->assertSame('form-pendaftaran-haji-2026-2', $second->slug);
        $this->assertSame('form', $third->slug);
        $this->assertSame('form-2', $fourth->slug);
        $this->assertSame(4, Form::query()->count());
    }

    public function test_reserved_top_level_slugs_are_avoided_and_static_routes_remain_accessible(): void
    {
        $admin = User::factory()->admin()->create();

        $loginForm = $this->createFormViaService($admin, 'Login');
        $adminForm = $this->createFormViaService($admin, 'Admin');
        $submissionsForm = $this->createFormViaService($admin, 'Submissions');
        $duplicate = $this->createFormViaService($admin, 'Login');

        $this->assertSame('login-form', $loginForm->slug);
        $this->assertSame('admin-form', $adminForm->slug);
        $this->assertSame('submissions-form', $submissionsForm->slug);
        $this->assertSame('login-form-2', $duplicate->slug);
        $this->assertTrue(Form::isReservedSlug('login'));
        $this->assertTrue(Form::isReservedSlug('admin'));
        $this->assertFalse(Form::isReservedSlug('login-form'));
        $this->assertSame('/login-form', parse_url(route('forms.fill', $loginForm), PHP_URL_PATH));

        // Route statis tetap menang dan tidak ditangkap route /{form}.
        $this->get('/login')->assertOk();
        $this->get('/forgot-password')->assertOk();

        // Form dengan nama reserved tetap bisa diakses lewat slug aman.
        $draft = $this->workingDraft($loginForm);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        app(FormPublisher::class)->publish($loginForm, $draft->id, $admin);

        $this->get('/login-form')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('form.slug', 'login-form')
            );

        $this->get('/forms/login-form')
            ->assertRedirect('/login-form');
    }

    public function test_form_routes_and_payloads_use_slug_instead_of_numeric_id(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->createFormViaService($admin, 'Form Request Private');

        $draft = $this->workingDraft($form);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        $form->refresh();

        $this->assertSame('form-request-private', $form->slug);
        $this->assertSame('/form-request-private', parse_url(route('forms.fill', $form), PHP_URL_PATH));
        $this->assertSame('/forms/form-request-private/submissions', parse_url(route('forms.submissions.index', $form), PHP_URL_PATH));
        $this->assertSame('/admin/forms/form-request-private/builder', parse_url(route('admin.forms.builder', $form), PHP_URL_PATH));
        $this->assertSame('/admin/forms/form-request-private/preview', parse_url(route('admin.forms.preview', $form), PHP_URL_PATH));
        $this->assertSame('/admin/forms/form-request-private/category', parse_url(route('admin.forms.category.update', $form), PHP_URL_PATH));

        $this->actingAs($cs)
            ->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/index')
                ->where('forms.0.slug', 'form-request-private')
            );

        $this->actingAs($cs)
            ->get('/form-request-private')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('form.slug', 'form-request-private')
            );

        // URL lama /forms/{slug} dan /forms/{slug}/fill dialihkan ke /{slug}
        // sambil mempertahankan query string (mis. embed/submitted).
        $legacy = $this->actingAs($cs)->get('/forms/form-request-private?embed=1&submitted=1');
        $legacy->assertStatus(301);
        $legacy->assertRedirect('/form-request-private?embed=1&submitted=1');

        $legacyFill = $this->actingAs($cs)->get('/forms/form-request-private/fill?submitted=1');
        $legacyFill->assertStatus(301);
        $legacyFill->assertRedirect('/form-request-private?submitted=1');

        $this->actingAs($cs)
            ->get('/forms/form-request-private/submissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/submissions/index')
                ->where('form.slug', 'form-request-private')
            );

        $this->actingAs($admin)
            ->get('/admin/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/index')
                ->where('forms.0.slug', 'form-request-private')
            );

        $this->actingAs($admin)
            ->get('/admin/forms/form-request-private/builder')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/builder')
                ->where('form.slug', 'form-request-private')
            );

        $this->actingAs($admin)
            ->get('/admin/forms/form-request-private/preview')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/preview')
                ->where('form.slug', 'form-request-private')
            );

        // URL angka lama tidak lagi dipakai sebagai identitas form.
        $this->actingAs($cs)->get('/forms/'.$form->id.'/fill')->assertNotFound();
        $this->actingAs($cs)->get('/forms/'.$form->id.'/submissions')->assertNotFound();
        $this->actingAs($admin)->get('/admin/forms/'.$form->id.'/builder')->assertNotFound();
        $this->actingAs($admin)->get('/admin/forms/'.$form->id.'/preview')->assertNotFound();
    }
}
