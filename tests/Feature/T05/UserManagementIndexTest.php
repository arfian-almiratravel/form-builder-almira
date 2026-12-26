<?php

namespace Tests\Feature\T05;

use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class UserManagementIndexTest extends T05TestCase
{
    public function test_index_returns_exact_props_sorted_by_name_with_invitation_statuses(): void
    {
        $actor = $this->makeAdmin('A Admin', 'admin.penguji@example.test');
        $actor->forceFill(['created_at' => Carbon::parse('2026-12-17 10:30:00', 'UTC')])->saveQuietly();

        $ani = User::factory()->create([
            'name' => 'B Ani',
            'email' => 'ani@example.test',
            'role_id' => $this->csRoleId(),
            'is_active' => false,
            'password_set_at' => now(),
        ]);

        $budi = User::factory()->create([
            'name' => 'C Budi',
            'email' => 'budi@example.test',
            'role_id' => $this->csRoleId(),
            'is_active' => true,
            'password_set_at' => now(),
        ]);

        $citra = $this->makePendingUser('D Citra', 'citra@example.test');
        $citraExpiry = Carbon::now('UTC')->addDays(7)->startOfSecond();
        $citraInvitation = $citra->invitations()->create([
            'token_hash' => hash('sha256', 'citra-token'),
            'expires_at' => $citraExpiry,
            'accepted_at' => null,
            'created_by' => $actor->id,
        ]);

        $dodi = $this->makePendingUser('E Dodi', 'dodi@example.test');
        $dodi->invitations()->create([
            'token_hash' => hash('sha256', 'dodi-token'),
            'expires_at' => Carbon::parse('2020-01-01 00:00:00', 'UTC'),
            'accepted_at' => null,
            'created_by' => $actor->id,
        ]);

        $eka = $this->makePendingUser('F Eka', 'eka@example.test');
        $eka->forceFill(['is_active' => false])->save();

        $response = $this->actingAs($actor)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users', 6)
                ->has('roles', 4)
                ->where('roles.0.slug', 'admin')
                ->where('roles.0.is_system', true)
                ->where('roles.1.slug', 'cs')
                ->where('roles.1.is_system', false)
                ->where('users', function ($users) use ($actor, $ani, $budi, $citra, $dodi, $eka, $citraInvitation, $citraExpiry): bool {
                    $users = collect($users)->map(fn ($user) => (array) $user)->values();

                    $expectedOrder = [
                        $actor->id,
                        $ani->id,
                        $budi->id,
                        $citra->id,
                        $dodi->id,
                        $eka->id,
                    ];

                    if ($users->pluck('id')->all() !== $expectedOrder) {
                        return false;
                    }

                    $expectedKeys = [
                        'can_resend_invitation',
                        'created_at',
                        'email',
                        'id',
                        'invitation_expires_at',
                        'invitation_status',
                        'is_active',
                        'name',
                        'role',
                        'two_factor_enabled',
                        'two_factor_method',
                        'two_factor_required',
                    ];

                    foreach ($users as $user) {
                        $keys = array_keys($user);
                        sort($keys);

                        if ($keys !== $expectedKeys) {
                            return false;
                        }

                        $roleKeys = array_keys($user['role']);
                        sort($roleKeys);

                        if ($roleKeys !== ['id', 'name', 'slug']) {
                            return false;
                        }

                        if (! is_bool($user['is_active']) || ! is_bool($user['can_resend_invitation'])) {
                            return false;
                        }
                    }

                    $byId = $users->keyBy('id');
                    $first = $users->first();

                    return $first['created_at'] === '2026-12-17T10:30:00Z'
                        && $first['email'] === 'admin.penguji@example.test'
                        && $first['role']['slug'] === 'admin'
                        && $first['invitation_status'] === 'active'
                        && $first['invitation_expires_at'] === null
                        && $first['can_resend_invitation'] === false
                        && $first['two_factor_enabled'] === true
                        && $first['two_factor_method'] === 'email'
                        && $first['two_factor_required'] === true
                        && $byId[$ani->id]['two_factor_enabled'] === false
                        && $byId[$ani->id]['two_factor_method'] === null
                        && $byId[$ani->id]['two_factor_required'] === false
                        && $byId[$ani->id]['invitation_status'] === 'active'
                        && $byId[$ani->id]['is_active'] === false
                        && $byId[$ani->id]['can_resend_invitation'] === false
                        && $byId[$budi->id]['invitation_status'] === 'active'
                        && $byId[$budi->id]['can_resend_invitation'] === false
                        && $byId[$citra->id]['invitation_status'] === 'invited'
                        && $byId[$citra->id]['invitation_expires_at'] === $citraExpiry->toIso8601ZuluString()
                        && $byId[$citra->id]['can_resend_invitation'] === true
                        && $byId[$dodi->id]['invitation_status'] === 'expired'
                        && $byId[$dodi->id]['invitation_expires_at'] === null
                        && $byId[$dodi->id]['can_resend_invitation'] === true
                        && $byId[$eka->id]['invitation_status'] === 'not_invited'
                        && $byId[$eka->id]['can_resend_invitation'] === false
                        && $citraInvitation->user_id === $citra->id;
                })
            );

        $content = $response->getContent() ?: '';
        $this->assertStringNotContainsString('remember_token', $content);
        $this->assertStringNotContainsString('"password"', $content);
        $this->assertStringNotContainsString('token_hash', $content);
        $this->assertStringNotContainsString($citraInvitation->token_hash, $content);
    }
}
