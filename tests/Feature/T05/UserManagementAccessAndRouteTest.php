<?php

namespace Tests\Feature\T05;

use App\Http\Middleware\EnsureUserIsActive;
use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class UserManagementAccessAndRouteTest extends T05TestCase
{
    public function test_admin_user_routes_match_contract_and_no_delete_route_exists(): void
    {
        $expected = [
            'admin.users.index' => ['GET', 'admin/users'],
            'admin.users.store' => ['POST', 'admin/users'],
            'admin.users.update' => ['PUT', 'admin/users/{user}'],
            'admin.users.invitation.resend' => ['POST', 'admin/users/{user}/invitation'],
            'admin.users.two-factor.reset' => ['POST', 'admin/users/{user}/two-factor/reset'],
        ];

        $router = app('router');

        foreach ($expected as $name => [$method, $uri]) {
            $route = $router->getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route [{$name}] is missing.");
            $this->assertSame($uri, $route->uri());
            $this->assertContains($method, $route->methods());
        }

        $userRouteNames = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin/users')) {
                $userRouteNames[] = $route->getName();
                $this->assertNotContains('DELETE', $route->methods(), 'User delete route must not exist.');
            }
        }

        sort($userRouteNames);
        $this->assertSame([
            'admin.users.index',
            'admin.users.invitation.resend',
            'admin.users.store',
            'admin.users.two-factor.reset',
            'admin.users.update',
        ], $userRouteNames);

        $this->assertFalse($router->has('admin.users.destroy'));
        $this->assertFalse($router->has('admin.users.delete'));
    }

    public function test_appearance_route_is_removed_while_other_settings_routes_remain(): void
    {
        $router = app('router');
        $admin = $this->makeAdmin();

        $this->assertFalse($router->has('appearance.edit'));

        $this->actingAs($admin)->get('/settings/appearance')->assertNotFound();

        foreach ([
            'profile.edit',
            'profile.update',
            'security.edit',
            'user-password.update',
        ] as $name) {
            $this->assertTrue($router->has($name), "Route [{$name}] must remain registered.");
        }

        $this->actingAs($admin)->get(route('profile.edit'))->assertOk();
        $this->actingAs($admin)->get(route('security.edit'))->assertOk();
    }

    public function test_guests_are_rejected_on_admin_user_routes(): void
    {
        $target = $this->makeCs();

        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
        $this->post(route('admin.users.store'), $this->storePayload())->assertRedirect(route('login'));
        $this->put(route('admin.users.update', $target), $this->updatePayload($target))
            ->assertRedirect(route('login'));
        $this->post(route('admin.users.invitation.resend', $target))
            ->assertRedirect(route('login'));
        $this->post(route('admin.users.two-factor.reset', $target))
            ->assertRedirect(route('login'));

        $this->getJson(route('admin.users.index'))->assertUnauthorized();
        $this->postJson(route('admin.users.store'), $this->storePayload())->assertUnauthorized();
        $this->putJson(route('admin.users.update', $target), $this->updatePayload($target))
            ->assertUnauthorized();
        $this->postJson(route('admin.users.invitation.resend', $target))
            ->assertUnauthorized();
        $this->postJson(route('admin.users.two-factor.reset', $target))
            ->assertUnauthorized();
    }

    public function test_cs_is_forbidden_on_all_admin_user_routes_without_data_changes(): void
    {
        Mail::fake();

        $cs = $this->makeCs();
        $target = $this->makePendingUser('Target CS', 'target.cs@example.test');
        $originalHash = $target->password;
        $userCount = User::query()->count();

        $this->actingAs($cs)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs($cs)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload())
            ->assertForbidden();

        $this->actingAs($cs)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $target), $this->updatePayload($target, [
                'name' => 'Diubah CS',
                'role_id' => $this->adminRoleId(),
                'is_active' => false,
            ]))
            ->assertForbidden();

        $this->actingAs($cs)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.invitation.resend', $target))
            ->assertForbidden();

        $this->actingAs($cs)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.two-factor.reset', $target))
            ->assertForbidden();

        $target->refresh();
        $this->assertSame('Target CS', $target->name);
        $this->assertSame('cs', $target->role->slug);
        $this->assertTrue($target->is_active);
        $this->assertSame($originalHash, $target->password);
        $this->assertSame($userCount, User::query()->count());
        $this->assertSame(0, ActivityLog::query()->count());
        Mail::assertNotQueued(UserInvitationMail::class);
    }

    public function test_inactive_admin_is_rejected_on_admin_user_routes(): void
    {
        $inactiveAdmin = $this->makeAdmin('Admin Nonaktif', 'admin.nonaktif@example.test');
        $inactiveAdmin->forceFill(['is_active' => false])->save();

        $userCount = User::query()->count();

        $this->actingAs($inactiveAdmin)
            ->get(route('admin.users.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->assertGuest();

        $this->actingAs($inactiveAdmin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->storePayload([
                'email' => 'baru.dari.nonaktif@example.test',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->assertGuest();
        $this->assertSame($userCount, User::query()->count());
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_admin_can_render_user_management_page_component_with_roles(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/users/index')
                ->has('users', 1)
                ->has('roles', 4)
                ->where('users.0.role.slug', 'admin')
                ->where('users.0.invitation_status', 'active')
            );
    }
}
