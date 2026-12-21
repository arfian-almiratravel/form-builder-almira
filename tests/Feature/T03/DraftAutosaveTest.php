<?php

namespace Tests\Feature\T03;

use App\Models\SubmissionDraft;
use App\Models\User;

class DraftAutosaveTest extends T03TestCase
{
    public function test_fill_page_is_served_with_no_store_headers(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);

        $response = $this->actingAs($cs)->get(route('forms.fill', $form));

        $response->assertOk();

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
    }

    public function test_draft_save_json_returns_autosave_payload_and_persists_answers(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);

        $response = $this->actingAs($cs)->putJson(route('forms.draft.save', $form), [
            'answers' => ['fld_nama' => 'Budi'],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.draft.answers.fld_nama', 'Budi')
            ->assertJsonStructure([
                'data' => [
                    'draft' => ['answers', 'updated_at'],
                ],
            ]);

        $draft = SubmissionDraft::query()->where('form_id', $form->id)->where('user_id', $cs->id)->firstOrFail();
        $this->assertSame(['fld_nama' => 'Budi'], $draft->answers);
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));

        $this->actingAs($cs)->putJson(route('forms.draft.save', $form), [
            'answers' => ['fld_nama' => 'Budi Santoso'],
        ])->assertOk()->assertJsonPath('data.draft.answers.fld_nama', 'Budi Santoso');

        $draft->refresh();
        $this->assertSame(['fld_nama' => 'Budi Santoso'], $draft->answers);
        $this->assertSame(1, SubmissionDraft::query()->where('form_id', $form->id)->where('user_id', $cs->id)->count());
    }

    public function test_invalid_draft_json_returns_422_without_changing_existing_draft(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);

        $this->actingAs($cs)->putJson(route('forms.draft.save', $form), [
            'answers' => ['fld_nama' => 'Draft Lama'],
        ])->assertOk();

        $this->actingAs($cs)->putJson(route('forms.draft.save', $form), [
            'answers' => ['fld_tidak_dikenal' => 'x'],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('answers');

        $draft = SubmissionDraft::query()->where('form_id', $form->id)->where('user_id', $cs->id)->firstOrFail();
        $this->assertSame(['fld_nama' => 'Draft Lama'], $draft->answers);
    }
}
