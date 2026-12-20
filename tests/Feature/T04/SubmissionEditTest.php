<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\File;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\SubmissionRevisionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionEditTest extends T04TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function editFields(): array
    {
        return [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_catatan', 'catatan', ['label' => 'Catatan']),
            $this->selectField('fld_paket', 'paket', ['label' => 'Paket']),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'Berkas', 'maxFiles' => 2]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function baseAnswers(): array
    {
        return [
            'fld_nama' => 'Nama Awal',
            'fld_catatan' => 'Catatan Awal',
            'fld_paket' => 'reguler',
            'fld_berkas' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function putUpdate(User $user, Submission $submission, array $payload, ?string $from = null): TestResponse
    {
        return $this->from($from ?? route('submissions.show', $submission))
            ->actingAs($user)
            ->put(route('submissions.update', $submission), $payload);
    }

    public function test_edit_page_returns_contract_props_and_base_revision(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->create(['name' => 'Pembuat']);
        $viewer = User::factory()->create(['name' => 'CS Lain']);
        $form = $this->publishFields($admin, $this->editFields(), 'Form Edit Props');
        $version = $this->publishedVersion($form);

        $file = $this->createStoredFile($version, 'fld_berkas', $creator, 'lampiran.pdf', 'application/pdf', 333);
        $submission = $this->createSubmission($creator, $form, [
            'fld_nama' => 'Nama Awal',
            'fld_catatan' => 'Catatan Awal',
            'fld_paket' => 'reguler',
            'fld_berkas' => [(string) $file->id],
        ], null, Carbon::parse('2026-12-17T01:00:00Z'));
        $file->update(['submission_id' => $submission->id]);

        $this->actingAs($viewer)
            ->get(route('submissions.edit', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/edit')
                ->where('submission', [
                    'id' => $submission->id,
                    'form_id' => $form->id,
                    'form_name' => 'Form Edit Props',
                    'form_version_id' => $version->id,
                    'form_version_no' => 1,
                    'current_revision_no' => 1,
                    'created_by' => ['id' => $creator->id, 'name' => 'Pembuat'],
                    'submitted_at' => '2026-12-17T01:00:00Z',
                ])
                ->where('schema.schemaVersion', 1)
                ->where('answers', function ($answers) use ($file): bool {
                    $answers = $answers instanceof Collection ? $answers->all() : (array) $answers;
                    $expected = [
                        'fld_nama' => 'Nama Awal',
                        'fld_catatan' => 'Catatan Awal',
                        'fld_paket' => 'reguler',
                        'fld_berkas' => [(string) $file->id],
                    ];
                    ksort($answers);
                    ksort($expected);

                    return $answers === $expected;
                })
                ->where('files.'.$file->id.'.original_name', 'lampiran.pdf')
                ->where('base_revision_no', 1)
            );
    }

    public function test_update_creates_immutable_new_revision_updates_metadata_logs_and_sends_no_email(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->create();
        $editor = User::factory()->create();
        $form = $this->publishFields($admin, $this->editFields(), 'Form Update');
        $submission = $this->createSubmission($creator, $form, $this->baseAnswers(), null, Carbon::parse('2026-12-17T01:00:00Z'));
        Mail::fake();

        $response = $this->putUpdate($editor, $submission, [
            'answers' => [
                'fld_nama' => '  Nama Baru  ',
                'fld_catatan' => '   ',
                'fld_paket' => 'premium',
            ],
            'base_revision_no' => 1,
            'change_reason' => '  Koreksi nama  ',
        ]);

        $response->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Perubahan tersimpan sebagai revisi baru.');

        Mail::assertNothingQueued();

        $submission->refresh();
        $this->assertSame(2, $submission->current_revision_no);
        $this->assertSame($editor->id, $submission->last_edited_by);
        $this->assertNotNull($submission->last_edited_at);

        $revisions = SubmissionRevision::query()->where('submission_id', $submission->id)->orderBy('revision_no')->get();
        $this->assertCount(2, $revisions);

        // Revision 1 is untouched.
        $this->assertSame(1, $revisions[0]->revision_no);
        $this->assertAnswerMapSame($this->baseAnswers(), $revisions[0]->answers);

        // Revision 2 has canonical answers and trimmed reason.
        $this->assertSame(2, $revisions[1]->revision_no);
        $this->assertSame($editor->id, $revisions[1]->edited_by);
        $this->assertSame('Koreksi nama', $revisions[1]->change_reason);
        $this->assertAnswerMapSame([
            'fld_nama' => 'Nama Baru',
            'fld_catatan' => null,
            'fld_paket' => 'premium',
            'fld_berkas' => [],
        ], $revisions[1]->answers);

        $log = ActivityLog::query()->where('action', 'submission_edited')->firstOrFail();
        $this->assertSame($editor->id, $log->user_id);
        $this->assertSame($submission->getMorphClass(), $log->subject_type);
        $this->assertSame($submission->id, $log->subject_id);
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'submission_id' => $submission->id,
            'revision_no' => 2,
        ], $log->metadata ?? []);

        // Next edit: revision 3, no change_reason.
        $this->putUpdate($editor, $submission, [
            'answers' => [
                'fld_nama' => 'Nama Ketiga',
                'fld_catatan' => 'Catatan',
                'fld_paket' => 'reguler',
            ],
            'base_revision_no' => 2,
            'change_reason' => '   ',
        ])->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHasNoErrors();

        $submission->refresh();
        $this->assertSame(3, $submission->current_revision_no);
        $revision3 = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 3)
            ->firstOrFail();
        $this->assertNull($revision3->change_reason);
        $this->assertSame('Nama Ketiga', $revision3->answers['fld_nama'] ?? null);

        // Revision 2 still intact after revision 3.
        $revision2 = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 2)
            ->firstOrFail();
        $this->assertSame('Nama Baru', $revision2->answers['fld_nama'] ?? null);

        Mail::assertNothingQueued();
    }

    public function test_update_with_stale_base_revision_is_rejected_without_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->create();
        $editor = User::factory()->create();
        $form = $this->publishFields($admin, $this->editFields(), 'Form Konflik');
        $submission = $this->createSubmission($creator, $form, $this->baseAnswers(), null, Carbon::parse('2026-12-17T01:00:00Z'));

        $this->addRevision($submission, $creator, array_merge($this->baseAnswers(), ['fld_nama' => 'Nama Revisi Dua']), null, Carbon::parse('2026-12-17T02:00:00Z'));
        $submission->refresh();
        $lastEditedAtBefore = $submission->last_edited_at?->toIso8601String();

        $this->putUpdate($editor, $submission, [
            'answers' => array_merge($this->baseAnswers(), ['fld_nama' => 'Bentrok']),
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))
            ->assertRedirect(route('submissions.edit', $submission))
            ->assertSessionHasErrors([
                'base_revision_no' => SubmissionRevisionService::CONFLICT_MESSAGE,
            ]);

        $this->assertSame(
            'Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan.',
            SubmissionRevisionService::CONFLICT_MESSAGE,
        );

        $submission->refresh();
        $this->assertSame(2, $submission->current_revision_no);
        $this->assertSame(2, SubmissionRevision::query()->where('submission_id', $submission->id)->count());
        $this->assertSame($lastEditedAtBefore, $submission->last_edited_at?->toIso8601String());
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_edited')->count());

        // Missing / invalid base_revision_no is a request validation error.
        $this->putUpdate($editor, $submission, [
            'answers' => $this->baseAnswers(),
        ], route('submissions.edit', $submission))->assertSessionHasErrors('base_revision_no');

        $this->putUpdate($editor, $submission, [
            'answers' => $this->baseAnswers(),
            'base_revision_no' => 'abc',
        ], route('submissions.edit', $submission))->assertSessionHasErrors('base_revision_no');

        $this->assertSame(2, SubmissionRevision::query()->where('submission_id', $submission->id)->count());
    }

    public function test_update_uses_submission_form_version_schema_when_newer_version_is_published(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Isolasi Versi');
        $v1 = $this->publishedVersion($form);

        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Versi Satu'], $v1, Carbon::parse('2026-12-17T01:00:00Z'));

        $this->publishNewVersion($admin, $form, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_baru', 'baru', ['label' => 'Field Baru', 'required' => true]),
        ]);

        $this->actingAs($cs)
            ->get(route('submissions.edit', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('schema.sections.0.fields', function ($fields): bool {
                    return collect($fields)->pluck('id')->all() === ['fld_nama'];
                })
                ->where('submission.form_version_id', $v1->id)
                ->where('submission.form_version_no', 1)
                ->where('base_revision_no', 1)
            );

        // Field only present in v2 is rejected as unknown on this v1 submission.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => 'Nama', 'fld_baru' => 'Tidak dikenal'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers');

        $this->assertSame(1, SubmissionRevision::query()->where('submission_id', $submission->id)->count());

        // Updating with v1 schema answers succeeds and keeps the submission on v1.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => 'Nama Versi Satu Diubah'],
            'base_revision_no' => 1,
        ])->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHasNoErrors();

        $submission->refresh();
        $this->assertSame($v1->id, $submission->form_version_id);
        $this->assertSame(2, $submission->current_revision_no);
        $latest = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 2)
            ->firstOrFail();
        $this->assertSame(['fld_nama' => 'Nama Versi Satu Diubah'], $latest->answers);
    }

    public function test_update_enforces_final_validation_conditionals_hidden_fields_and_change_reason_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->selectField('fld_paket', 'paket', ['label' => 'Paket']),
            $this->textField('fld_anak', 'nama_anak', [
                'label' => 'Nama Anak',
                'required' => true,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [
                        ['fieldId' => 'fld_paket', 'operator' => 'eq', 'value' => 'premium'],
                    ],
                ],
            ]),
            $this->textField('fld_catatan', 'catatan', ['label' => 'Catatan']),
        ], 'Form Validasi Edit');

        $submission = $this->createSubmission($cs, $form, [
            'fld_nama' => 'Nama Awal',
            'fld_paket' => 'reguler',
            'fld_catatan' => null,
        ], null, Carbon::parse('2026-12-17T01:00:00Z'));

        // Required field empty.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => '   ', 'fld_paket' => 'reguler'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_nama');

        // Conditional required field missing when premium selected.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => 'Nama', 'fld_paket' => 'premium'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_anak');

        // change_reason over 500 characters.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => 'Nama', 'fld_paket' => 'reguler'],
            'base_revision_no' => 1,
            'change_reason' => str_repeat('a', 501),
        ], route('submissions.edit', $submission))->assertSessionHasErrors('change_reason');

        // Invalid option.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => 'Nama', 'fld_paket' => 'tidak-ada'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_paket');

        // Unknown answer key.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_nama' => 'Nama', 'fld_asing' => 'X'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers');

        $this->assertSame(1, SubmissionRevision::query()->where('submission_id', $submission->id)->count());

        // Conditional visible field valid -> stored.
        $this->putUpdate($cs, $submission, [
            'answers' => [
                'fld_nama' => 'Nama',
                'fld_paket' => 'premium',
                'fld_anak' => 'Budi',
            ],
            'base_revision_no' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('submissions.show', $submission));

        $submission->refresh();
        $this->assertSame(2, $submission->current_revision_no);
        $rev2 = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 2)
            ->firstOrFail();
        $this->assertAnswerMapSame([
            'fld_nama' => 'Nama',
            'fld_paket' => 'premium',
            'fld_anak' => 'Budi',
            'fld_catatan' => null,
        ], $rev2->answers);

        // Hidden field sent by client is ignored and not stored.
        $this->putUpdate($cs, $submission, [
            'answers' => [
                'fld_nama' => 'Nama Lagi',
                'fld_paket' => 'reguler',
                'fld_anak' => 'Seharusnya Diabaikan',
            ],
            'base_revision_no' => 2,
        ])->assertSessionHasNoErrors();

        $submission->refresh();
        $this->assertSame(3, $submission->current_revision_no);
        $rev3 = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 3)
            ->firstOrFail();
        $this->assertArrayNotHasKey('fld_anak', $rev3->answers);
        $keys = array_keys($rev3->answers);
        sort($keys);
        $this->assertSame(['fld_catatan', 'fld_nama', 'fld_paket'], $keys);
        $this->assertNull($rev3->answers['fld_catatan'] ?? null);
        $this->assertNull($rev3->change_reason);
    }

    public function test_update_validates_region_parent_child_relationship(): void
    {
        $this->seedRegionFixtures();

        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->regionField('fld_provinsi', 'provinsi', 'province', null, ['label' => 'Provinsi', 'required' => true]),
            $this->regionField('fld_kota', 'kota', 'regency', 'fld_provinsi', ['label' => 'Kota', 'required' => true]),
        ], 'Form Wilayah Edit');

        $submission = $this->createSubmission($cs, $form, [
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
        ], null, Carbon::parse('2026-12-17T01:00:00Z'));

        // Child is valid regency but belongs to another province.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_provinsi' => '31', 'fld_kota' => '32.73'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_kota');

        // Child filled while parent empty.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_provinsi' => '', 'fld_kota' => '31.71'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_kota');

        // Non-existent code.
        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_provinsi' => '99', 'fld_kota' => '99.01'],
            'base_revision_no' => 1,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_provinsi');

        $this->assertSame(1, SubmissionRevision::query()->where('submission_id', $submission->id)->count());

        $this->putUpdate($cs, $submission, [
            'answers' => ['fld_provinsi' => '32', 'fld_kota' => '32.73'],
            'base_revision_no' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('submissions.show', $submission));

        $this->assertSame(2, Submission::query()->findOrFail($submission->id)->current_revision_no);
    }

    public function test_update_file_rules_allow_existing_and_new_submission_files_and_reject_foreign_files(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->create();
        $editor = User::factory()->create();
        $form = $this->publishFields($admin, $this->editFields(), 'Form File Edit');
        $version = $this->publishedVersion($form);

        $existing = $this->createStoredFile($version, 'fld_berkas', $creator, 'lama.pdf', 'application/pdf', 200);
        $submission = $this->createSubmission($creator, $form, [
            'fld_nama' => 'Nama Awal',
            'fld_catatan' => null,
            'fld_paket' => 'reguler',
            'fld_berkas' => [(string) $existing->id],
        ], $version, Carbon::parse('2026-12-17T01:00:00Z'));
        $existing->update(['submission_id' => $submission->id]);

        // Editor edits someone else's submission; the already-bound file is valid.
        $this->putUpdate($editor, $submission, [
            'answers' => [
                'fld_nama' => 'Nama Editor',
                'fld_catatan' => null,
                'fld_paket' => 'reguler',
                'fld_berkas' => [(string) $existing->id],
            ],
            'base_revision_no' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('submissions.show', $submission));

        // New file uploaded via POST /files with this submission_id by editor.
        $upload = $this->actingAs($editor)->post('/files', [
            'file' => $this->makeUploadedPdf('baru.pdf'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'submission_id' => $submission->id,
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $newFileId = (int) $upload->json('data.file.id');
        $newFile = File::query()->findOrFail($newFileId);
        $this->assertSame($submission->id, $newFile->submission_id);

        $this->putUpdate($editor, $submission, [
            'answers' => [
                'fld_nama' => 'Nama Editor Dua',
                'fld_catatan' => null,
                'fld_paket' => 'reguler',
                'fld_berkas' => [(string) $existing->id, (string) $newFileId],
            ],
            'base_revision_no' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect(route('submissions.show', $submission));

        $submission->refresh();
        $this->assertSame(3, $submission->current_revision_no);
        $rev3 = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 3)
            ->firstOrFail();
        $this->assertSame([(string) $existing->id, (string) $newFileId], $rev3->answers['fld_berkas'] ?? null);
        $this->assertSame($submission->id, $existing->refresh()->submission_id);
        $this->assertSame($submission->id, $newFile->refresh()->submission_id);

        // File unbound but owned by another user is rejected.
        $unboundCreator = $this->createStoredFile($version, 'fld_berkas', $creator, 'asing.pdf', 'application/pdf', 200);
        $this->putUpdate($editor, $submission, [
            'answers' => [
                'fld_nama' => 'Nama Editor Tiga',
                'fld_catatan' => null,
                'fld_paket' => 'reguler',
                'fld_berkas' => [(string) $unboundCreator->id],
            ],
            'base_revision_no' => 3,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_berkas');

        // File bound to a different submission (even uploaded by the editor) is rejected.
        $otherSubmission = $this->createSubmission($editor, $form, $this->baseAnswers(), $version, Carbon::parse('2026-12-17T02:00:00Z'));
        $boundOther = $this->createStoredFile($version, 'fld_berkas', $editor, 'milik-lain.pdf', 'application/pdf', 200, $otherSubmission->id);

        $this->putUpdate($editor, $submission, [
            'answers' => [
                'fld_nama' => 'Nama Editor Empat',
                'fld_catatan' => null,
                'fld_paket' => 'reguler',
                'fld_berkas' => [(string) $boundOther->id],
            ],
            'base_revision_no' => 3,
        ], route('submissions.edit', $submission))->assertSessionHasErrors('answers.fld_berkas');

        // No revisions were created for the two failed attempts.
        $this->assertSame(3, $submission->refresh()->current_revision_no);
        $this->assertSame(3, SubmissionRevision::query()->where('submission_id', $submission->id)->count());
    }

    public function test_deleted_submission_edit_redirects_with_flash_error_and_update_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->editFields(), 'Form Edit Terhapus');
        $submission = $this->createSubmission($cs, $form, $this->baseAnswers(), null, Carbon::parse('2026-12-17T01:00:00Z'));
        $submission->delete();

        foreach ([$cs, $admin] as $user) {
            $this->actingAs($user)
                ->get(route('submissions.edit', $submission))
                ->assertRedirect(route('submissions.show', $submission))
                ->assertSessionHas('error', 'Submission terhapus tidak dapat diedit.');

            $this->putUpdate($user, $submission, [
                'answers' => array_merge($this->baseAnswers(), ['fld_nama' => 'Tidak Boleh']),
                'base_revision_no' => 1,
            ], route('submissions.show', $submission))
                ->assertRedirect(route('submissions.show', $submission))
                ->assertSessionHasErrors([
                    'submission' => 'Submission terhapus tidak dapat diedit.',
                ]);
        }

        $submission->refresh();
        $this->assertSame(1, $submission->current_revision_no);
        $this->assertSame(1, SubmissionRevision::query()->where('submission_id', $submission->id)->count());
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_edited')->count());
    }
}
