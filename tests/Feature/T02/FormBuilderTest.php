<?php

namespace Tests\Feature\T02;

use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\FormAssetService;
use App\Services\FormVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormBuilderTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    public function test_admin_can_create_form_with_default_draft_and_is_redirected_to_builder(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post('/admin/forms', ['name' => '  Form Umrah  ']);

        $form = Form::query()->firstOrFail();

        $response->assertRedirect(route('admin.forms.builder', $form));

        $this->assertSame('Form Umrah', $form->name);
        $this->assertSame(FormStatus::Draft, $form->status);
        $this->assertNull($form->current_version_id);
        $this->assertSame($admin->id, $form->created_by);

        $version = FormVersion::query()->firstOrFail();

        $this->assertSame($form->id, $version->form_id);
        $this->assertSame(1, $version->version_no);
        $this->assertSame(FormVersionStatus::Draft, $version->status);
        $this->assertNull($version->published_at);
        $this->assertNull($version->published_by);

        $schema = $version->schema;

        $this->assertSame(1, $schema['schemaVersion']);
        $this->assertSame('Bagian 1', $schema['sections'][0]['title']);
        $this->assertSame([], $schema['sections'][0]['fields']);
        $this->assertSame('Form Umrah', $schema['settings']['header']['title']);
        $this->assertSame('Kirim', $schema['settings']['submitLabel']);
        $this->assertSame('Jawaban berhasil dikirim.', $schema['settings']['successMessage']);
        $this->assertFalse($schema['settings']['submitRedirectEnabled']);
        $this->assertNull($schema['settings']['submitRedirectUrl']);
    }

    public function test_store_form_validates_name(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/forms', [])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)->post('/admin/forms', ['name' => '   '])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)->post('/admin/forms', ['name' => str_repeat('a', 256)])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('forms', 0);
        $this->assertDatabaseCount('form_versions', 0);
    }

    public function test_admin_forms_index_lists_forms_with_contract_props_ordered_by_updated_at_desc(): void
    {
        $admin = User::factory()->admin()->create();

        $older = $this->createFormViaService($admin, 'Form Lama');
        $newer = $this->createFormViaService($admin, 'Form Baru');

        DB::table('forms')->where('id', $older->id)->update(['updated_at' => Carbon::parse('2026-12-16T08:00:00Z')]);
        DB::table('forms')->where('id', $newer->id)->update(['updated_at' => Carbon::parse('2026-12-17T09:30:00Z')]);

        // Publish "Form Lama" so published_version_no is exercised as well.
        $draft = $this->workingDraft($older);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        $this->actingAs($admin)->postJson(route('admin.forms.publish', $older), ['version_id' => $draft->id])->assertOk();

        $this->actingAs($admin)
            ->get('/admin/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/index')
                ->has('forms', 2)
                ->where('forms', function ($forms): bool {
                    $forms = $forms instanceof Collection ? $forms->all() : (array) $forms;

                    return count($forms) === 2
                        && $forms[0]['name'] === 'Form Lama'
                        && $forms[1]['name'] === 'Form Baru'
                        && array_keys($forms[0]) === ['id', 'slug', 'name', 'category', 'status', 'published_version_no', 'published_revision_no', 'submissions_count', 'can_delete', 'updated_at']
                        && $forms[0]['slug'] === 'form-lama'
                        && $forms[0]['category']['name'] === 'Umum'
                        && $forms[0]['status'] === 'published'
                        && $forms[0]['published_version_no'] === 1
                        && $forms[0]['published_revision_no'] === 1
                        && $forms[0]['submissions_count'] === 0
                        && $forms[0]['can_delete'] === true
                        && $forms[1]['status'] === 'draft'
                        && $forms[1]['published_version_no'] === null
                        && $forms[1]['published_revision_no'] === null
                        && $forms[1]['submissions_count'] === 0
                        && $forms[1]['can_delete'] === true
                        && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $forms[0]['updated_at']) === 1
                        && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $forms[1]['updated_at']) === 1;
                })
            );
    }

    public function test_builder_props_match_contract_with_working_draft_and_assets(): void
    {
        Storage::fake('form_assets');
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Builder');

        $asset = app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image('logo.png', 40, 40),
        );

        $draft = $this->workingDraft($form);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();

        $this->actingAs($admin)
            ->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/builder')
                ->where('form', function ($payload) use ($form): bool {
                    $payload = $payload instanceof Collection ? $payload->all() : (array) $payload;

                    return is_array($payload)
                        && array_keys($payload) === [
                            'id', 'slug', 'name', 'description', 'category', 'status', 'current_version_id', 'published_version_no', 'published_revision_no',
                        ]
                        && $payload['id'] === $form->id
                        && $payload['slug'] === 'form-builder'
                        && $payload['name'] === 'Form Builder'
                        && $payload['description'] === null
                        && $payload['category']['name'] === 'Umum'
                        && $payload['status'] === 'draft'
                        && $payload['current_version_id'] === null
                        && $payload['published_version_no'] === null
                        && $payload['published_revision_no'] === null;
                })
                ->where('version', function ($payload) use ($draft): bool {
                    $payload = $payload instanceof Collection ? $payload->all() : (array) $payload;

                    return is_array($payload)
                        && array_keys($payload) === ['id', 'version_no', 'status', 'schema', 'updated_at']
                        && $payload['id'] === $draft->id
                        && $payload['version_no'] === 1
                        && $payload['status'] === 'draft'
                        && $payload['schema']['schemaVersion'] === 1
                        && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $payload['updated_at']) === 1;
                })
                ->where('assets', [
                    [
                        'id' => $asset->id,
                        'url' => '/form-assets/'.$asset->id,
                        'name' => 'logo.png',
                        'mime_type' => 'image/png',
                        'size_bytes' => $asset->size_bytes,
                    ],
                ])
            );
    }

    public function test_save_draft_persists_valid_schema_and_returns_contract_payload(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin);
        $draft = $this->workingDraft($form);
        $schema = $this->validSingleFieldSchema();

        $response = $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $schema,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['version' => ['id', 'version_no', 'status', 'schema', 'updated_at']]])
            ->assertJsonPath('data.version.id', $draft->id)
            ->assertJsonPath('data.version.version_no', 1)
            ->assertJsonPath('data.version.status', 'draft')
            ->assertJsonPath('data.version.schema.sections.0.fields.0.id', 'fld_nama_lengkap');

        $fresh = $draft->fresh();
        $this->assertSame('Nama Lengkap', $fresh->schema['sections'][0]['fields'][0]['label']);
        $this->assertSame(FormVersionStatus::Draft, $fresh->status);
    }

    public function test_save_draft_accepts_partial_field_that_publish_rejects(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Parsial');
        $draft = $this->workingDraft($form);

        $partial = $this->schemaWithFields([
            [
                'id' => 'fld_nama_lengkap',
                'type' => 'text',
                'width' => 12,
                'label' => '',
            ],
        ]);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $partial,
        ])->assertOk();

        $this->assertSame('', $draft->fresh()->schema['sections'][0]['fields'][0]['label']);

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertStatus(422)->assertJsonValidationErrors('schema');

        $this->assertSame(FormStatus::Draft, $form->fresh()->status);
        $this->assertSame(FormVersionStatus::Draft, $draft->fresh()->status);
    }

    public function test_save_draft_invalid_schema_returns_422_schema_errors_without_changing_data(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin);
        $draft = $this->workingDraft($form);
        $before = $draft->schema;

        $invalidSchemas = [
            ['schemaVersion' => 2, 'sections' => [], 'settings' => []],
            ['schemaVersion' => 1, 'sections' => 'not-array', 'settings' => []],
            ['schemaVersion' => 1, 'sections' => [['id' => 'bad_id', 'fields' => []]], 'settings' => []],
            ['schemaVersion' => 1, 'sections' => [['id' => 'sec_a', 'fields' => [['id' => 'fld_nama_lengkap', 'type' => 'unknown', 'width' => 13]]]], 'settings' => []],
            ['schemaVersion' => 1, 'sections' => [['id' => 'sec_a', 'fields' => [['id' => 'fld_nama_lengkap', 'type' => 'text', 'width' => 12, 'key' => 'nama', 'label' => 'Nama', 'required' => 'yes']]]], 'settings' => []],
            ['schemaVersion' => 1, 'sections' => [], 'settings' => 'not-object'],
        ];

        foreach ($invalidSchemas as $schema) {
            $response = $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
                'version_id' => $draft->id,
                'schema' => $schema,
            ]);

            $response->assertStatus(422);
            $errors = $response->json('errors.schema');
            $this->assertIsArray($errors);
            $this->assertNotEmpty($errors);
            $this->assertIsString($errors[0]);
        }

        $response = $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => 'not-an-object',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('schema');

        $this->assertSame($before, $draft->fresh()->schema);
    }

    public function test_save_draft_rejects_foreign_published_or_archived_versions(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form A');
        $other = $this->createFormViaService($admin, 'Form B');
        $draft = $this->workingDraft($form);
        $otherDraft = $this->workingDraft($other);

        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])->assertOk();

        $publishedId = $draft->id;
        $freshDraft = $this->workingDraft($form);

        // Foreign form draft.
        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $otherDraft->id,
            'schema' => $this->validSingleFieldSchema(),
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        // Published version of the same form.
        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $publishedId,
            'schema' => $this->validSingleFieldSchema(),
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        // Unknown version.
        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => 999999,
            'schema' => $this->validSingleFieldSchema(),
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        // Archived form.
        $this->actingAs($admin)->postJson(route('admin.forms.archive', $form))->assertOk();

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $freshDraft->id,
            'schema' => $this->validSingleFieldSchema(),
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        $this->assertEquals($this->validSingleFieldSchema(), $draft->fresh()->schema);
    }

    public function test_publish_promotes_draft_creates_working_draft_and_logs_activity(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Publish');
        $draft = $this->workingDraft($form);
        $schema = $this->validSingleFieldSchema();

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $schema,
        ])->assertOk();

        $response = $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'form' => ['id', 'slug', 'name', 'status', 'current_version_id', 'published_version_no', 'published_revision_no'],
                    'published_version' => ['id', 'version_no', 'revision_no', 'published_at'],
                    'working_draft' => ['id', 'version_no'],
                ],
            ])
            ->assertJsonPath('data.form.id', $form->id)
            ->assertJsonPath('data.form.slug', 'form-publish')
            ->assertJsonPath('data.form.name', 'Form Publish')
            ->assertJsonPath('data.form.status', 'published')
            ->assertJsonPath('data.form.current_version_id', $draft->id)
            ->assertJsonPath('data.form.published_version_no', 1)
            ->assertJsonPath('data.form.published_revision_no', 1)
            ->assertJsonPath('data.published_version.id', $draft->id)
            ->assertJsonPath('data.published_version.version_no', 1)
            ->assertJsonPath('data.published_version.revision_no', 1)
            ->assertJsonPath('data.working_draft.version_no', 2);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $response->json('data.published_version.published_at'),
        );

        $freshForm = $form->fresh();
        $this->assertSame(FormStatus::Published, $freshForm->status);
        $this->assertSame($draft->id, $freshForm->current_version_id);

        $published = $draft->fresh();
        $this->assertSame(FormVersionStatus::Published, $published->status);
        $this->assertSame(1, $published->revision_no);
        $this->assertNotNull($published->published_at);
        $this->assertSame($admin->id, $published->published_by);
        $this->assertEquals($schema, $published->schema);

        $working = FormVersion::query()
            ->where('form_id', $form->id)
            ->where('status', FormVersionStatus::Draft->value)
            ->firstOrFail();

        $this->assertSame(2, $working->version_no);
        $this->assertEquals($schema, $working->schema);
        $this->assertSame($response->json('data.working_draft.id'), $working->id);
        $this->assertSame(2, FormVersion::query()->where('form_id', $form->id)->count());

        $log = ActivityLog::query()->where('action', 'form_published')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(Form::class, $log->subject_type);
        $this->assertSame($form->id, $log->subject_id);
        $this->assertSame($form->id, $log->metadata['form_id'] ?? null);
        $this->assertSame($draft->id, $log->metadata['version_id'] ?? null);
        $this->assertArrayNotHasKey('answers', $log->metadata ?? []);
    }

    public function test_publishing_next_version_archives_previous_published_version(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Dua Versi');

        $draft1 = $this->workingDraft($form);
        $schema1 = $this->validSingleFieldSchema();
        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft1->id,
            'schema' => $schema1,
        ])->assertOk();
        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), ['version_id' => $draft1->id])->assertOk();

        $draft2 = $this->workingDraft($form);
        $this->assertSame(2, $draft2->version_no);

        $schema2 = $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['label' => 'Nama Lengkap Revisi']),
        ]);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft2->id,
            'schema' => $schema2,
        ])->assertOk();

        $response = $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft2->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.form.current_version_id', $draft2->id)
            ->assertJsonPath('data.form.published_version_no', 2)
            ->assertJsonPath('data.published_version.version_no', 2)
            ->assertJsonPath('data.working_draft.version_no', 3);

        $this->assertSame(FormVersionStatus::Archived, $draft1->fresh()->status);
        $this->assertSame(FormVersionStatus::Published, $draft2->fresh()->status);

        $versions = FormVersion::query()->where('form_id', $form->id)->orderBy('version_no')->get();
        $this->assertCount(3, $versions);
        $this->assertSame([1, 2, 3], $versions->pluck('version_no')->all());
        $this->assertSame(
            ['archived', 'published', 'draft'],
            $versions->map(fn (FormVersion $version): string => $version->status->value)->all(),
        );
        $this->assertEquals($schema1, $versions[0]->schema);
        $this->assertEquals($schema2, $versions[1]->schema);
        $this->assertEquals($schema2, $versions[2]->schema);

        $this->assertSame(2, ActivityLog::query()->where('action', 'form_published')->count());
    }

    public function test_publish_invalid_schema_does_not_change_any_state(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin);
        $draft = $this->setDraftSchema($form, ['schemaVersion' => 1, 'sections' => [], 'settings' => []]);

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertStatus(422)->assertJsonValidationErrors('schema');

        $this->assertSame(FormStatus::Draft, $form->fresh()->status);
        $this->assertNull($form->fresh()->current_version_id);
        $this->assertSame(FormVersionStatus::Draft, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->published_at);
        $this->assertNull($draft->fresh()->published_by);
        $this->assertSame(1, FormVersion::query()->where('form_id', $form->id)->count());
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_published')->count());
    }

    public function test_publish_rejects_form_without_answerable_fields_or_with_invalid_presentation_only(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin);
        $draft = $this->setDraftSchema($form, $this->schemaWithFields([
            ['id' => 'fld_heading', 'type' => 'heading', 'width' => 12, 'text' => 'Judul'],
        ]));

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertStatus(422)->assertJsonValidationErrors('schema');

        $this->assertSame(FormStatus::Draft, $form->fresh()->status);
        $this->assertSame(FormVersionStatus::Draft, $draft->fresh()->status);
        $this->assertSame(1, FormVersion::query()->where('form_id', $form->id)->count());
    }

    public function test_publish_rejects_wrong_version_id_and_archived_form(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form A');
        $other = $this->createFormViaService($admin, 'Form B');
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $otherDraft = $this->setDraftSchema($other, $this->validSingleFieldSchema());

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $otherDraft->id,
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        $this->actingAs($admin)->postJson(route('admin.forms.archive', $form))->assertOk();

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        $this->assertSame(FormStatus::Archived, $form->fresh()->status);
        $this->assertSame(FormVersionStatus::Draft, $draft->fresh()->status);
        $this->assertNull($form->fresh()->current_version_id);
    }

    public function test_published_schema_is_immutable_while_editing_working_draft(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Immutable');
        $draft = $this->workingDraft($form);
        $schemaA = $this->validSingleFieldSchema();

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $schemaA,
        ])->assertOk();
        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertOk();

        $published = $draft->fresh();
        $working = $this->workingDraft($form);
        $schemaB = $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['label' => 'Nama Baru Di Draft']),
            $this->textField('fld_alamat_lengkap', 'alamat_lengkap', ['label' => 'Alamat']),
        ]);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $working->id,
            'schema' => $schemaB,
        ])->assertOk();

        $this->assertEquals($schemaA, $published->fresh()->schema);
        $this->assertSame(FormVersionStatus::Published, $published->fresh()->status);
        $this->assertSame($published->id, $form->fresh()->current_version_id);
        $this->assertEquals($schemaB, $working->fresh()->schema);

        // Builder now edits the working draft, never the published schema.
        $this->actingAs($admin)
            ->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('version.id', $working->id)
                ->where('version.version_no', 2)
                ->where('form.status', 'published')
                ->where('form.current_version_id', $published->id)
                ->where('form.published_version_no', 1)
            );

        // The published version can never be written through the builder route.
        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $published->id,
            'schema' => $schemaB,
        ])->assertStatus(422)->assertJsonValidationErrors('version_id');

        $this->assertEquals($schemaA, $published->fresh()->schema);
    }

    public function test_preview_uses_saved_draft_and_writes_nothing(): void
    {
        Storage::fake('form_assets');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Preview');
        $draft = $this->workingDraft($form);
        $schema = $this->validSingleFieldSchema();

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $schema,
        ])->assertOk();
        $draft->refresh();

        $asset = app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image('header.jpg', 30, 20),
        );

        $versionsBefore = FormVersion::query()->count();
        $assetsBefore = DB::table('form_assets')->count();
        $logsBefore = ActivityLog::query()->count();
        $formUpdatedBefore = DB::table('forms')->where('id', $form->id)->value('updated_at');

        $this->actingAs($admin)
            ->get(route('admin.forms.preview', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/preview')
                ->where('form', ['id' => $form->id, 'slug' => 'form-preview', 'name' => 'Form Preview'])
                ->where('version', function ($payload) use ($draft): bool {
                    $payload = $payload instanceof Collection ? $payload->all() : (array) $payload;

                    return is_array($payload)
                        && array_keys($payload) === ['id', 'version_no', 'status', 'schema']
                        && $payload['id'] === $draft->id
                        && $payload['version_no'] === 1
                        && $payload['status'] === 'draft'
                        && $payload['schema'] == $draft->schema;
                })
                ->where('assets.0.id', $asset->id)
                ->where('assets.0.url', '/form-assets/'.$asset->id)
                ->where('preview', true)
            );

        $this->assertSame($versionsBefore, FormVersion::query()->count());
        $this->assertSame($assetsBefore, DB::table('form_assets')->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertSame($formUpdatedBefore, DB::table('forms')->where('id', $form->id)->value('updated_at'));
        Queue::assertNothingPushed();
    }

    public function test_preview_still_works_for_archived_form(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Arsip');
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());

        $this->actingAs($admin)->postJson(route('admin.forms.archive', $form))->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.forms.preview', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/preview')
                ->where('form.name', 'Form Arsip')
                ->where('version.id', $draft->id)
                ->where('version.status', 'draft')
                ->where('preview', true)
            );
    }

    public function test_archive_is_idempotent_and_logs_only_once(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Arsip');

        $this->actingAs($admin)->postJson(route('admin.forms.archive', $form))
            ->assertOk()
            ->assertExactJson(['data' => ['form' => ['id' => $form->id, 'status' => 'archived']]]);

        $this->assertSame(FormStatus::Archived, $form->fresh()->status);
        $this->assertSame(1, ActivityLog::query()->where('action', 'form_archived')->count());

        $this->actingAs($admin)->postJson(route('admin.forms.archive', $form))
            ->assertOk()
            ->assertExactJson(['data' => ['form' => ['id' => $form->id, 'status' => 'archived']]]);

        $this->assertSame(1, ActivityLog::query()->where('action', 'form_archived')->count());

        $log = ActivityLog::query()->where('action', 'form_archived')->firstOrFail();
        $this->assertSame(['form_id' => $form->id], $log->metadata);
        $this->assertSame($admin->id, $log->user_id);
    }

    public function test_archived_form_keeps_versions_and_data(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Arsip Data');
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])->assertOk();

        $versionsBefore = FormVersion::query()->where('form_id', $form->id)->count();
        $schemaBefore = $draft->fresh()->schema;

        $this->actingAs($admin)->postJson(route('admin.forms.archive', $form))->assertOk();

        $this->assertSame(FormStatus::Archived, $form->fresh()->status);
        $this->assertSame($versionsBefore, FormVersion::query()->where('form_id', $form->id)->count());
        $this->assertEquals($schemaBefore, $draft->fresh()->schema);
        $this->assertSame($draft->id, $form->fresh()->current_version_id);
    }

    public function test_route_names_and_paths_exist_for_builder_module(): void
    {
        $expected = [
            'admin.forms.index' => 'admin/forms',
            'admin.forms.store' => 'admin/forms',
            'admin.forms.builder' => 'admin/forms/{form}/builder',
            'admin.forms.builder.save' => 'admin/forms/{form}/builder',
            'admin.forms.publish' => 'admin/forms/{form}/publish',
            'admin.forms.archive' => 'admin/forms/{form}/archive',
            'admin.forms.preview' => 'admin/forms/{form}/preview',
            'admin.forms.assets.store' => 'admin/forms/{form}/assets',
            'form-assets.show' => 'form-assets/{formAsset}',
        ];

        $router = app('router');

        foreach ($expected as $name => $path) {
            $this->assertTrue($router->has($name), "Route [{$name}] is missing.");
            $this->assertSame($path, $router->getRoutes()->getByName($name)?->uri());
        }
    }

    public function test_form_version_service_is_used_for_default_schema_creation(): void
    {
        $admin = User::factory()->admin()->create();
        $service = app(FormVersionService::class);
        $form = $service->createFormWithDefaultDraft($admin, 'Form Service');
        $draft = $service->workingDraft($form);

        $this->assertNull($service->publishedVersion($form));
        $this->assertSame('Form Service', $draft->schema['settings']['header']['title']);
        $this->assertSame('sec_bagian_1', $draft->schema['sections'][0]['id']);
    }
}
