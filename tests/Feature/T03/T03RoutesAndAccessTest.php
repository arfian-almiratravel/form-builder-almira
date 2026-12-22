<?php

namespace Tests\Feature\T03;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class T03RoutesAndAccessTest extends T03TestCase
{
    public function test_t03_route_names_and_paths_match_contract(): void
    {
        $expected = [
            'regions.index' => 'regions/{level}',
            'forms.index' => 'forms',
            'forms.fill' => 'forms/{form}',
            'forms.draft.save' => 'forms/{form}/draft',
            'forms.submit' => 'forms/{form}/submit',
            'files.store' => 'files',
            'files.show' => 'files/{file}',
            'files.download' => 'files/{file}/download',
            'submissions.show' => 'submissions/{submission}',
        ];

        $router = app('router');

        foreach ($expected as $name => $uri) {
            $this->assertTrue($router->has($name), "Route [{$name}] is missing.");
            $this->assertSame($uri, $router->getRoutes()->getByName($name)?->uri());
        }
    }

    public function test_guests_are_rejected_on_all_new_endpoints(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['required' => true]),
        ]);
        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $this->publishedVersion($form)->id,
            'created_by' => $admin->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '66666666-6666-4666-8666-666666666666',
        ]);

        $this->get('/regions/province')->assertRedirect(route('login'));
        $this->getJson('/regions/province')->assertUnauthorized();
        $this->get('/forms')->assertRedirect(route('login'));
        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('draft', null)
                ->where('files', [])
                ->where('submitted', false)
            );
        $this->put(route('forms.draft.save', $form), ['answers' => []])->assertRedirect(route('login'));
        $this->post(route('forms.submit', $form), ['answers' => [], 'idempotency_key' => 'x'])
            ->assertSessionHasErrors('idempotency_key');
        $this->post('/files', [], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file', 'field_id', 'form_version_id']);
        $this->get('/files/1')->assertRedirect(route('login'));
        $this->get('/files/1/download')->assertRedirect(route('login'));
        $this->get(route('submissions.show', $submission))->assertRedirect(route('login'));
    }

    public function test_inactive_user_is_rejected_from_new_endpoints(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->get('/regions/province')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->assertGuest();
    }

    public function test_submission_show_stub_renders_for_authenticated_users_and_404_when_missing(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['required' => true]),
        ]);
        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $this->publishedVersion($form)->id,
            'created_by' => $cs->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '77777777-7777-4777-8777-777777777777',
        ]);

        foreach ([$cs, $admin] as $user) {
            $this->actingAs($user)->get(route('submissions.show', $submission))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('submissions/show')
                    ->where('submission.id', $submission->id)
                );
        }

        $this->actingAs($cs)->get('/submissions/999999')->assertNotFound();
        $this->actingAs($cs)->get('/submissions/abc')->assertNotFound();
    }

    public function test_forms_index_and_fill_work_for_cs_and_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['required' => true]),
        ]);

        foreach ([$cs, $admin] as $user) {
            $this->actingAs($user)->get('/forms')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('forms/index')->has('forms', 1));

            $this->actingAs($user)->get(route('forms.fill', $form))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('forms/fill'));
        }
    }
}
