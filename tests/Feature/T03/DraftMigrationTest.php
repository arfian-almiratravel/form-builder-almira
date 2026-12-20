<?php

namespace Tests\Feature\T03;

use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\User;
use App\Services\DraftService;
use App\Services\SubmissionDiffService;
use Inertia\Testing\AssertableInertia as Assert;

class DraftMigrationTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function migrationFields(): array
    {
        return [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['label' => 'Nama', 'required' => true]),
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => true,
                'maxFiles' => 3,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
        ];
    }

    public function test_migration_filters_invalid_files_and_rebinds_valid_ones(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $other = User::factory()->create();

        $form = $this->publishFields($admin, $this->migrationFields(), 'Form Migrasi File');
        $v1 = $this->publishedVersion($form);

        $valid = $this->createStoredFile($v1, 'fld_berkas', $cs, 'valid.jpg', 'image/jpeg', 200);
        $otherUserFile = $this->createStoredFile($v1, 'fld_berkas', $other, 'lain.jpg', 'image/jpeg', 200);

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $v1->id,
            'created_by' => $other->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '88888888-8888-4888-8888-888888888888',
        ]);
        $bound = $this->createStoredFile($v1, 'fld_berkas', $cs, 'terikat.jpg', 'image/jpeg', 200, $submission->id);

        $draft = SubmissionDraft::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $v1->id,
            'user_id' => $cs->id,
            'answers' => [
                'fld_nama_lengkap' => 'Nama',
                'fld_berkas' => [(string) $valid->id, (string) $otherUserFile->id, (string) $bound->id, 'not-a-number', '999999'],
            ],
        ]);

        $this->publishNewVersion($admin, $form, $this->migrationFields());
        $form->refresh();
        $v2 = $this->publishedVersion($form);

        $this->actingAs($cs)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('upgradeNotice', DraftService::UPGRADE_NOTICE)
                ->where('draft.answers.fld_berkas', [(string) $valid->id])
                ->has('files', 1)
                ->where('files.'.$valid->id.'.id', $valid->id)
            );

        // Draft got the latest version and only valid files were preserved.
        $draft->refresh();
        $this->assertSame($v2->id, $draft->form_version_id);
        $this->assertAnswerMapSame(['fld_nama_lengkap' => 'Nama', 'fld_berkas' => [(string) $valid->id]], $draft->answers);

        // Valid file was rebound to the new version; bound file kept its
        // original submission and was not rebound.
        $this->assertSame($v2->id, $valid->refresh()->form_version_id);
        $this->assertSame($submission->id, $bound->refresh()->submission_id);
        $this->assertSame($v1->id, $bound->form_version_id);
    }

    public function test_migration_drops_values_whose_basic_shape_does_not_match_the_type(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->migrationFields(), 'Form Migrasi Bentuk');
        $v1 = $this->publishedVersion($form);

        SubmissionDraft::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $v1->id,
            'user_id' => $cs->id,
            'answers' => [
                'fld_nama_lengkap' => ['bukan', 'string'],
                'fld_berkas' => 'bukan-array',
            ],
        ]);

        $this->publishNewVersion($admin, $form, $this->migrationFields());
        $form->refresh();

        $this->actingAs($cs)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('upgradeNotice', DraftService::UPGRADE_NOTICE)
                ->where('draft.answers', [])
            );

        $draft = SubmissionDraft::query()->firstOrFail();
        $this->assertSame([], $draft->answers);
        $this->assertSame($this->publishedVersion($form)->id, $draft->form_version_id);
    }

    public function test_submission_diff_service_returns_field_changes_in_schema_order(): void
    {
        $schema = $this->schemaWithFields([
            $this->textField('fld_a', 'a', ['label' => 'Field A']),
            $this->textField('fld_b', 'b', ['label' => 'Field B']),
            $this->textField('fld_c', 'c', ['label' => 'Field C']),
        ]);

        $changes = app(SubmissionDiffService::class)->diff(
            $schema,
            ['fld_a' => 'Lama', 'fld_b' => null, 'fld_c' => 'Tetap'],
            ['fld_c' => 'Tetap', 'fld_b' => 'Baru', 'fld_a' => 'Lama'],
        );

        $this->assertSame([
            [
                'field_id' => 'fld_b',
                'label' => 'Field B',
                'before' => '',
                'after' => 'Baru',
            ],
        ], $changes);
    }
}
