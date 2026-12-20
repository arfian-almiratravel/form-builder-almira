<?php

namespace Tests\Feature\T04;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionAccessAndCountTest extends T04TestCase
{
    public function test_submission_route_names_paths_and_order_match_contract(): void
    {
        $expected = [
            'submissions.index' => ['GET', 'submissions'],
            'submissions.export' => ['GET', 'submissions/export'],
            'submissions.show' => ['GET', 'submissions/{submission}'],
            'submissions.edit' => ['GET', 'submissions/{submission}/edit'],
            'submissions.update' => ['PUT', 'submissions/{submission}'],
            'submissions.destroy' => ['DELETE', 'submissions/{submission}'],
            'submissions.restore' => ['POST', 'submissions/{submission}/restore'],
        ];

        $router = app('router');

        foreach ($expected as $name => [$method, $uri]) {
            $route = $router->getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route [{$name}] is missing.");
            $this->assertSame($uri, $route->uri());
            $this->assertContains($method, $route->methods());
        }

        $uris = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'submissions')) {
                $uris[] = $route->uri();
            }
        }

        $this->assertLessThan(
            array_search('submissions/{submission}', $uris, true),
            array_search('submissions/export', $uris, true),
        );
    }

    public function test_guests_and_inactive_users_are_rejected_on_all_submission_routes(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);
        $submission = $this->createSubmission($admin, $form, ['fld_nama' => 'Isi']);

        $this->get(route('submissions.index'))->assertRedirect(route('login'));
        $this->get(route('submissions.export', ['form_id' => $form->id]))->assertRedirect(route('login'));
        $this->get(route('submissions.show', $submission))->assertRedirect(route('login'));
        $this->get(route('submissions.edit', $submission))->assertRedirect(route('login'));
        $this->put(route('submissions.update', $submission), [])->assertRedirect(route('login'));
        $this->delete(route('submissions.destroy', $submission))->assertRedirect(route('login'));
        $this->post(route('submissions.restore', $submission))->assertRedirect(route('login'));

        $this->getJson(route('submissions.index'))->assertUnauthorized();
        $this->getJson(route('submissions.export', ['form_id' => $form->id]))->assertUnauthorized();
        $this->getJson(route('submissions.show', $submission))->assertUnauthorized();

        $inactive = User::factory()->inactive()->create();

        $this->actingAs($inactive)
            ->get(route('submissions.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->assertGuest();
    }

    public function test_cs_forbidden_on_delete_restore_and_trashed_filter_while_export_is_allowed(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Isi']);

        $this->actingAs($cs)->delete(route('submissions.destroy', $submission))->assertForbidden();
        $this->actingAs($cs)->post(route('submissions.restore', $submission))->assertForbidden();
        $this->actingAs($cs)->get(route('submissions.index', ['trashed' => 'only']))->assertForbidden();
        $this->actingAs($cs)
            ->get(route('submissions.export', ['trashed' => 'only', 'form_id' => $form->id]))
            ->assertForbidden();

        $this->actingAs($cs)
            ->get(route('submissions.export', ['form_id' => $form->id]))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('submissions.export', ['form_id' => $form->id]))
            ->assertOk();
    }

    public function test_admin_forms_index_submissions_count_tracks_active_submissions(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $formA = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form A Hitung');
        $formB = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form B Hitung');

        $subA1 = $this->createSubmission($cs, $formA, ['fld_nama' => 'A1'], null, Carbon::parse('2026-12-17T01:00:00Z'));
        $this->createSubmission($cs, $formA, ['fld_nama' => 'A2'], null, Carbon::parse('2026-12-17T02:00:00Z'));
        $subA3 = $this->createSubmission($cs, $formA, ['fld_nama' => 'A3'], null, Carbon::parse('2026-12-17T03:00:00Z'));
        $subA3->delete();
        $this->createSubmission($cs, $formB, ['fld_nama' => 'B1'], null, Carbon::parse('2026-12-17T04:00:00Z'));

        $assertCounts = function (int $countA, int $countB) use ($admin, $formA, $formB): void {
            $this->actingAs($admin)
                ->get(route('admin.forms.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('admin/forms/index')
                    ->where('forms', function ($forms) use ($formA, $formB, $countA, $countB): bool {
                        $forms = collect($forms)->map(fn ($form) => (array) $form)->keyBy('id');

                        return ($forms[$formA->id]['submissions_count'] ?? null) === $countA
                            && ($forms[$formB->id]['submissions_count'] ?? null) === $countB;
                    })
                );
        };

        $assertCounts(2, 1);

        $this->actingAs($admin)->delete(route('submissions.destroy', $subA1))->assertRedirect(route('submissions.index'));
        $assertCounts(1, 1);

        $this->actingAs($admin)->post(route('submissions.restore', $subA3))->assertRedirect();
        $assertCounts(2, 1);
    }
}
