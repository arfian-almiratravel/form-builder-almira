<?php

namespace Tests\Feature\T03;

use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\User;
use App\Services\FormArchiver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

class DraftTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function draftFields(): array
    {
        return [
            [
                'id' => 'fld_heading',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul',
            ],
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => true,
            ]),
            [
                'id' => 'fld_email',
                'type' => 'email',
                'key' => 'email',
                'label' => 'Email',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_umur',
                'type' => 'number',
                'key' => 'umur',
                'label' => 'Umur',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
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
                'maxFiles' => 2,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function putDraft(User $user, Form $form, array $answers): TestResponse
    {
        return $this->from(route('forms.fill', $form))
            ->actingAs($user)
            ->put(route('forms.draft.save', $form), ['answers' => $answers]);
    }

    public function test_draft_saves_partial_answers_replaces_previous_and_stays_private(): void
    {
        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create();
        $csB = User::factory()->create();
        $form = $this->publishFields($admin, $this->draftFields(), 'Form Draft');
        $version = $this->publishedVersion($form);

        $response = $this->putDraft($csA, $form, [
            'fld_nama_lengkap' => '  Nama A  ',
            'fld_email' => 'bukan-email', // draft does not enforce email format
        ]);

        $response->assertRedirect(route('forms.fill', $form))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Draft tersimpan.');

        $draft = SubmissionDraft::query()->firstOrFail();
        $this->assertSame($form->id, $draft->form_id);
        $this->assertSame($version->id, $draft->form_version_id);
        $this->assertSame($csA->id, $draft->user_id);
        $this->assertSame('Nama A', $draft->answers['fld_nama_lengkap'] ?? null);
        $this->assertSame('bukan-email', $draft->answers['fld_email'] ?? null);
        $this->assertDatabaseCount('submissions', 0);

        // Replace (not patch): omitted keys are removed.
        $this->putDraft($csA, $form, ['fld_nama_lengkap' => 'Nama Baru'])
            ->assertRedirect(route('forms.fill', $form))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Draft tersimpan.');

        $this->assertSame(1, SubmissionDraft::query()->where('form_id', $form->id)->where('user_id', $csA->id)->count());
        $draft->refresh();
        $this->assertSame(['fld_nama_lengkap' => 'Nama Baru'], $draft->answers);

        // Other users only see their own draft (never A's draft).
        $this->actingAs($csB)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('draft', null)->where('files', []));

        $this->actingAs($csB)->get('/forms')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('forms.0.draft', null));

        $this->actingAs($csA)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('draft.answers.fld_nama_lengkap', 'Nama Baru')
                ->missing('draft.answers.fld_email')
            );

        // Each user has one own draft row; total per user+form is unique.
        $this->putDraft($csB, $form, ['fld_nama_lengkap' => 'Nama B'])
            ->assertSessionHasNoErrors();
        $this->putDraft($csB, $form, ['fld_nama_lengkap' => 'Nama B 2'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, SubmissionDraft::query()->where('form_id', $form->id)->count());
        $this->assertSame(1, SubmissionDraft::query()->where('form_id', $form->id)->where('user_id', $csB->id)->count());

        // Admin may also own a draft on the published form.
        $this->putDraft($admin, $form, ['fld_nama_lengkap' => 'Nama Admin'])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, SubmissionDraft::query()->where('form_id', $form->id)->count());

        $draftA = SubmissionDraft::query()->where('user_id', $csA->id)->firstOrFail();
        $this->assertTrue(Gate::forUser($csA)->allows('view', $draftA));
        $this->assertFalse(Gate::forUser($csB)->allows('view', $draftA));
        $this->assertFalse(Gate::forUser($admin)->allows('update', $draftA));
    }

    public function test_draft_accepts_partial_and_invalid_format_values_without_required_enforcement(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->draftFields());

        $this->putDraft($cs, $form, [
            'fld_umur' => 'belum angka', // number type not enforced in draft
            'fld_email' => '',
        ])->assertSessionHasNoErrors();

        $draft = SubmissionDraft::query()->firstOrFail();
        $this->assertSame('belum angka', $draft->answers['fld_umur'] ?? null);
        $this->assertNull($draft->answers['fld_email'] ?? null);
    }

    public function test_draft_validation_rejects_missing_answers_unknown_keys_and_bad_shapes(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->draftFields(), 'Form Validasi Draft');
        $url = route('forms.draft.save', $form);

        $this->from(route('forms.fill', $form))->actingAs($cs)
            ->put($url, [])
            ->assertSessionHasErrors('answers');

        $this->from(route('forms.fill', $form))->actingAs($cs)
            ->put($url, ['answers' => 'bukan-objek'])
            ->assertSessionHasErrors('answers');

        $this->putDraft($cs, $form, ['fld_asing' => 'x'])
            ->assertSessionHasErrors('answers');

        // Presentation fields are not answerable.
        $this->putDraft($cs, $form, ['fld_heading' => 'x'])
            ->assertSessionHasErrors('answers');

        $this->putDraft($cs, $form, [
            'fld_nama_lengkap' => ['nested' => 'array'],
        ])->assertSessionHasErrors('answers.fld_nama_lengkap');

        $this->putDraft($cs, $form, [
            'fld_nama_lengkap' => true,
        ])->assertSessionHasErrors('answers.fld_nama_lengkap');

        $this->putDraft($cs, $form, [
            'fld_umur' => 1.5,
        ])->assertSessionHasErrors('answers.fld_umur');

        $this->putDraft($cs, $form, [
            'fld_umur' => ['1'],
        ])->assertSessionHasErrors('answers.fld_umur');

        $this->putDraft($cs, $form, [
            'fld_berkas' => '99',
        ])->assertSessionHasErrors('answers.fld_berkas');

        $this->putDraft($cs, $form, [
            'fld_berkas' => ['bukan-angka'],
        ])->assertSessionHasErrors('answers.fld_berkas');

        $this->putDraft($cs, $form, [
            'fld_berkas' => [12],
        ])->assertSessionHasErrors('answers.fld_berkas');

        $this->assertSame(0, SubmissionDraft::query()->count());
    }

    public function test_draft_validation_checks_file_ownership_unbound_status_and_field(): void
    {
        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create();
        $csB = User::factory()->create();
        $form = $this->publishFields($admin, $this->draftFields(), 'Form File Draft');
        $version = $this->publishedVersion($form);

        $owned = $this->createStoredFile($version, 'fld_berkas', $csA);
        $otherUserFile = $this->createStoredFile($version, 'fld_berkas', $csB);
        $wrongFieldFile = $this->createStoredFile($version, 'fld_nama_lengkap', $csA);

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $version->id,
            'created_by' => $csB->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '11111111-1111-4111-8111-111111111111',
        ]);
        $boundFile = $this->createStoredFile($version, 'fld_berkas', $csA, 'terikat.jpg', 'image/jpeg', 128, $submission->id);

        $otherForm = $this->publishFields($admin, $this->draftFields(), 'Form Lain');
        $otherFormFile = $this->createStoredFile($this->publishedVersion($otherForm), 'fld_berkas', $csA);

        $this->putDraft($csA, $form, ['fld_berkas' => [(string) $otherUserFile->id]])
            ->assertSessionHasErrors('answers.fld_berkas');

        $this->putDraft($csA, $form, ['fld_berkas' => [(string) $wrongFieldFile->id]])
            ->assertSessionHasErrors('answers.fld_berkas');

        $this->putDraft($csA, $form, ['fld_berkas' => [(string) $boundFile->id]])
            ->assertSessionHasErrors('answers.fld_berkas');

        $this->putDraft($csA, $form, ['fld_berkas' => [(string) $otherFormFile->id]])
            ->assertSessionHasErrors('answers.fld_berkas');

        $this->putDraft($csA, $form, ['fld_berkas' => ['999999']])
            ->assertSessionHasErrors('answers.fld_berkas');

        $this->assertSame(0, SubmissionDraft::query()->count());

        $this->putDraft($csA, $form, ['fld_berkas' => [(string) $owned->id]])
            ->assertSessionHasNoErrors();

        $draft = SubmissionDraft::query()->firstOrFail();
        $this->assertSame([(string) $owned->id], $draft->answers['fld_berkas'] ?? null);

        // Null file value is acceptable in a draft.
        $this->putDraft($csA, $form, ['fld_berkas' => null])
            ->assertSessionHasNoErrors();
    }

    public function test_draft_save_rebinds_stale_unbound_file_to_current_published_version(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->draftFields(), 'Form Rebind');
        $v1 = $this->publishedVersion($form);
        $file = $this->createStoredFile($v1, 'fld_berkas', $cs);

        $this->publishNewVersion($admin, $form, $this->draftFields());
        $form->refresh();
        $v2 = $this->publishedVersion($form);

        $this->putDraft($cs, $form, ['fld_berkas' => [(string) $file->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($v2->id, $file->refresh()->form_version_id);
        $this->assertSame($v2->id, SubmissionDraft::query()->firstOrFail()->form_version_id);
    }

    public function test_draft_and_submit_routes_return_404_for_draft_or_archived_forms_and_redirect_guests(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $draftForm = $this->createFormViaService($admin, 'Form Belum Publik');
        $archived = $this->publishFields($admin, $this->draftFields(), 'Form Diarsip');
        app(FormArchiver::class)->archive($archived, $admin);

        foreach ([$draftForm, $archived] as $form) {
            $this->actingAs($cs)->put(route('forms.draft.save', $form), ['answers' => []])
                ->assertNotFound();

            $this->actingAs($cs)->post(route('forms.submit', $form), [
                'answers' => [],
                'idempotency_key' => '22222222-2222-4222-8222-222222222222',
            ])->assertNotFound();
        }

        $published = $this->publishFields($admin, $this->draftFields(), 'Form Publik');

        auth()->logout();
        $this->put(route('forms.draft.save', $published), ['answers' => []])->assertRedirect(route('login'));

        $this->assertSame(0, SubmissionDraft::query()->count());
    }
}
