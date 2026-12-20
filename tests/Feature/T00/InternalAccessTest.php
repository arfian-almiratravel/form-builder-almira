<?php

namespace Tests\Feature\T00;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InternalAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_guest_to_login()
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_root_redirects_authenticated_user_to_forms()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertRedirect(route('forms.index'));
    }

    public function test_public_registration_routes_return_404()
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Orang Luar',
            'email' => 'outsider@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();
    }

    public function test_guest_is_redirected_to_login_for_authenticated_routes()
    {
        foreach (['/forms', '/submissions', '/admin/forms', '/admin/users'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_cs_and_admin_can_render_stub_form_and_submission_pages()
    {
        $cs = User::factory()->create();

        $this->actingAs($cs)->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('forms/index'));

        $this->actingAs($cs)->get('/submissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('submissions/index'));
    }

    public function test_cs_gets_403_for_admin_pages()
    {
        $cs = User::factory()->create();

        $this->actingAs($cs)->get('/admin/forms')->assertForbidden();
        $this->actingAs($cs)->get('/admin/users')->assertForbidden();
    }

    public function test_admin_can_render_admin_pages()
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/forms/index'));

        $this->actingAs($admin)->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/users/index'));
    }

    public function test_deactivated_user_session_is_rejected_on_next_request()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/forms')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->get('/forms')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->assertGuest();

        // The rejected session has been invalidated, so the next request is a guest.
        $this->get('/forms')->assertRedirect(route('login'));
    }

    public function test_required_route_names_exist()
    {
        foreach ([
            'home',
            'login',
            'logout',
            'password.request',
            'profile.edit',
            'profile.update',
            'security.edit',
            'user-password.update',
            'forms.index',
            'submissions.index',
            'admin.forms.index',
            'admin.users.index',
        ] as $name) {
            $this->assertTrue(
                app('router')->has($name),
                "Route name [{$name}] is missing.",
            );
        }

        $this->assertFalse(app('router')->has('register'));
        $this->assertFalse(app('router')->has('profile.destroy'));
        $this->assertFalse(app('router')->has('dashboard'));
    }
}
