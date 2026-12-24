<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Services\FormArchiver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionIndexTest extends T04TestCase
{
    public function test_index_lists_active_submissions_for_cs_and_admin_with_pagination_and_contract_props(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Pertama']);
        $otherCs = User::factory()->create(['name' => 'CS Kedua']);
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Daftar');

        $submissions = [];
        $base = Carbon::parse('2026-12-01T08:00:00Z');

        for ($i = 0; $i < 25; $i++) {
            $creator = $i % 2 === 0 ? $cs : $otherCs;
            $submissions[] = $this->createSubmission(
                $creator,
                $form,
                ['fld_nama' => 'Isi '.$i],
                null,
                $base->copy()->addMinutes($i),
            );
        }

        // A deleted submission is excluded from the default listing.
        $deleted = $this->createSubmission($cs, $form, ['fld_nama' => 'Terhapus'], null, $base->copy()->addHour());
        $deleted->delete();

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->where('filters', [
                    'form_id' => null,
                    'created_by' => null,
                    'date_from' => null,
                    'date_to' => null,
                    'trashed' => null,
                ])
                ->where('submissions.meta', [
                    'current_page' => 1,
                    'last_page' => 2,
                    'per_page' => 20,
                    'total' => 25,
                ])
                ->where('submissions.links.prev', null)
                ->where('submissions.links.next', fn ($next) => is_string($next) && str_contains($next, 'page=2'))
                ->has('submissions.data', 20)
                ->where('submissions.data', function ($rows) use ($submissions): bool {
                    $rows = $rows instanceof Collection ? $rows->all() : (array) $rows;

                    if (count($rows) !== 20) {
                        return false;
                    }

                    $first = $rows[0];
                    $expectedLatest = $submissions[24];

                    return array_keys($first) === [
                        'id', 'form_id', 'form_slug', 'form_name', 'form_version_no', 'created_by', 'submitted_at',
                        'current_revision_no', 'last_edited_at', 'last_edited_by', 'is_deleted', 'deleted_at', 'is_recorded',
                    ]
                        && $first['id'] === $expectedLatest->id
                        && $first['form_id'] === $expectedLatest->form_id
                        && $first['form_slug'] === 'form-daftar'
                        && $first['form_name'] === 'Form Daftar'
                        && $first['form_version_no'] === 1
                        && array_keys($first['created_by']) === ['id', 'name']
                        && $first['created_by']['id'] === $expectedLatest->created_by
                        && $first['submitted_at'] === '2026-12-01T08:24:00Z'
                        && $first['current_revision_no'] === 1
                        && $first['last_edited_at'] === null
                        && $first['last_edited_by'] === null
                        && $first['is_deleted'] === false
                        && $first['deleted_at'] === null
                        && $first['is_recorded'] === false;
                })
                ->where('auth.user.id', $cs->id)
                ->where('auth.can.deleteSubmissions', false)
            );

        $this->actingAs($cs)
            ->get(route('submissions.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->has('submissions.data', 5)
                ->where('submissions.meta.current_page', 2)
                ->where('submissions.meta.last_page', 2)
                ->where('submissions.links.next', null)
                ->where('submissions.links.prev', fn ($prev) => is_string($prev) && str_contains($prev, 'page=1'))
            );

        $this->actingAs($admin)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->where('submissions.meta.total', 25)
                ->has('submissions.data', 20)
                ->where('auth.can.deleteSubmissions', true)
            );
    }

    public function test_filters_cover_form_creator_jakarta_dates_and_trash_rules(): void
    {
        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create(['name' => 'CS A']);
        $csB = User::factory()->create(['name' => 'CS B']);
        $formA = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form A');
        $formB = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form B');

        // Jakarta date 2026-12-17 spans 2026-12-16 17:00:00Z .. 2026-12-17 16:59:59Z.
        $before = $this->createSubmission($csA, $formA, ['fld_nama' => 'A'], null, Carbon::parse('2026-12-16T16:59:59Z'));
        $day17Last = $this->createSubmission($csA, $formA, ['fld_nama' => 'B'], null, Carbon::parse('2026-12-17T16:59:59Z'));
        $day18First = $this->createSubmission($csB, $formA, ['fld_nama' => 'C'], null, Carbon::parse('2026-12-17T17:00:00Z'));
        $day18Last = $this->createSubmission($csA, $formB, ['fld_nama' => 'D'], null, Carbon::parse('2026-12-18T16:59:59Z'));
        $day19First = $this->createSubmission($csB, $formB, ['fld_nama' => 'E'], null, Carbon::parse('2026-12-18T17:00:00Z'));
        $deleted = $this->createSubmission($csA, $formA, ['fld_nama' => 'F'], null, Carbon::parse('2026-12-18T03:00:00Z'));
        $deleted->delete();

        $this->actingAs($csA)
            ->get(route('submissions.index', [
                'form_id' => $formA->id,
                'created_by' => $csA->id,
                'date_from' => '2026-12-17',
                'date_to' => '2026-12-17',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters', [
                    'form_id' => $formA->id,
                    'created_by' => $csA->id,
                    'date_from' => '2026-12-17',
                    'date_to' => '2026-12-17',
                    'trashed' => null,
                ])
                ->where('submissions.meta.total', 1)
                ->where('submissions.data.0.id', $day17Last->id)
            );

        $this->actingAs($csB)
            ->get(route('submissions.index', [
                'date_from' => '2026-12-18',
                'date_to' => '2026-12-18',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 2)
                ->where('submissions.data.0.id', $day18Last->id)
                ->where('submissions.data.1.id', $day18First->id)
            );

        $this->actingAs($csA)
            ->get(route('submissions.index', ['date_to' => '2026-12-16']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 1)
                ->where('submissions.data.0.id', $before->id)
            );

        $this->actingAs($csA)
            ->get(route('submissions.index', ['date_from' => '2026-12-19']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 1)
                ->where('submissions.data.0.id', $day19First->id)
            );

        $this->actingAs($csA)
            ->get(route('submissions.index', ['form_id' => $formB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 2)
                ->where('submissions.data.0.id', $day19First->id)
                ->where('submissions.data.1.id', $day18Last->id)
            );

        // Admin trash filter: only deleted / including deleted.
        $this->actingAs($admin)
            ->get(route('submissions.index', ['trashed' => 'only']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.trashed', 'only')
                ->where('submissions.meta.total', 1)
                ->where('submissions.data.0.id', $deleted->id)
                ->where('submissions.data.0.is_deleted', true)
                ->where('submissions.data.0.deleted_at', fn ($v) => is_string($v) && str_ends_with($v, 'Z'))
            );

        $this->actingAs($admin)
            ->get(route('submissions.index', ['trashed' => 'with']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 6)
            );

        // CS may never use the trashed filter.
        $this->actingAs($csA)
            ->get(route('submissions.index', ['trashed' => 'only']))
            ->assertForbidden();

        $this->actingAs($csA)
            ->get(route('submissions.index', ['trashed' => 'with']))
            ->assertForbidden();

        // Validation errors.
        $this->actingAs($admin)
            ->getJson(route('submissions.index', ['date_from' => '2026-12-19', 'date_to' => '2026-12-17']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_to');

        $this->actingAs($admin)
            ->getJson(route('submissions.index', ['date_from' => '2026-02-30']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_from');

        $this->actingAs($admin)
            ->getJson(route('submissions.index', ['trashed' => 'nope']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('trashed');

        $this->actingAs($admin)
            ->getJson(route('submissions.index', ['form_id' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('form_id');

        $this->actingAs($admin)
            ->getJson(route('submissions.index', ['created_by' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('created_by');

        $this->actingAs($admin)
            ->getJson(route('submissions.index', ['page' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('page');

        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_deleted')->count());
    }

    public function test_form_options_and_user_options_match_contract(): void
    {
        $admin = User::factory()->admin()->create();
        $activeWithSubmission = User::factory()->create(['name' => 'Beta Aktif', 'is_active' => true]);
        $activeNoSubmission = User::factory()->create(['name' => 'Alpha Aktif', 'is_active' => true]);
        $inactiveWithSubmission = User::factory()->create(['name' => 'Gamma Nonaktif', 'is_active' => false]);
        $inactiveNoSubmission = User::factory()->create(['name' => 'Delta Nonaktif', 'is_active' => false]);

        $publishedWithSubmission = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Zeta Published Submission');

        $archivedWithSubmission = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Alpha Archived Submission');

        $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Beta Published Empty');

        $this->createFormViaService($admin, 'Aaa Draft Only');

        $this->createSubmission($activeWithSubmission, $publishedWithSubmission, ['fld_nama' => 'Satu']);
        $this->createSubmission($inactiveWithSubmission, $publishedWithSubmission, ['fld_nama' => 'Dua']);
        $archivedSubmission = $this->createSubmission($activeWithSubmission, $archivedWithSubmission, ['fld_nama' => 'Tiga']);
        $archivedSubmission->delete();
        app(FormArchiver::class)->archive($archivedWithSubmission, $admin);

        $this->actingAs($activeNoSubmission)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('formOptions', fn ($options) => collect($options)->map(fn ($o) => (array) $o)->values()->all() === [
                    ['id' => $archivedWithSubmission->id, 'name' => 'Alpha Archived Submission'],
                    ['id' => Form::query()->where('name', 'Beta Published Empty')->value('id'), 'name' => 'Beta Published Empty'],
                    ['id' => $publishedWithSubmission->id, 'name' => 'Zeta Published Submission'],
                ])
                ->where('userOptions', function ($options) use ($activeWithSubmission, $activeNoSubmission, $inactiveWithSubmission, $inactiveNoSubmission): bool {
                    $options = collect($options)->map(fn ($o) => (array) $o)->values()->all();
                    $ids = array_column($options, 'id');
                    $names = array_column($options, 'name');

                    return in_array($activeWithSubmission->id, $ids, true)
                        && in_array($activeNoSubmission->id, $ids, true)
                        && in_array($inactiveWithSubmission->id, $ids, true)
                        && ! in_array($inactiveNoSubmission->id, $ids, true)
                        && $names === collect($names)->sort()->values()->all();
                })
            );
    }

    public function test_index_keeps_last_edited_metadata_in_payload(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'Pembuat']);
        $editor = User::factory()->create(['name' => 'Editor']);
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);

        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Awal'], null, Carbon::parse('2026-12-18T01:00:00Z'));
        $this->addRevision($submission, $editor, ['fld_nama' => 'Baru'], 'Koreksi', Carbon::parse('2026-12-18T02:30:00Z'));

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.data.0.id', $submission->id)
                ->where('submissions.data.0.current_revision_no', 2)
                ->where('submissions.data.0.last_edited_by', ['id' => $editor->id, 'name' => 'Editor'])
                ->where('submissions.data.0.last_edited_at', '2026-12-18T02:30:00Z')
                ->where('submissions.data.0.created_by', ['id' => $cs->id, 'name' => 'Pembuat'])
            );
    }
}
