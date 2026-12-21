<?php

namespace Tests\Feature\T04;

use App\Enums\FormVersionStatus;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class FormRevisionTest extends T04TestCase
{
    /**
     * @param  array<string, mixed>  $schema
     */
    private function publishSchema(User $admin, Form $form, array $schema): TestResponse
    {
        $draft = $this->workingDraft($form);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $schema,
        ])->assertOk();

        return $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ]);
    }

    public function test_repeated_publishes_before_any_submission_keep_revision_v1(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Pra Isi');

        $v1 = $this->publishedVersion($form);
        $this->assertSame(1, $v1->version_no);
        $this->assertSame(1, $v1->revision_no);

        $schema2 = $this->schemaWithFields([
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Baru']),
            $this->textField('fld_alamat', 'alamat', ['label' => 'Alamat']),
        ], $this->baseSettings('Form Pra Isi'));

        $response = $this->publishSchema($admin, $form, $schema2);

        $response->assertOk()
            ->assertJsonPath('data.form.published_version_no', 2)
            ->assertJsonPath('data.form.published_revision_no', 1)
            ->assertJsonPath('data.published_version.version_no', 2)
            ->assertJsonPath('data.published_version.revision_no', 1)
            ->assertJsonPath('data.working_draft.version_no', 3);

        $v2 = $this->publishedVersion($form->refresh());
        $this->assertSame(2, $v2->version_no);
        $this->assertSame(1, $v2->revision_no);
        $this->assertSame(FormVersionStatus::Published, $v2->status);
        $this->assertSame(FormVersionStatus::Archived, $v1->fresh()->status);
        $this->assertSame(1, $v1->fresh()->revision_no);

        $this->actingAs($admin)
            ->get('/admin/forms')
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.id', $form->id)
                ->where('forms.0.published_version_no', 2)
                ->where('forms.0.published_revision_no', 1)
            );

        $this->actingAs($cs)
            ->get('/forms')
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.id', $form->id)
                ->where('forms.0.published_version_no', 2)
                ->where('forms.0.published_revision_no', 1)
            );
    }

    public function test_after_submission_only_structural_changes_increment_revision(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->textField('fld_alamat', 'alamat', ['label' => 'Alamat']),
        ], 'Form Pasca Isi');

        $v1 = $this->publishedVersion($form);
        $this->assertSame(1, $v1->revision_no);

        $s1 = $this->createSubmission($cs, $form, [
            'fld_nama' => 'Budi',
            'fld_alamat' => 'Jl Lama',
        ], $v1, Carbon::parse('2026-12-21 01:00:00', 'UTC'));

        // Cosmetic-only publish: label/placeholder/help/width, heading block,
        // and theme/footer/header copy change. Revision stays v1.
        $settings = $this->baseSettings('Judul Baru');
        $settings['theme']['primaryColor'] = '#000000';
        $settings['footer']['text'] = 'Footer Baru';

        $cosmetic = $this->schemaWithFields([
            [
                'id' => 'fld_heading',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul Baru',
            ],
            $this->textField('fld_nama', 'nama', [
                'label' => 'Nama Baru',
                'placeholder' => 'Isi nama',
                'helpText' => 'Bantuan',
                'width' => 6,
            ]),
            $this->textField('fld_alamat', 'alamat', [
                'label' => 'Alamat Baru',
                'width' => 6,
            ]),
        ], $settings);

        $response = $this->publishSchema($admin, $form, $cosmetic);

        $response->assertOk()
            ->assertJsonPath('data.form.published_version_no', 2)
            ->assertJsonPath('data.form.published_revision_no', 1)
            ->assertJsonPath('data.published_version.version_no', 2)
            ->assertJsonPath('data.published_version.revision_no', 1)
            ->assertJsonPath('data.working_draft.version_no', 3);

        $v2 = $this->publishedVersion($form->refresh());
        $this->assertSame(2, $v2->version_no);
        $this->assertSame(1, $v2->revision_no);
        $this->assertSame('Nama Baru', $v2->schema['sections'][0]['fields'][1]['label']);
        $this->assertSame($v1->id, $s1->fresh()->form_version_id);

        $this->actingAs($cs)
            ->get('/forms')
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.published_revision_no', 1)
            );

        // Structural publish: add a new field. Revision becomes v2 even
        // though the internal snapshot version is v3.
        $structural = $this->schemaWithFields([
            [
                'id' => 'fld_heading',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul Baru',
            ],
            $this->textField('fld_nama', 'nama', [
                'label' => 'Nama Baru',
                'placeholder' => 'Isi nama',
                'helpText' => 'Bantuan',
                'width' => 6,
            ]),
            $this->textField('fld_alamat', 'alamat', [
                'label' => 'Alamat Baru',
                'width' => 6,
            ]),
            [
                'id' => 'fld_email',
                'type' => 'email',
                'key' => 'email',
                'label' => 'Email',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
        ], $settings);

        $response = $this->publishSchema($admin, $form, $structural);

        $response->assertOk()
            ->assertJsonPath('data.form.published_version_no', 3)
            ->assertJsonPath('data.form.published_revision_no', 2)
            ->assertJsonPath('data.published_version.version_no', 3)
            ->assertJsonPath('data.published_version.revision_no', 2)
            ->assertJsonPath('data.working_draft.version_no', 4);

        $v3 = $this->publishedVersion($form->refresh());
        $this->assertSame(3, $v3->version_no);
        $this->assertSame(2, $v3->revision_no);
        $this->assertSame(FormVersionStatus::Archived, $v2->fresh()->status);
        $this->assertSame($v1->id, $s1->fresh()->form_version_id);

        // User-facing submission version is the business revision (v2, not
        // the internal snapshot v3).
        $s2 = $this->createSubmission($cs, $form, [
            'fld_nama' => 'Siti',
            'fld_alamat' => 'Jl Baru',
            'fld_email' => 'siti@example.com',
        ], $v3, Carbon::parse('2026-12-21 02:00:00', 'UTC'));

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.form_version_no', 2)
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.form_version_no', 1)
            );

        // Another cosmetic publish after submissions keeps revision v2.
        $cosmeticAgain = $this->schemaWithFields([
            [
                'id' => 'fld_heading',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul Baru',
            ],
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Terbaru']),
            $this->textField('fld_alamat', 'alamat', ['label' => 'Alamat Baru']),
            [
                'id' => 'fld_email',
                'type' => 'email',
                'key' => 'email',
                'label' => 'Email',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
        ], $settings);

        $response = $this->publishSchema($admin, $form, $cosmeticAgain);

        $response->assertOk()
            ->assertJsonPath('data.form.published_version_no', 4)
            ->assertJsonPath('data.form.published_revision_no', 2)
            ->assertJsonPath('data.published_version.revision_no', 2);

        $this->actingAs($admin)
            ->get('/admin/forms')
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.id', $form->id)
                ->where('forms.0.published_version_no', 4)
                ->where('forms.0.published_revision_no', 2)
            );

        $this->assertSame($v1->id, $s1->fresh()->form_version_id);
        $this->assertSame($v3->id, $s2->fresh()->form_version_id);
    }

    public function test_trashed_submission_history_still_counts_and_structural_changes_include_rule_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Sampah');

        $v1 = $this->publishedVersion($form);
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Budi'], $v1);
        $submission->delete();

        // Changing a field rule (required) after a trashed submission still
        // counts as a structural revision.
        $schema = $this->schemaWithFields([
            $this->textField('fld_nama', 'nama', [
                'label' => 'Nama',
                'required' => true,
            ]),
        ], $this->baseSettings('Form Sampah'));

        $response = $this->publishSchema($admin, $form, $schema);

        $response->assertOk()
            ->assertJsonPath('data.form.published_revision_no', 2)
            ->assertJsonPath('data.published_version.revision_no', 2)
            ->assertJsonPath('data.form.published_version_no', 2);

        $this->assertSame(2, $this->publishedVersion($form->refresh())->revision_no);
        $this->assertSame($v1->id, $submission->fresh()->form_version_id);
    }
}
