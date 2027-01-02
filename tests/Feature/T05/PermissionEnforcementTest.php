<?php

namespace Tests\Feature\T05;

use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Policies\SubmissionPolicy;
use App\Services\FormVersionService;
use App\Services\UserManagementService;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class PermissionEnforcementTest extends T05TestCase
{
    /**
     * @param  list<string>  $permissionKeys
     */
    private function makeCustomRole(string $name, array $permissionKeys): Role
    {
        $role = Role::query()->create([
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => null,
            'is_system' => false,
        ]);

        $permissionIds = Permission::query()
            ->whereIn('key', $permissionKeys)
            ->pluck('id')
            ->all();

        $role->permissions()->sync($permissionIds);

        return $role;
    }

    private function makeUserWithRoleId(int $roleId, string $name, string $email): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role_id' => $roleId,
            'password_set_at' => now(),
            'two_factor_method' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $granted
     * @return array<string, bool>
     */
    private function expectedCan(array $granted): array
    {
        $order = [
            'manageForms',
            'publishForms',
            'manageCategories',
            'manageTemplates',
            'viewSubmissions',
            'exportSubmissions',
            'editSubmissions',
            'deleteSubmissions',
            'importSubmissions',
            'manageUsers',
            'manageRoles',
            'manageGoogleSheets',
            'manageGoogleTagManager',
            'manageMetaPixel',
            'manageTelegram',
            'manageN8n',
            'manageSocialMedia',
            'managePayment',
            'viewHistory',
        ];

        $result = [];

        foreach ($order as $key) {
            $result[$key] = in_array($key, $granted, true);
        }

        return $result;
    }

    public function test_seeded_role_permission_sets_match_contract(): void
    {
        $expected = [
            Role::SLUG_ADMIN => PermissionCatalog::keys(),
            Role::SLUG_CS => [
                PermissionCatalog::SUBMISSIONS_VIEW,
                PermissionCatalog::SUBMISSIONS_EXPORT,
                PermissionCatalog::SUBMISSIONS_EDIT,
            ],
            Role::SLUG_OPERASIONAL => [
                PermissionCatalog::FORMS_MANAGE,
                PermissionCatalog::FORMS_PUBLISH,
                PermissionCatalog::SUBMISSIONS_VIEW,
                PermissionCatalog::SUBMISSIONS_EXPORT,
                PermissionCatalog::SUBMISSIONS_EDIT,
                PermissionCatalog::SUBMISSIONS_DELETE,
            ],
            Role::SLUG_MANAGER => [
                PermissionCatalog::FORMS_MANAGE,
                PermissionCatalog::FORMS_PUBLISH,
                PermissionCatalog::FORMS_CATEGORIES_MANAGE,
                PermissionCatalog::FORMS_TEMPLATES_MANAGE,
                PermissionCatalog::SUBMISSIONS_VIEW,
                PermissionCatalog::SUBMISSIONS_EXPORT,
                PermissionCatalog::SUBMISSIONS_EDIT,
                PermissionCatalog::SUBMISSIONS_DELETE,
                PermissionCatalog::HISTORY_VIEW,
            ],
        ];

        foreach ($expected as $slug => $keys) {
            $role = Role::query()->where('slug', $slug)->firstOrFail();
            $actual = $role->permissionKeys();
            sort($actual);
            $sortedExpected = $keys;
            sort($sortedExpected);

            $this->assertSame($sortedExpected, $actual, "Permission set mismatch for role {$slug}");
        }

        $this->assertTrue(Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail()->is_system);
        $this->assertFalse(Role::query()->where('slug', Role::SLUG_CS)->firstOrFail()->is_system);
        $this->assertFalse(Role::query()->where('slug', Role::SLUG_OPERASIONAL)->firstOrFail()->is_system);
        $this->assertFalse(Role::query()->where('slug', Role::SLUG_MANAGER)->firstOrFail()->is_system);
    }

    public function test_inertia_shared_props_expose_role_object_permissions_and_can_flags(): void
    {
        $cases = [
            Role::SLUG_ADMIN => $this->expectedCan([
                'manageForms',
                'publishForms',
                'manageCategories',
                'manageTemplates',
                'viewSubmissions',
                'exportSubmissions',
                'editSubmissions',
                'deleteSubmissions',
                'importSubmissions',
                'manageUsers',
                'manageRoles',
                'manageGoogleSheets',
                'manageGoogleTagManager',
                'manageMetaPixel',
                'manageTelegram',
                'manageN8n',
                'manageSocialMedia',
                'managePayment',
                'viewHistory',
            ]),
            Role::SLUG_CS => $this->expectedCan([
                'viewSubmissions',
                'exportSubmissions',
                'editSubmissions',
            ]),
            Role::SLUG_OPERASIONAL => $this->expectedCan([
                'manageForms',
                'publishForms',
                'viewSubmissions',
                'exportSubmissions',
                'editSubmissions',
                'deleteSubmissions',
            ]),
            Role::SLUG_MANAGER => $this->expectedCan([
                'manageForms',
                'publishForms',
                'manageCategories',
                'manageTemplates',
                'viewSubmissions',
                'exportSubmissions',
                'editSubmissions',
                'deleteSubmissions',
                'viewHistory',
            ]),
        ];

        foreach ($cases as $slug => $expectedCan) {
            $role = Role::query()->where('slug', $slug)->firstOrFail();
            $user = $this->makeUserWithRoleId($role->id, 'Pengguna '.$role->name, $slug.'.shared@example.test');
            $expectedPermissions = $role->permissionKeys();

            $this->actingAs($user)
                ->get('/forms')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('forms/index')
                    ->where('auth.user.id', $user->id)
                    ->where('auth.user.name', $user->name)
                    ->where('auth.user.email', $user->email)
                    ->where('auth.user.role', [
                        'id' => $role->id,
                        'slug' => $role->slug,
                        'name' => $role->name,
                    ])
                    ->where('auth.permissions', function ($permissions) use ($expectedPermissions): bool {
                        $actual = collect($permissions)->sort()->values()->all();
                        sort($expectedPermissions);

                        return $actual === $expectedPermissions;
                    })
                    ->where('auth.can', $expectedCan)
                    ->missing('auth.user.password')
                    ->missing('auth.user.remember_token')
                );
        }
    }

    public function test_admin_area_routes_enforce_permission_groups(): void
    {
        $admin = $this->makeAdmin();
        $form = app(FormVersionService::class)->createFormWithDefaultDraft($admin, 'Form Izin');
        $cs = $this->makeCs();

        $this->actingAs($cs)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.templates.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.history.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.settings.social-media.edit'))->assertForbidden();
        $this->actingAs($cs)
            ->put(route('admin.settings.social-media.update'), ['instagram_url' => 'https://www.instagram.com/contoh/'])
            ->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.google-sheet.edit', $form))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.google-tag-manager.edit', $form))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.meta-pixel.edit', $form))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.integrations.telegram.edit'))->assertForbidden();
        $this->actingAs($cs)
            ->patch(route('admin.integrations.telegram.status'), ['active' => false])
            ->assertForbidden();
        $this->actingAs($cs)
            ->delete(route('admin.integrations.telegram.destroy'), ['confirmation_name' => 'x'])
            ->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.telegram.edit', $form))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.n8n.edit', $form))->assertForbidden();
        $this->actingAs($cs)
            ->from(route('admin.forms.index'))
            ->post(route('admin.forms.store'), ['name' => 'Form CS'])
            ->assertForbidden();
        $this->assertDatabaseMissing('forms', ['name' => 'Form CS']);

        $formsManagerRole = $this->makeCustomRole('Pengelola Form', [
            PermissionCatalog::FORMS_MANAGE,
        ]);
        $formsManager = $this->makeUserWithRoleId($formsManagerRole->id, 'Pengelola Form', 'forms.manager@example.test');

        $this->actingAs($formsManager)->get(route('admin.forms.index'))->assertOk();
        $this->actingAs($formsManager)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.templates.index'))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.history.index'))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.settings.social-media.edit'))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.forms.google-sheet.edit', $form))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.forms.google-tag-manager.edit', $form))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.forms.meta-pixel.edit', $form))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.integrations.telegram.edit'))->assertForbidden();
        $this->actingAs($formsManager)
            ->patch(route('admin.integrations.telegram.status'), ['active' => false])
            ->assertForbidden();
        $this->actingAs($formsManager)
            ->delete(route('admin.integrations.telegram.destroy'), ['confirmation_name' => 'x'])
            ->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.forms.telegram.edit', $form))->assertForbidden();
        $this->actingAs($formsManager)->get(route('admin.forms.n8n.edit', $form))->assertForbidden();
        $this->actingAs($formsManager)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $form->current_version_id,
        ])->assertForbidden();
        $this->actingAs($formsManager)->postJson(route('admin.forms.archive', $form))->assertForbidden();

        $sheetsRole = $this->makeCustomRole('Pengelola Sheets', [
            PermissionCatalog::GOOGLE_SHEETS_MANAGE,
        ]);
        $sheetsManager = $this->makeUserWithRoleId($sheetsRole->id, 'Pengelola Sheets', 'sheets.manager@example.test');

        $this->actingAs($sheetsManager)
            ->get(route('admin.forms.google-sheet.edit', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/google-sheet')
                ->where('form.id', $form->id)
            );
        $this->actingAs($sheetsManager)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($sheetsManager)->get(route('admin.users.index'))->assertForbidden();

        $gtmRole = $this->makeCustomRole('Pengelola GTM', [
            PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE,
        ]);
        $gtmManager = $this->makeUserWithRoleId($gtmRole->id, 'Pengelola GTM', 'gtm.manager@example.test');

        $this->actingAs($gtmManager)
            ->get(route('admin.forms.google-tag-manager.edit', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/google-tag-manager')
                ->where('form.id', $form->id)
                ->where('auth.can.manageGoogleTagManager', true)
            );
        $this->actingAs($gtmManager)->get(route('admin.forms.google-sheet.edit', $form))->assertForbidden();
        $this->actingAs($gtmManager)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($gtmManager)->get(route('admin.forms.meta-pixel.edit', $form))->assertForbidden();

        $pixelRole = $this->makeCustomRole('Pengelola Pixel', [
            PermissionCatalog::META_PIXEL_MANAGE,
        ]);
        $pixelManager = $this->makeUserWithRoleId($pixelRole->id, 'Pengelola Pixel', 'pixel.manager@example.test');

        $this->actingAs($pixelManager)
            ->get(route('admin.forms.meta-pixel.edit', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/meta-pixel')
                ->where('form.id', $form->id)
                ->where('auth.can.manageMetaPixel', true)
            );
        $this->actingAs($pixelManager)->get(route('admin.forms.google-tag-manager.edit', $form))->assertForbidden();
        $this->actingAs($pixelManager)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($pixelManager)->get(route('admin.integrations.telegram.edit'))->assertForbidden();
        $this->actingAs($pixelManager)->get(route('admin.forms.telegram.edit', $form))->assertForbidden();

        $telegramRole = $this->makeCustomRole('Pengelola Telegram', [
            PermissionCatalog::TELEGRAM_MANAGE,
        ]);
        $telegramManager = $this->makeUserWithRoleId($telegramRole->id, 'Pengelola Telegram', 'telegram.manager@example.test');

        $this->actingAs($telegramManager)
            ->get(route('admin.integrations.telegram.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/integrations/telegram')
                ->where('auth.can.manageTelegram', true)
            );
        $this->actingAs($telegramManager)
            ->get(route('admin.forms.telegram.edit', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/telegram')
                ->where('form.id', $form->id)
                ->where('auth.can.manageTelegram', true)
            );
        $this->actingAs($telegramManager)->get(route('admin.forms.meta-pixel.edit', $form))->assertForbidden();
        $this->actingAs($telegramManager)->get(route('admin.forms.index'))->assertForbidden();

        $n8nRole = $this->makeCustomRole('Pengelola n8n', [
            PermissionCatalog::N8N_MANAGE,
        ]);
        $n8nManager = $this->makeUserWithRoleId($n8nRole->id, 'Pengelola n8n', 'n8n.manager@example.test');

        $this->actingAs($n8nManager)
            ->get(route('admin.forms.n8n.edit', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/n8n')
                ->where('form.id', $form->id)
                ->where('auth.can.manageN8n', true)
            );
        $this->actingAs($n8nManager)->get(route('admin.integrations.telegram.edit'))->assertForbidden();
        $this->actingAs($n8nManager)->get(route('admin.forms.index'))->assertForbidden();

        $historyRole = $this->makeCustomRole('Pemantau Riwayat', [
            PermissionCatalog::HISTORY_VIEW,
        ]);
        $historyViewer = $this->makeUserWithRoleId($historyRole->id, 'Pemantau Riwayat', 'history.viewer@example.test');

        $this->actingAs($historyViewer)
            ->get(route('admin.history.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/history/index')
                ->where('auth.can.viewHistory', true)
                ->where('auth.can.manageForms', false)
            );
        $this->actingAs($historyViewer)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($historyViewer)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($historyViewer)->get(route('admin.settings.social-media.edit'))->assertForbidden();

        $socialRole = $this->makeCustomRole('Pengelola Sosial Media', [
            PermissionCatalog::SOCIAL_MEDIA_MANAGE,
        ]);
        $socialManager = $this->makeUserWithRoleId($socialRole->id, 'Pengelola Sosial Media', 'social.manager@example.test');

        $this->actingAs($socialManager)
            ->get(route('admin.settings.social-media.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/social-media')
                ->where('auth.can.manageSocialMedia', true)
            );
        $this->actingAs($socialManager)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($socialManager)->get(route('admin.integrations.telegram.edit'))->assertForbidden();
    }

    public function test_submission_permissions_control_access_and_policies(): void
    {
        $viewOnlyRole = $this->makeCustomRole('Hanya Lihat', [
            PermissionCatalog::SUBMISSIONS_VIEW,
        ]);
        $viewOnly = $this->makeUserWithRoleId($viewOnlyRole->id, 'Hanya Lihat', 'view.only@example.test');

        $deleteOnlyRole = $this->makeCustomRole('Hanya Hapus', [
            PermissionCatalog::SUBMISSIONS_DELETE,
        ]);
        $deleteOnly = $this->makeUserWithRoleId($deleteOnlyRole->id, 'Hanya Hapus', 'delete.only@example.test');

        $editOnlyRole = $this->makeCustomRole('Hanya Edit', [
            PermissionCatalog::SUBMISSIONS_EDIT,
        ]);
        $editOnly = $this->makeUserWithRoleId($editOnlyRole->id, 'Hanya Edit', 'edit.only@example.test');

        $exportOnlyRole = $this->makeCustomRole('Hanya Export', [
            PermissionCatalog::SUBMISSIONS_EXPORT,
        ]);
        $exportOnly = $this->makeUserWithRoleId($exportOnlyRole->id, 'Hanya Export', 'export.only@example.test');

        $this->actingAs($viewOnly)->get(route('submissions.index'))->assertOk();
        $this->actingAs($viewOnly)->get(route('submissions.index', ['trashed' => 'only']))->assertForbidden();
        $this->actingAs($viewOnly)->get(route('submissions.export', ['form_id' => 1]))->assertForbidden();
        $this->actingAs($viewOnly)->get(route('admin.forms.index'))->assertForbidden();

        $this->actingAs($deleteOnly)->get(route('submissions.index'))->assertOk();
        $this->actingAs($deleteOnly)->get(route('submissions.index', ['trashed' => 'only']))->assertOk();
        $this->actingAs($deleteOnly)->get(route('submissions.export', ['form_id' => 1]))->assertForbidden();

        $this->actingAs($editOnly)->get(route('submissions.index'))->assertForbidden();
        $this->actingAs($exportOnly)->get(route('submissions.index'))->assertForbidden();

        $policy = new SubmissionPolicy;
        $active = new Submission;
        $trashed = new Submission;
        $trashed->deleted_at = now();

        $this->assertTrue($policy->view($viewOnly, $active));
        $this->assertFalse($policy->view($viewOnly, $trashed));
        $this->assertFalse($policy->update($viewOnly, $active));
        $this->assertFalse($policy->delete($viewOnly, $active));
        $this->assertFalse($policy->restore($viewOnly, $trashed));
        $this->assertFalse($policy->export($viewOnly));

        $this->assertTrue($policy->view($deleteOnly, $active));
        $this->assertTrue($policy->view($deleteOnly, $trashed));
        $this->assertTrue($policy->delete($deleteOnly, $active));
        $this->assertTrue($policy->restore($deleteOnly, $trashed));
        $this->assertFalse($policy->update($deleteOnly, $active));
        $this->assertFalse($policy->export($deleteOnly));

        $this->assertTrue($policy->update($editOnly, $active));
        $this->assertFalse($policy->view($editOnly, $active));
        $this->assertTrue($policy->export($exportOnly));

        $this->actingAs($deleteOnly)
            ->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.can.viewSubmissions', true)
                ->where('auth.can.deleteSubmissions', true)
                ->where('auth.can.editSubmissions', false)
                ->where('auth.can.exportSubmissions', false)
            );
    }

    public function test_custom_user_manager_can_manage_users_without_admin_access(): void
    {
        Mail::fake();
        $userManagerRole = $this->makeCustomRole('Pengelola Pengguna', [
            PermissionCatalog::USERS_MANAGE,
        ]);
        $actor = $this->makeUserWithRoleId($userManagerRole->id, 'Pengelola Pengguna', 'user.manager@example.test');

        $this->actingAs($actor)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($actor)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('admin.categories.index'))->assertForbidden();

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload([
                'name' => 'Pengguna Dari Manager',
                'email' => 'dari.manager@example.test',
                'role_id' => $this->csRoleId(),
                'is_active' => true,
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna dibuat. Email undangan dikirim.');

        $this->assertDatabaseHas('users', [
            'email' => 'dari.manager@example.test',
            'role_id' => $this->csRoleId(),
        ]);
        Mail::assertQueued(UserInvitationMail::class);
        $this->assertCount(1, $this->logsFor('user_created'));
        $this->assertCount(1, $this->logsFor('user_invitation_sent'));

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'name' => 'Pengelola Pengguna Baru',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Pengelola Pengguna Baru', $actor->refresh()->name);
        $this->assertSame('pengelola-pengguna', $actor->role->slug);

        $this->actingAs($actor)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $actor), $this->updatePayload($actor, [
                'role_id' => $this->csRoleId(),
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors([
                'role_id' => UserManagementService::SELF_DEMOTE_MESSAGE,
            ]);

        $this->assertSame('pengelola-pengguna', $actor->refresh()->role->slug);
        $this->assertSame(0, ActivityLog::query()->where('action', 'role_created')->count());
    }
}
