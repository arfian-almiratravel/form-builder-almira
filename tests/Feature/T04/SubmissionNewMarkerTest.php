<?php

namespace Tests\Feature\T04;

use App\Models\Form;
use App\Models\Role;
use App\Models\Submission;
use App\Models\SubmissionRead;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\SubmissionRevisionService;
use App\Services\SubmissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionNewMarkerTest extends T04TestCase
{
    private function makeRoleUser(string $roleSlug, string $name): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'name' => $name,
            'role_id' => $role->id,
            'two_factor_method' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function makeSimpleForm(User $admin, string $name = 'Form Penanda Baru'): Form
    {
        return $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], $name);
    }

    public function test_new_markers_are_per_user_and_clear_when_detail_is_opened(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 08:00:00', 'UTC'));

        try {
            $admin = $this->makeRoleUser(Role::SLUG_ADMIN, 'Admin Penanda');
            $manager = $this->makeRoleUser(Role::SLUG_MANAGER, 'Manager Penanda');
            $operasional = $this->makeRoleUser(Role::SLUG_OPERASIONAL, 'Operasional Penanda');
            $csA = $this->makeRoleUser(Role::SLUG_CS, 'CS A');
            $csB = $this->makeRoleUser(Role::SLUG_CS, 'CS B');
            $creator = $this->makeRoleUser(Role::SLUG_CS, 'Pengisi');

            $form = $this->makeSimpleForm($admin, 'Form Tiga Data');
            $submittedAt = Carbon::parse('2026-12-24 08:05:00', 'UTC');
            Carbon::setTestNow(Carbon::parse('2026-12-24 08:07:00', 'UTC'));

            $s1 = $this->createSubmission($creator, $form, ['fld_nama' => 'Satu'], null, $submittedAt->copy());
            $s2 = $this->createSubmission($creator, $form, ['fld_nama' => 'Dua'], null, $submittedAt->copy()->addMinute());
            $s3 = $this->createSubmission($creator, $form, ['fld_nama' => 'Tiga'], null, $submittedAt->copy()->addMinutes(2));

            // Role Admin, Manager, Operasional, CS semuanya melihat 3 data baru.
            foreach ([$admin, $manager, $operasional, $csA, $csB] as $viewer) {
                $this->actingAs($viewer)
                    ->get(route('submissions.index'))
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('submissions/index')
                        ->where('submissionNewCount', 3)
                        ->where('submissions.meta.total', 3)
                        ->where('submissions.data.0.id', $s3->id)
                        ->where('submissions.data.0.is_new', true)
                        ->where('submissions.data.1.id', $s2->id)
                        ->where('submissions.data.1.is_new', true)
                        ->where('submissions.data.2.id', $s1->id)
                        ->where('submissions.data.2.is_new', true)
                    );

                $this->actingAs($viewer)
                    ->get(route('forms.submissions.index', $form))
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('forms/submissions/index')
                        ->where('submissionNewCount', 3)
                        ->where('submissions.data.0.id', $s3->id)
                        ->where('submissions.data.0.is_new', true)
                        ->where('submissions.data.1.is_new', true)
                        ->where('submissions.data.2.is_new', true)
                    );
            }

            // Pembuat submission sendiri tidak melihat submission miliknya sebagai baru.
            $this->actingAs($creator)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                    ->where('submissions.data.1.is_new', false)
                    ->where('submissions.data.2.is_new', false)
                );

            // CS A membuka detail satu data: hanya penanda CS A yang berkurang.
            $this->actingAs($csA)
                ->get(route('submissions.show', $s3))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('submissions/show')
                    ->where('submissionNewCount', 2)
                );

            $this->assertDatabaseHas('submission_reads', [
                'submission_id' => $s3->id,
                'user_id' => $csA->id,
            ]);
            $this->assertDatabaseMissing('submission_reads', [
                'submission_id' => $s3->id,
                'user_id' => $csB->id,
            ]);

            $this->actingAs($csA)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 2)
                    ->where('submissions.data.0.id', $s3->id)
                    ->where('submissions.data.0.is_new', false)
                    ->where('submissions.data.1.id', $s2->id)
                    ->where('submissions.data.1.is_new', true)
                    ->where('submissions.data.2.id', $s1->id)
                    ->where('submissions.data.2.is_new', true)
                );

            $this->actingAs($csA)
                ->get(route('forms.submissions.index', $form))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 2)
                    ->where('submissions.data.0.id', $s3->id)
                    ->where('submissions.data.0.is_new', false)
                    ->where('submissions.data.1.id', $s2->id)
                    ->where('submissions.data.1.is_new', true)
                    ->where('submissions.data.2.id', $s1->id)
                    ->where('submissions.data.2.is_new', true)
                );

            // CS B belum membuka detail: penandanya tetap 3.
            $this->actingAs($csB)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 3)
                    ->where('submissions.data.0.is_new', true)
                    ->where('submissions.data.1.is_new', true)
                    ->where('submissions.data.2.is_new', true)
                );

            // Membuka halaman edit juga menandai data sudah dibaca untuk user tersebut.
            $this->actingAs($csA)
                ->get(route('submissions.edit', $s2))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('submissionNewCount', 1));
            $this->assertDatabaseHas('submission_reads', [
                'submission_id' => $s2->id,
                'user_id' => $csA->id,
            ]);

            // Membuka detail berulang tidak menggandakan baris baca.
            $this->actingAs($csA)->get(route('submissions.show', $s3))->assertOk();
            $this->assertSame(1, SubmissionRead::query()
                ->where('submission_id', $s3->id)
                ->where('user_id', $csA->id)
                ->count());

            // Buka sisa satu data -> badge habis.
            $this->actingAs($csA)->get(route('submissions.show', $s1))->assertOk();
            $this->actingAs($csA)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                    ->where('submissions.data.1.is_new', false)
                    ->where('submissions.data.2.is_new', false)
                );

            // Role tanpa permission submission tidak menerima angka baru.
            $noAccessRole = Role::query()->create([
                'name' => 'Tanpa Akses',
                'slug' => 'tanpa-akses',
                'description' => null,
                'is_system' => false,
            ]);
            $noAccess = User::factory()->create([
                'name' => 'Tanpa Akses',
                'role_id' => $noAccessRole->id,
            ]);

            $this->actingAs($noAccess)
                ->get(route('forms.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('submissionNewCount', 0));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_existing_submissions_and_submissions_before_user_creation_are_not_new(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 08:00:00', 'UTC'));

        try {
            $admin = $this->makeRoleUser(Role::SLUG_ADMIN, 'Admin Baseline');
            $existing = $this->makeRoleUser(Role::SLUG_CS, 'CS Lama');
            $creator = $this->makeRoleUser(Role::SLUG_CS, 'Pengisi Baseline');
            $form = $this->makeSimpleForm($admin, 'Form Baseline');

            Carbon::setTestNow(Carbon::parse('2026-12-24 08:05:00', 'UTC'));
            $old = $this->createSubmission($creator, $form, ['fld_nama' => 'Data Lama'], null, Carbon::parse('2026-12-24 08:05:00', 'UTC'));

            // Simulasi user lama yang baseline fitur-nya diisi setelah data lama ada.
            $existing->forceFill([
                'submissions_new_since' => Carbon::parse('2026-12-24 08:10:00', 'UTC'),
            ])->save();

            Carbon::setTestNow(Carbon::parse('2026-12-24 08:10:00', 'UTC'));
            $newUser = $this->makeRoleUser(Role::SLUG_CS, 'CS Baru');

            $this->actingAs($existing)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.id', $old->id)
                    ->where('submissions.data.0.is_new', false)
                );

            $this->actingAs($newUser)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                );

            Carbon::setTestNow(Carbon::parse('2026-12-24 08:15:00', 'UTC'));
            $fresh = $this->createSubmission($creator, $form, ['fld_nama' => 'Data Baru'], null, Carbon::parse('2026-12-24 08:15:00', 'UTC'));

            foreach ([$existing, $newUser] as $viewer) {
                $this->actingAs($viewer)
                    ->get(route('submissions.index'))
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->where('submissionNewCount', 1)
                        ->where('submissions.data.0.id', $fresh->id)
                        ->where('submissions.data.0.is_new', true)
                        ->where('submissions.data.1.id', $old->id)
                        ->where('submissions.data.1.is_new', false)
                    );
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_own_submission_is_marked_read_for_creator_and_edits_do_not_create_new_markers_again(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 09:00:00', 'UTC'));

        try {
            $admin = $this->makeRoleUser(Role::SLUG_ADMIN, 'Admin Edit');
            $csA = $this->makeRoleUser(Role::SLUG_CS, 'CS Pembuat');
            $csB = $this->makeRoleUser(Role::SLUG_CS, 'CS Pembaca');
            $form = $this->makeSimpleForm($admin, 'Form Milik Sendiri');

            Carbon::setTestNow(Carbon::parse('2026-12-24 09:05:00', 'UTC'));
            $result = app(SubmissionService::class)->submit(
                $form,
                $csA,
                ['fld_nama' => 'Isi Sendiri'],
                (string) Str::uuid(),
            );
            $this->assertSame('created', $result['status']);
            $submission = $result['submission'];

            $this->assertDatabaseHas('submission_reads', [
                'submission_id' => $submission->id,
                'user_id' => $csA->id,
            ]);

            $this->actingAs($csA)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                );

            $this->actingAs($csB)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 1)
                    ->where('submissions.data.0.is_new', true)
                );

            $this->actingAs($csB)->get(route('submissions.show', $submission))->assertOk();
            $this->actingAs($csB)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                );

            // Edit membuat revisi baru, tetapi tidak menghidupkan lagi penanda baru.
            Carbon::setTestNow(Carbon::parse('2026-12-24 09:10:00', 'UTC'));
            app(SubmissionRevisionService::class)->update(
                $submission,
                $admin,
                ['fld_nama' => 'Isi Setelah Edit'],
                1,
            );

            $this->actingAs($csB)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.id', $submission->id)
                    ->where('submissions.data.0.is_new', false)
                    ->where('submissions.data.0.current_revision_no', 2)
                );

            $this->actingAs($csA)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_trashed_submissions_are_excluded_and_restore_does_not_mark_new_again(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 10:00:00', 'UTC'));

        try {
            $admin = $this->makeRoleUser(Role::SLUG_ADMIN, 'Admin Sampah');
            $viewer = $this->makeRoleUser(Role::SLUG_CS, 'CS Sampah');
            $creator = $this->makeRoleUser(Role::SLUG_CS, 'Pengisi Sampah');
            $form = $this->makeSimpleForm($admin, 'Form Sampah Baru');

            Carbon::setTestNow(Carbon::parse('2026-12-24 10:05:00', 'UTC'));
            $submission = $this->createSubmission($creator, $form, ['fld_nama' => 'Akan Dihapus'], null, Carbon::parse('2026-12-24 10:05:00', 'UTC'));

            $this->actingAs($viewer)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('submissionNewCount', 1));

            $this->actingAs($admin)
                ->delete(route('submissions.destroy', $submission))
                ->assertRedirect(route('submissions.index'));

            $this->actingAs($viewer)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('submissionNewCount', 0));

            $this->actingAs($admin)
                ->get(route('submissions.index', ['trashed' => 'only']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.id', $submission->id)
                    ->where('submissions.data.0.is_deleted', true)
                    ->where('submissions.data.0.is_new', false)
                );

            $this->actingAs($admin)
                ->post(route('submissions.restore', $submission))
                ->assertRedirect();

            // Restore menandai sudah dibaca untuk semua pengguna.
            $userIds = User::query()->pluck('id');
            foreach ($userIds as $userId) {
                $this->assertDatabaseHas('submission_reads', [
                    'submission_id' => $submission->id,
                    'user_id' => $userId,
                ]);
            }

            $this->actingAs($viewer)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.id', $submission->id)
                    ->where('submissions.data.0.is_new', false)
                );

            $this->actingAs($admin)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 0)
                    ->where('submissions.data.0.is_new', false)
                );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_guest_submission_is_new_for_internal_users_and_guest_shared_count_is_zero(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 11:00:00', 'UTC'));

        try {
            $admin = $this->makeRoleUser(Role::SLUG_ADMIN, 'Admin Publik');
            $viewer = $this->makeRoleUser(Role::SLUG_CS, 'CS Publik');
            $form = $this->makeSimpleForm($admin, 'Form Tamu Baru');
            $version = $this->publishedVersion($form);

            $this->get(route('login'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('submissionNewCount', 0));

            Carbon::setTestNow(Carbon::parse('2026-12-24 11:05:00', 'UTC'));
            $submittedAt = Carbon::parse('2026-12-24 11:05:00', 'UTC');
            $submission = Submission::query()->create([
                'form_id' => $form->id,
                'form_version_id' => $version->id,
                'created_by' => null,
                'guest_token' => (string) Str::uuid(),
                'submitted_at' => $submittedAt,
                'current_revision_no' => 1,
                'last_edited_by' => null,
                'last_edited_at' => null,
                'idempotency_key' => (string) Str::uuid(),
            ]);
            SubmissionRevision::query()->create([
                'submission_id' => $submission->id,
                'revision_no' => 1,
                'answers' => ['fld_nama' => 'Tamu'],
                'change_reason' => null,
                'edited_by' => null,
                'created_at' => $submittedAt,
            ]);

            $this->actingAs($viewer)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('submissionNewCount', 1)
                    ->where('submissions.data.0.id', $submission->id)
                    ->where('submissions.data.0.created_by', ['id' => null, 'name' => 'Publik'])
                    ->where('submissions.data.0.is_new', true)
                );

            $this->assertSame(0, DB::table('submission_reads')->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
