<?php

namespace Tests\Feature\T05;

use App\Enums\FormStatus;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\FormCategory;
use App\Models\FormTemplate;
use App\Models\FormVersion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\FormVersionService;
use App\Support\PermissionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\T04\T04TestCase;

class ActivityHistoryTest extends T04TestCase
{
    private function roleId(string $slug): int
    {
        return (int) Role::query()->where('slug', $slug)->value('id');
    }

    private function makeAdmin(string $name = 'Admin Riwayat', ?string $email = null): User
    {
        return User::factory()->admin()->create([
            'name' => $name,
            'email' => $email ?? 'admin.riwayat@example.test',
            'password_set_at' => now(),
        ]);
    }

    private function makeUserWithRole(string $slug, string $name, string $email): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role_id' => $this->roleId($slug),
            'password_set_at' => now(),
            'two_factor_method' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function makeCustomRole(string $name, array $permissionKeys): Role
    {
        $role = Role::query()->create([
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => null,
            'is_system' => false,
        ]);

        $role->permissions()->sync(
            Permission::query()->whereIn('key', $permissionKeys)->pluck('id')->all(),
        );

        return $role;
    }

    /**
     * Buat form + draft tanpa mencatat activity log (untuk mengisolasi test riwayat).
     *
     * @return array{form: Form, version: FormVersion}
     */
    private function createSilentForm(User $admin, string $name): array
    {
        $category = FormCategory::query()->create([
            'name' => 'Kategori '.$name,
            'sort_order' => 10,
            'is_active' => true,
        ]);

        $form = Form::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'description' => null,
            'status' => FormStatus::Draft,
            'current_version_id' => null,
            'created_by' => $admin->id,
        ]);

        $version = app(FormVersionService::class)->createDefaultDraft($form);

        return ['form' => $form, 'version' => $version];
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>|null  $actual
     */
    private function assertMetadata(array $expected, ?array $actual): void
    {
        $actual ??= [];
        $this->assertEquals($expected, $actual);
    }

    public function test_history_permission_is_seeded_for_admin_and_manager_and_gates_route(): void
    {
        $this->assertContains(PermissionCatalog::HISTORY_VIEW, PermissionCatalog::keys());
        $this->assertDatabaseHas('permissions', ['key' => PermissionCatalog::HISTORY_VIEW]);

        $adminRole = Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail();
        $managerRole = Role::query()->where('slug', Role::SLUG_MANAGER)->firstOrFail();
        $csRole = Role::query()->where('slug', Role::SLUG_CS)->firstOrFail();
        $opsRole = Role::query()->where('slug', Role::SLUG_OPERASIONAL)->firstOrFail();

        $this->assertTrue($adminRole->permissionKeys() === PermissionCatalog::keys());
        $this->assertContains(PermissionCatalog::HISTORY_VIEW, $managerRole->permissionKeys());
        $this->assertNotContains(PermissionCatalog::HISTORY_VIEW, $csRole->permissionKeys());
        $this->assertNotContains(PermissionCatalog::HISTORY_VIEW, $opsRole->permissionKeys());

        $cases = [
            Role::SLUG_ADMIN => true,
            Role::SLUG_MANAGER => true,
            Role::SLUG_CS => false,
            Role::SLUG_OPERASIONAL => false,
        ];

        foreach ($cases as $slug => $allowed) {
            $user = $this->makeUserWithRole($slug, 'Pengguna '.$slug, $slug.'.history@example.test');

            $this->actingAs($user)
                ->get('/forms')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('auth.can.viewHistory', $allowed)
                );

            if ($allowed) {
                $this->actingAs($user)
                    ->get(route('admin.history.index'))
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('admin/history/index')
                        ->where('auth.can.viewHistory', true)
                    );
            } else {
                $this->actingAs($user)
                    ->get(route('admin.history.index'))
                    ->assertForbidden();
            }
        }

        $historyRole = $this->makeCustomRole('Pemantau Riwayat', [
            PermissionCatalog::HISTORY_VIEW,
        ]);
        $historyViewer = $this->makeUserWithRole($historyRole->slug, 'Pemantau', 'pemantau.history@example.test');

        $this->actingAs($historyViewer)->get(route('admin.history.index'))->assertOk();
        $this->actingAs($historyViewer)->get(route('admin.forms.index'))->assertForbidden();
    }

    public function test_form_draft_category_asset_publish_and_archive_actions_are_logged(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('admin.forms.store'), ['name' => 'Form Riwayat Lengkap'])
            ->assertRedirect();

        $form = Form::query()->where('name', 'Form Riwayat Lengkap')->firstOrFail();
        $category = FormCategory::query()->findOrFail($form->category_id);
        $draft = $this->workingDraft($form);

        $createdLog = ActivityLog::query()->where('action', 'form_created')->firstOrFail();
        $this->assertSame($admin->id, $createdLog->user_id);
        $this->assertSame(Form::class, $createdLog->subject_type);
        $this->assertSame($form->id, $createdLog->subject_id);
        $this->assertMetadata([
            'form_id' => $form->id,
            'category_id' => $category->id,
            'category_name' => $category->name,
            'template_id' => null,
        ], $createdLog->metadata);

        $schema = $this->validSingleFieldSchema();

        $this->actingAs($admin)
            ->putJson(route('admin.forms.builder.save', $form), [
                'version_id' => $draft->id,
                'schema' => $schema,
            ])
            ->assertOk();

        $savedLog = ActivityLog::query()->where('action', 'form_draft_saved')->firstOrFail();
        $this->assertSame($admin->id, $savedLog->user_id);
        $this->assertSame(Form::class, $savedLog->subject_type);
        $this->assertSame($form->id, $savedLog->subject_id);
        $this->assertMetadata([
            'form_id' => $form->id,
            'version_id' => $draft->id,
            'version_no' => 1,
            'sections_count' => 1,
            'fields_count' => 1,
        ], $savedLog->metadata);

        $newCategory = FormCategory::query()->create([
            'name' => 'Umroh Riwayat',
            'sort_order' => 4,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->putJson(route('admin.forms.category.update', $form), [
                'category_id' => $newCategory->id,
            ])
            ->assertOk();

        $categoryLogs = ActivityLog::query()->where('action', 'form_category_changed')->get();
        $this->assertCount(1, $categoryLogs);
        $categoryLog = $categoryLogs->firstOrFail();
        $this->assertSame($admin->id, $categoryLog->user_id);
        $this->assertMetadata([
            'form_id' => $form->id,
            'from_category_id' => $category->id,
            'from_category_name' => $category->name,
            'to_category_id' => $newCategory->id,
            'to_category_name' => $newCategory->name,
        ], $categoryLog->metadata);

        // Selecting the same category again must not add another log.
        $this->actingAs($admin)
            ->putJson(route('admin.forms.category.update', $form), [
                'category_id' => $newCategory->id,
            ])
            ->assertOk();
        $this->assertSame(1, ActivityLog::query()->where('action', 'form_category_changed')->count());

        $this->actingAs($admin)
            ->post(route('admin.forms.assets.store', $form), [
                'file' => UploadedFile::fake()->image('rahasia-logo.jpg', 40, 20),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $assetLog = ActivityLog::query()->where('action', 'form_asset_uploaded')->firstOrFail();
        $this->assertSame($admin->id, $assetLog->user_id);
        $this->assertSame(Form::class, $assetLog->subject_type);
        $this->assertSame($form->id, $assetLog->subject_id);
        $this->assertSame($form->id, $assetLog->metadata['form_id'] ?? null);
        $this->assertIsInt($assetLog->metadata['asset_id'] ?? null);
        $this->assertSame('image/jpeg', $assetLog->metadata['mime_type'] ?? null);
        $this->assertStringNotContainsString('rahasia-logo.jpg', json_encode($assetLog->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])
            ->assertOk();

        $publishedLog = ActivityLog::query()->where('action', 'form_published')->firstOrFail();
        $this->assertSame($admin->id, $publishedLog->user_id);
        $this->assertSame($form->id, $publishedLog->metadata['form_id'] ?? null);

        $this->actingAs($admin)
            ->postJson(route('admin.forms.archive', $form))
            ->assertOk();

        $archivedLog = ActivityLog::query()->where('action', 'form_archived')->firstOrFail();
        $this->assertSame($admin->id, $archivedLog->user_id);
        $this->assertSame($form->id, $archivedLog->subject_id);
    }

    public function test_template_actions_are_logged(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Sumber Template Riwayat');

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->post(route('admin.forms.template.store', $form), [
                'name' => 'Template Riwayat',
                'description' => 'Deskripsi template',
            ])
            ->assertRedirect(route('admin.templates.index'));

        $template = FormTemplate::query()->where('name', 'Template Riwayat')->firstOrFail();
        $createdLog = ActivityLog::query()->where('action', 'template_created')->firstOrFail();
        $this->assertSame($admin->id, $createdLog->user_id);
        $this->assertSame(FormTemplate::class, $createdLog->subject_type);
        $this->assertSame($template->id, $createdLog->subject_id);
        $this->assertMetadata([
            'template_id' => $template->id,
            'name' => 'Template Riwayat',
            'source_form_id' => $form->id,
        ], $createdLog->metadata);

        $this->actingAs($admin)
            ->from(route('admin.templates.index'))
            ->put(route('admin.templates.update', $template), [
                'name' => 'Template Riwayat Baru',
                'description' => 'Deskripsi baru',
            ])
            ->assertRedirect(route('admin.templates.index'));

        $updatedLog = ActivityLog::query()->where('action', 'template_updated')->firstOrFail();
        $this->assertMetadata([
            'template_id' => $template->id,
            'changed_fields' => ['name', 'description'],
        ], $updatedLog->metadata);

        $this->actingAs($admin)
            ->post(route('admin.templates.use', $template), [
                'name' => 'Form Dari Template Riwayat',
                'category_id' => $form->category_id,
            ])
            ->assertRedirect();

        $newForm = Form::query()->where('name', 'Form Dari Template Riwayat')->firstOrFail();
        $newFormLog = ActivityLog::query()
            ->where('action', 'form_created')
            ->where('subject_id', $newForm->id)
            ->firstOrFail();
        $this->assertSame($template->id, $newFormLog->metadata['template_id'] ?? null);

        $usedLog = ActivityLog::query()->where('action', 'template_used')->firstOrFail();
        $this->assertSame($admin->id, $usedLog->user_id);
        $this->assertSame(FormTemplate::class, $usedLog->subject_type);
        $this->assertSame($template->id, $usedLog->subject_id);
        $this->assertMetadata([
            'template_id' => $template->id,
            'form_id' => $newForm->id,
        ], $usedLog->metadata);

        $this->actingAs($admin)
            ->from(route('admin.templates.index'))
            ->delete(route('admin.templates.destroy', $template))
            ->assertRedirect(route('admin.templates.index'));

        $deletedLog = ActivityLog::query()->where('action', 'template_deleted')->firstOrFail();
        $this->assertSame($admin->id, $deletedLog->user_id);
        $this->assertSame(FormTemplate::class, $deletedLog->subject_type);
        $this->assertSame($template->id, $deletedLog->subject_id);
        $this->assertMetadata([
            'template_id' => $template->id,
            'name' => 'Template Riwayat Baru',
        ], $deletedLog->metadata);
    }

    public function test_builder_and_submission_show_include_history_only_for_permitted_users(): void
    {
        $admin = $this->makeAdmin();
        $manager = $this->makeUserWithRole(Role::SLUG_MANAGER, 'Manager Riwayat', 'manager.history@example.test');
        $ops = $this->makeUserWithRole(Role::SLUG_OPERASIONAL, 'Operasional Riwayat', 'ops.history@example.test');
        $cs = $this->makeUserWithRole(Role::SLUG_CS, 'CS Riwayat', 'cs.history@example.test');

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Panel Riwayat');

        $expectedEntryKeys = [
            'action',
            'action_label',
            'actor',
            'created_at',
            'id',
            'subject_label',
            'subject_type',
            'subject_type_label',
            'subject_url',
            'summary',
        ];

        $this->actingAs($admin)
            ->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/builder')
                ->has('history', 2)
                ->where('history', function ($entries) use ($expectedEntryKeys, $admin, $form): bool {
                    $entries = collect($entries)->map(fn ($entry) => (array) $entry)->values();

                    if ($entries->count() !== 2) {
                        return false;
                    }

                    foreach ($entries as $entry) {
                        $keys = array_keys($entry);
                        sort($keys);

                        if ($keys !== $expectedEntryKeys) {
                            return false;
                        }

                        if (array_keys($entry['actor']) !== ['id', 'name']) {
                            return false;
                        }

                        if (array_key_exists('metadata', $entry) || array_key_exists('ip_address', $entry)) {
                            return false;
                        }
                    }

                    $published = $entries->firstWhere('action', 'form_published');
                    $created = $entries->firstWhere('action', 'form_created');

                    return is_array($published)
                        && is_array($created)
                        && $published['actor']['name'] === $admin->name
                        && $published['action_label'] === 'Mempublikasikan form'
                        && $published['subject_label'] === $form->name
                        && $published['subject_url'] === '/admin/forms/'.$form->slug.'/builder'
                        && $created['summary'] === 'Form dibuat sebagai draft.';
                })
            );

        $this->actingAs($manager)
            ->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('history', 2));

        $this->actingAs($ops)
            ->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('history'));

        $this->actingAs($cs)
            ->get(route('admin.forms.builder', $form))
            ->assertForbidden();

        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Jawaban Rahasia']);

        app(ActivityLogger::class)->log($cs, 'submission_submitted', $submission, [
            'form_id' => $form->id,
            'submission_id' => $submission->id,
            'revision_no' => 1,
        ], '203.0.113.55');

        $this->actingAs($admin)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->has('history', 1)
                ->where('history.0.action', 'submission_submitted')
                ->where('history.0.actor.name', $cs->name)
                ->where('history.0.action_label', 'Mengirim submission')
                ->where('history.0.summary', 'Submission dikirim (revisi 1).')
                ->where('history.0.subject_type', 'submission')
                ->where('history.0.subject_url', '/submissions/'.$submission->id)
                ->where('history', function ($entries): bool {
                    $encoded = json_encode($entries, JSON_THROW_ON_ERROR);

                    return ! str_contains($encoded, 'Jawaban Rahasia')
                        && ! str_contains($encoded, '203.0.113.55');
                })
            );

        $this->actingAs($manager)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('history', 1));

        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('history'));

        $this->actingAs($ops)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('history'));
    }

    public function test_global_history_page_supports_filters_safe_payload_and_validation(): void
    {
        $admin = $this->makeAdmin('Admin Global', 'admin.global@example.test');
        $manager = $this->makeUserWithRole(Role::SLUG_MANAGER, 'Manager Global', 'manager.global@example.test');
        $target = User::factory()->create([
            'name' => 'Target Pengguna',
            'email' => 'target.rahasia@example.test',
            'role_id' => $this->roleId(Role::SLUG_CS),
            'password_set_at' => now(),
        ]);
        $role = Role::query()->where('slug', Role::SLUG_CS)->firstOrFail();

        $silent = $this->createSilentForm($admin, 'Form Global Riwayat');
        $form = $silent['form'];

        $logger = app(ActivityLogger::class);

        Carbon::setTestNow(Carbon::parse('2026-12-20 01:00:00', 'UTC'));
        $logger->log($manager, 'form_published', $form, [
            'form_id' => $form->id,
            'version_id' => 1,
            'version_no' => 1,
            'revision_no' => 1,
            'working_draft_id' => 2,
        ], '203.0.113.10');

        Carbon::setTestNow(Carbon::parse('2026-12-20 10:30:00', 'UTC'));
        $logger->log($admin, 'user_updated', $target, [
            'user_id' => $target->id,
            'changed_fields' => ['name', 'role'],
        ], '203.0.113.11');

        Carbon::setTestNow(Carbon::parse('2026-12-21 18:30:00', 'UTC'));
        $logger->log($admin, 'role_updated', $role, [
            'role_id' => $role->id,
            'changed_fields' => ['permissions'],
            'permission_keys' => [PermissionCatalog::SUBMISSIONS_VIEW],
        ], '203.0.113.12');

        Carbon::setTestNow();

        $response = $this->actingAs($admin)
            ->get(route('admin.history.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/history/index')
                ->where('filters', [
                    'user_id' => null,
                    'action' => null,
                    'subject_type' => null,
                    'date_from' => null,
                    'date_to' => null,
                ])
                ->has('userOptions', 3)
                ->has('subjectTypeOptions', 5)
                ->has('activities.data', 3)
                ->where('activities.meta.total', 3)
                ->where('activities.meta.per_page', 20)
                ->where('activities.data.0.action', 'role_updated')
                ->where('activities.data.0.action_label', 'Memperbarui role')
                ->where('activities.data.0.actor.name', $admin->name)
                ->where('activities.data.0.created_at', '2026-12-21T18:30:00Z')
                ->where('activities.data.0.summary', 'Role diperbarui: permission.')
                ->where('activities.data.0.subject_type', 'role')
                ->where('activities.data.0.subject_type_label', 'Role')
                ->where('activities.data.0.subject_label', 'Role: CS')
                ->where('activities.data.0.subject_url', '/admin/roles')
                ->where('activities.data.1.action', 'user_updated')
                ->where('activities.data.1.summary', 'Data pengguna diperbarui: nama, role.')
                ->where('activities.data.1.actor.name', $admin->name)
                ->where('activities.data.1.subject_label', 'Pengguna: Target Pengguna')
                ->where('activities.data.1.subject_url', '/admin/users')
                ->where('activities.data.2.action', 'form_published')
                ->where('activities.data.2.summary', 'Dipublikasikan sebagai versi v1 (revisi v1).')
                ->where('activities.data.2.actor.name', $manager->name)
                ->where('activities.data.2.subject_label', 'Form Global Riwayat')
                ->where('activities.data.2.subject_url', '/admin/forms/'.$form->slug.'/builder')
            );

        $content = $response->getContent() ?: '';
        $this->assertStringNotContainsString('target.rahasia@example.test', $content);
        $this->assertStringNotContainsString('203.0.113.10', $content);
        $this->assertStringNotContainsString('203.0.113.11', $content);
        $this->assertStringNotContainsString('203.0.113.12', $content);

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['user_id' => $manager->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.user_id', $manager->id)
                ->has('activities.data', 1)
                ->where('activities.data.0.actor.id', $manager->id)
                ->where('activities.data.0.action', 'form_published')
            );

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'user_updated']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.action', 'user_updated')
                ->has('activities.data', 1)
                ->where('activities.data.0.subject_type', 'user')
            );

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['subject_type' => 'role']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.subject_type', 'role')
                ->has('activities.data', 1)
                ->where('activities.data.0.action', 'role_updated')
            );

        // 2026-12-20 in Asia/Jakarta still covers both 01:00 and 10:30 UTC.
        $this->actingAs($admin)
            ->get(route('admin.history.index', [
                'date_from' => '2026-12-20',
                'date_to' => '2026-12-20',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('activities.data', 2)
                ->where('activities.meta.total', 2)
            );

        // 18:30 UTC on 21 Dec is already 22 Dec 01:30 WIB.
        $this->actingAs($admin)
            ->get(route('admin.history.index', [
                'date_from' => '2026-12-22',
                'date_to' => '2026-12-22',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('activities.data', 1)
                ->where('activities.data.0.action', 'role_updated')
            );

        $this->actingAs($admin)
            ->from(route('admin.history.index'))
            ->get(route('admin.history.index', [
                'date_from' => '2026-12-22',
                'date_to' => '2026-12-21',
            ]))
            ->assertRedirect(route('admin.history.index'))
            ->assertSessionHasErrors('date_to');

        $this->actingAs($admin)
            ->from(route('admin.history.index'))
            ->get(route('admin.history.index', ['subject_type' => 'invalid']))
            ->assertRedirect(route('admin.history.index'))
            ->assertSessionHasErrors('subject_type');
    }

    public function test_global_history_paginates_and_limits_subject_links_for_history_only_viewer(): void
    {
        $admin = $this->makeAdmin();
        $silent = $this->createSilentForm($admin, 'Form Paginasi Riwayat');
        $form = $silent['form'];
        $draft = $silent['version'];

        $logger = app(ActivityLogger::class);

        Carbon::setTestNow(Carbon::parse('2026-12-19 02:00:00', 'UTC'));

        for ($i = 0; $i < 25; $i++) {
            $logger->log($admin, 'form_draft_saved', $form, [
                'form_id' => $form->id,
                'version_id' => $draft->id,
                'version_no' => 1,
                'sections_count' => 1,
                'fields_count' => $i,
            ]);
        }

        Carbon::setTestNow(Carbon::parse('2026-12-19 03:00:00', 'UTC'));
        // Guest submission log: actor is "Pengunjung publik".
        $submission = $this->createSubmission($admin, $form, [], $draft);
        $logger->log(null, 'submission_submitted', $submission, [
            'form_id' => $form->id,
            'submission_id' => $submission->id,
            'revision_no' => 1,
        ]);

        Carbon::setTestNow();

        $this->actingAs($admin)
            ->get(route('admin.history.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('activities.data', 20)
                ->where('activities.meta.total', 26)
                ->where('activities.meta.current_page', 1)
                ->where('activities.data.0.actor.name', 'Pengunjung publik')
                ->where('activities.data.0.actor.id', null)
                ->where('activities.data.0.action', 'submission_submitted')
                ->where('activities.meta.last_page', 2)
                ->where('activities.links.next', fn ($next) => is_string($next) && str_contains($next, 'page=2'))
            );

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('activities.data', 6)
                ->where('activities.meta.current_page', 2)
                ->where('activities.meta.total', 26)
            );

        $historyRole = $this->makeCustomRole('Hanya Riwayat', [
            PermissionCatalog::HISTORY_VIEW,
        ]);
        $viewer = $this->makeUserWithRole($historyRole->slug, 'Hanya Riwayat', 'only.history@example.test');

        $this->actingAs($viewer)
            ->get(route('admin.history.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.meta.total', 26)
                ->where('activities.data.0.subject_url', null)
                ->where('activities.data.1.subject_url', null)
            );
    }
}
