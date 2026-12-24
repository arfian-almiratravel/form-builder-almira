<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionRecordingTest extends T04TestCase
{
    private function makeRoleUser(string $roleName, string $roleSlug, array $permissionKeys, string $userName, string $email): User
    {
        $role = Role::query()->create([
            'name' => $roleName,
            'slug' => $roleSlug,
            'description' => null,
            'is_system' => false,
        ]);

        $permissionIds = Permission::query()
            ->whereIn('key', $permissionKeys)
            ->pluck('id')
            ->all();

        $role->permissions()->sync($permissionIds);

        return User::factory()->create([
            'name' => $userName,
            'email' => $email,
            'role_id' => $role->id,
            'two_factor_method' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * @param  list<array{id: int, is_recorded: bool}>  $rows
     */
    private function findRow(array $rows, int $id): ?array
    {
        foreach ($rows as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    public function test_new_submissions_are_unrecorded_by_default_badge_is_global_and_viewing_detail_does_not_record(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Pembuat']);
        $finance = $this->makeRoleUser(
            'Finance',
            'finance',
            [PermissionCatalog::SUBMISSIONS_VIEW],
            'Finance User',
            'finance@example.test',
        );
        $noAccess = $this->makeRoleUser('Tanpa Akses', 'tanpa-akses', [], 'Tanpa Akses', 'noaccess@example.test');

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Pencatatan');

        $s1 = $this->createSubmission($cs, $form, ['fld_nama' => 'Satu'], null, Carbon::parse('2026-12-24 08:00:00', 'UTC'));
        $s2 = $this->createSubmission($cs, $form, ['fld_nama' => 'Dua'], null, Carbon::parse('2026-12-24 08:01:00', 'UTC'));

        $this->assertNull($s1->refresh()->recorded_at);
        $this->assertNull($s1->recorded_by);
        $this->assertNull($s2->refresh()->recorded_at);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissionUnrecordedCount', 0));

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->where('submissionUnrecordedCount', 2)
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.is_recorded', false)
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.is_recorded', false)
            );

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/submissions/index')
                ->where('submissionUnrecordedCount', 2)
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.is_recorded', false)
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.is_recorded', false)
            );

        // Role Finance kustom dengan izin submissions.view saja melihat badge dan status yang sama.
        $this->actingAs($finance)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissionUnrecordedCount', 2)
                ->where('submissions.data.0.is_recorded', false)
            );

        $this->actingAs($noAccess)
            ->get(route('forms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissionUnrecordedCount', 0));

        // Membuka detail (termasuk milik sendiri) tidak mengubah status pencatatan.
        $this->actingAs($cs)
            ->get(route('submissions.show', $s1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission.recorded_at', null)
                ->where('submission.recorded_by', null)
                ->where('submissionUnrecordedCount', 2)
            );

        $this->assertNull($s1->refresh()->recorded_at);
        $this->assertNull($s1->recorded_by);

        $this->actingAs($admin)
            ->get(route('submissions.show', $s1))
            ->assertOk();
        $this->assertNull($s1->refresh()->recorded_at);
    }

    public function test_finance_user_can_mark_recorded_and_unrecorded_globally_with_audit_and_edit_does_not_change_status(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Pencatat']);
        $finance = $this->makeRoleUser(
            'Finance',
            'finance',
            [PermissionCatalog::SUBMISSIONS_VIEW],
            'Finance User',
            'finance@example.test',
        );
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Status Pencatatan');

        $s1 = $this->createSubmission($cs, $form, ['fld_nama' => 'Satu'], null, Carbon::parse('2026-12-24 09:00:00', 'UTC'));
        $s2 = $this->createSubmission($cs, $form, ['fld_nama' => 'Dua'], null, Carbon::parse('2026-12-24 09:01:00', 'UTC'));
        $detailUrl = route('submissions.show', $s1);

        $this->actingAs($finance)
            ->from($detailUrl)
            ->patch(route('submissions.recording.update', $s1), ['recorded' => true])
            ->assertRedirect($detailUrl)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Submission ditandai Sudah Dicatat.');

        $s1->refresh();
        $this->assertNotNull($s1->recorded_at);
        $this->assertSame($finance->id, $s1->recorded_by);

        $recordedLog = ActivityLog::query()->where('action', 'submission_recorded')->firstOrFail();
        $this->assertSame($finance->id, $recordedLog->user_id);
        $this->assertSame(Submission::class, $recordedLog->subject_type);
        $this->assertSame($s1->id, $recordedLog->subject_id);
        $this->assertSame([
            'form_id' => $form->id,
            'submission_id' => $s1->id,
        ], $recordedLog->metadata);

        // Status global: user lain melihat status dan badge yang sama.
        $this->actingAs($admin)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissionUnrecordedCount', 1)
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.is_recorded', false)
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.is_recorded', true)
            );

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissionUnrecordedCount', 1)
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.is_recorded', false)
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.is_recorded', true)
            );

        $this->actingAs($cs)
            ->get(route('submissions.show', $s1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submission.recorded_by', [
                    'id' => $finance->id,
                    'name' => 'Finance User',
                ])
                ->where('submission.recorded_at', fn ($value) => is_string($value) && str_ends_with($value, 'Z'))
                ->where('submissionUnrecordedCount', 1)
            );

        // Kembalikan ke Belum Dicatat.
        $this->actingAs($cs)
            ->from($detailUrl)
            ->patch(route('submissions.recording.update', $s1), ['recorded' => false])
            ->assertRedirect($detailUrl)
            ->assertSessionHas('success', 'Submission ditandai Belum Dicatat.');

        $s1->refresh();
        $this->assertNull($s1->recorded_at);
        $this->assertNull($s1->recorded_by);

        $unrecordedLog = ActivityLog::query()->where('action', 'submission_unrecorded')->firstOrFail();
        $this->assertSame($cs->id, $unrecordedLog->user_id);
        $this->assertSame($s1->id, $unrecordedLog->subject_id);
        $this->assertSame([
            'form_id' => $form->id,
            'submission_id' => $s1->id,
        ], $unrecordedLog->metadata);

        // Idempotent: menandai ulang status yang sama tidak menambah log.
        $this->actingAs($cs)
            ->patchJson(route('submissions.recording.update', $s1), ['recorded' => false])
            ->assertRedirect();
        $this->assertSame(1, ActivityLog::query()->where('action', 'submission_unrecorded')->count());

        // Edit submission tidak mengubah status pencatatan.
        $this->actingAs($admin)
            ->patch(route('submissions.recording.update', $s1), ['recorded' => true])
            ->assertRedirect();
        $s1->refresh();
        $recordedAtBeforeEdit = $s1->recorded_at?->toIso8601String();
        $this->assertSame($admin->id, $s1->recorded_by);

        $this->addRevision($s1, $admin, ['fld_nama' => 'Satu Diedit'], 'Koreksi data');
        $s1->refresh();
        $this->assertSame($admin->id, $s1->recorded_by);
        $this->assertSame($recordedAtBeforeEdit, $s1->recorded_at?->toIso8601String());

        // Riwayat aktivitas menampilkan perubahan status dengan ringkasan aman.
        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'submission_recorded']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.meta.total', 2)
                ->where('activities.data.0.action_label', 'Menandai sudah dicatat')
                ->where('activities.data.0.summary', 'Submission ditandai sudah dicatat.')
                ->where('activities.data.0.subject_type', 'submission')
                ->where('activities.data.0.subject_url', '/submissions/'.$s1->id)
            );
    }

    public function test_recording_permissions_validation_trash_restore_and_badge_count(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Validasi']);
        $noAccess = $this->makeRoleUser('Tanpa Akses', 'tanpa-akses', [], 'Tanpa Akses', 'noaccess@example.test');
        $inactive = User::factory()->inactive()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Validasi Pencatatan');

        $s1 = $this->createSubmission($cs, $form, ['fld_nama' => 'Satu'], null, Carbon::parse('2026-12-24 10:00:00', 'UTC'));
        $s2 = $this->createSubmission($cs, $form, ['fld_nama' => 'Dua'], null, Carbon::parse('2026-12-24 10:01:00', 'UTC'));
        $url = route('submissions.recording.update', $s1);

        $this->patch($url, ['recorded' => true])->assertRedirect(route('login'));
        $this->patchJson($url, ['recorded' => true])->assertUnauthorized();

        $this->actingAs($noAccess)
            ->patchJson($url, ['recorded' => true])
            ->assertForbidden();

        $this->actingAs($inactive)
            ->patch($url, ['recorded' => true])
            ->assertRedirect(route('login'));

        $this->actingAs($cs)
            ->patchJson($url, [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recorded');
        $this->actingAs($cs)
            ->patchJson($url, ['recorded' => 'bukan-boolean'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recorded');

        $this->assertNull($s1->refresh()->recorded_at);
        $this->assertNull($s2->refresh()->recorded_at);

        // Submission terhapus tidak dihitung di badge; restore mempertahankan status.
        $this->actingAs($cs)
            ->patch(route('submissions.recording.update', $s1), ['recorded' => true])
            ->assertRedirect();

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissionUnrecordedCount', 1)
                ->where('submissions.data', function ($rows) use ($s1, $s2): bool {
                    $rows = $rows instanceof Collection ? $rows->map(static fn ($row): array => (array) $row)->all() : array_map(static fn ($row): array => (array) $row, (array) $rows);
                    $first = $this->findRow($rows, $s1->id);
                    $second = $this->findRow($rows, $s2->id);

                    return $first !== null && $first['is_recorded'] === true
                        && $second !== null && $second['is_recorded'] === false;
                })
            );

        $this->actingAs($admin)
            ->delete(route('submissions.destroy', $s2))
            ->assertRedirect(route('submissions.index'));

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissionUnrecordedCount', 0));

        // CS tidak dapat mengubah status submission terhapus.
        $this->actingAs($cs)
            ->patchJson(route('submissions.recording.update', $s2), ['recorded' => true])
            ->assertNotFound();

        $this->actingAs($admin)
            ->post(route('submissions.restore', $s2))
            ->assertRedirect();
        $this->assertNull($s2->refresh()->recorded_at);
        $this->assertNull($s2->recorded_by);

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissionUnrecordedCount', 1));

        // Status Sudah Dicatat tetap bertahan setelah soft delete + restore.
        $this->actingAs($cs)
            ->patch(route('submissions.recording.update', $s2), ['recorded' => true])
            ->assertRedirect();
        $s2->refresh();
        $recordedAt = $s2->recorded_at?->toIso8601String();
        $this->assertNotNull($recordedAt);
        $this->assertSame($cs->id, $s2->recorded_by);

        $this->actingAs($admin)->delete(route('submissions.destroy', $s2))->assertRedirect(route('submissions.index'));
        $this->actingAs($admin)->post(route('submissions.restore', $s2))->assertRedirect();

        $s2->refresh();
        $this->assertSame($recordedAt, $s2->recorded_at?->toIso8601String());
        $this->assertSame($cs->id, $s2->recorded_by);

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissionUnrecordedCount', 0));
    }
}
