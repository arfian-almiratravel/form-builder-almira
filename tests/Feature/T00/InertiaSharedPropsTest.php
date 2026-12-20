<?php

namespace Tests\Feature\T00;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaSharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_shared_props_match_contract_without_sensitive_fields()
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/index')
                ->where('auth.user', fn ($user) => $user->keys()->sort()->values()->all() === ['email', 'id', 'name', 'role'])
                ->where('auth.user.id', $admin->id)
                ->where('auth.user.name', $admin->name)
                ->where('auth.user.email', $admin->email)
                ->where('auth.user.role', 'admin')
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->where('auth.can', [
                    'manageForms' => true,
                    'manageUsers' => true,
                    'deleteSubmissions' => true,
                ])
                ->where('flash', [
                    'success' => null,
                    'error' => null,
                    'info' => null,
                ])
            );
    }

    public function test_cs_shared_props_grant_no_admin_capabilities()
    {
        $cs = User::factory()->create();

        $this->actingAs($cs)
            ->get('/submissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->where('auth.user.id', $cs->id)
                ->where('auth.user.role', 'cs')
                ->where('auth.can', [
                    'manageForms' => false,
                    'manageUsers' => false,
                    'deleteSubmissions' => false,
                ])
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
                ->where('auth.can', [
                    'manageForms' => false,
                    'manageUsers' => false,
                    'deleteSubmissions' => false,
                ])
                ->where('flash', [
                    'success' => null,
                    'error' => null,
                    'info' => null,
                ])
            );
    }
}
