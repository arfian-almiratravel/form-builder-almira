<?php

namespace Tests\Feature\T05;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class UserManagementIndexTest extends T05TestCase
{
    public function test_index_returns_exact_props_sorted_by_name_including_inactive_users(): void
    {
        $actor = $this->makeAdmin('Admin Penguji', 'admin.penguji@example.test');
        $actor->forceFill(['created_at' => Carbon::parse('2026-12-17 10:30:00', 'UTC')])->saveQuietly();

        $ani = User::factory()->create([
            'name' => 'ani',
            'email' => 'ani@example.test',
            'role' => Role::Cs,
            'is_active' => false,
        ]);

        $budi = User::factory()->create([
            'name' => 'Budi',
            'email' => 'budi@example.test',
            'role' => Role::Cs,
            'is_active' => true,
        ]);

        $samaFirst = User::factory()->create([
            'name' => 'Sama',
            'email' => 'sama.satu@example.test',
            'role' => Role::Cs,
            'is_active' => true,
        ]);

        $samaSecond = User::factory()->create([
            'name' => 'Sama',
            'email' => 'sama.dua@example.test',
            'role' => Role::Admin,
            'is_active' => false,
        ]);

        $zaki = User::factory()->create([
            'name' => 'Zaki',
            'email' => 'zaki@example.test',
            'role' => Role::Cs,
            'is_active' => true,
        ]);

        $response = $this->actingAs($actor)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users', 6)
                ->where('users', function ($users) use ($actor, $ani, $budi, $samaFirst, $samaSecond, $zaki): bool {
                    $users = collect($users)->map(fn ($user) => (array) $user)->values();

                    $expectedOrder = [
                        $actor->id,
                        $ani->id,
                        $budi->id,
                        $samaFirst->id,
                        $samaSecond->id,
                        $zaki->id,
                    ];

                    if ($users->pluck('id')->all() !== $expectedOrder) {
                        return false;
                    }

                    $expectedKeys = ['created_at', 'email', 'id', 'is_active', 'name', 'role'];

                    foreach ($users as $user) {
                        $keys = array_keys($user);
                        sort($keys);

                        if ($keys !== $expectedKeys) {
                            return false;
                        }

                        if (! is_bool($user['is_active'])) {
                            return false;
                        }

                        if (! in_array($user['role'], ['admin', 'cs'], true)) {
                            return false;
                        }
                    }

                    $first = $users->first();

                    return $first['created_at'] === '2026-12-17T10:30:00Z'
                        && $first['email'] === 'admin.penguji@example.test'
                        && $first['role'] === 'admin'
                        && $first['is_active'] === true
                        && $users->firstWhere('id', $ani->id)['is_active'] === false;
                })
            );

        $this->assertStringNotContainsString('remember_token', $response->getContent() ?: '');
        $this->assertStringNotContainsString('"password"', $response->getContent() ?: '');
    }
}
