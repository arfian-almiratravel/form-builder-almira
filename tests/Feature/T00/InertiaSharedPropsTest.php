<?php

namespace Tests\Feature\T00;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaSharedPropsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, bool>
     */
    private function canFlags(array $granted): array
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

    public function test_admin_shared_props_match_contract_without_sensitive_fields()
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/index')
                ->where('auth.user', fn ($user) => collect($user)->keys()->sort()->values()->all() === ['email', 'id', 'name', 'role'])
                ->where('auth.user.id', $admin->id)
                ->where('auth.user.name', $admin->name)
                ->where('auth.user.email', $admin->email)
                ->where('auth.user.role', [
                    'id' => $admin->role_id,
                    'slug' => 'admin',
                    'name' => 'Admin',
                ])
                ->where('auth.permissions', PermissionCatalog::keys())
                ->where('auth.can', $this->canFlags([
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
                ]))
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->where('flash', [
                    'success' => null,
                    'error' => null,
                    'info' => null,
                ])
            );
    }

    public function test_cs_shared_props_grant_only_submission_view_export_edit(): void
    {
        $cs = User::factory()->create();

        $this->actingAs($cs)
            ->get('/submissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->where('auth.user.id', $cs->id)
                ->where('auth.user.role.slug', 'cs')
                ->where('auth.permissions', [
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                ])
                ->where('auth.can', $this->canFlags([
                    'viewSubmissions',
                    'exportSubmissions',
                    'editSubmissions',
                ]))
                ->where('flash.error', null)
            );
    }

    public function test_flash_messages_are_shared_from_session()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession([
                'success' => 'Tersimpan',
                'error' => 'Galat',
                'info' => 'Info',
            ])
            ->get('/forms')
            ->assertInertia(fn (Assert $page) => $page
                ->where('flash', [
                    'success' => 'Tersimpan',
                    'error' => 'Galat',
                    'info' => 'Info',
                ])
            );
    }

    public function test_guest_login_page_has_safe_shared_props()
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('auth.user', null)
                ->where('auth.permissions', [])
                ->where('auth.can', $this->canFlags([]))
                ->where('flash', [
                    'success' => null,
                    'error' => null,
                    'info' => null,
                ])
            );
    }
}
