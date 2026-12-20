<?php

namespace Tests\Feature\T05;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

abstract class T05TestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(string $name = 'Admin Penguji', ?string $email = null): User
    {
        return User::factory()->admin()->create([
            'name' => $name,
            'email' => $email ?? 'admin-'.uniqid().'@example.test',
            'password' => Hash::make('PasswordAdmin123'),
        ]);
    }

    protected function makeCs(string $name = 'Staf CS', ?string $email = null): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email ?? 'cs-'.uniqid().'@example.test',
            'password' => Hash::make('PasswordCs123'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function storePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pengguna Baru',
            'email' => 'pengguna.baru@example.test',
            'password' => 'RahasiaUji123',
            'password_confirmation' => 'RahasiaUji123',
            'role' => Role::Cs->value,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function updatePayload(User $target, array $overrides = []): array
    {
        return array_merge([
            'name' => $target->name,
            'email' => $target->email,
            'role' => $target->role->value,
            'is_active' => $target->is_active,
        ], $overrides);
    }

    /**
     * @param  list<string>  $forbiddenValues
     */
    protected function assertMetadataHasNoPii(?array $metadata, array $forbiddenValues): void
    {
        $encoded = json_encode($metadata ?? [], JSON_THROW_ON_ERROR);

        foreach ($forbiddenValues as $value) {
            if ($value === '') {
                continue;
            }

            $this->assertStringNotContainsString($value, $encoded);
        }
    }

    /**
     * MySQL JSON storage may reorder object keys; compare metadata
     * independently of key order while keeping list order and scalar types.
     *
     * @param  array<string, mixed>  $expected
     */
    protected function assertMetadataSame(array $expected, ?array $actual): void
    {
        $actual ??= [];
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    /**
     * @return list<ActivityLog>
     */
    protected function logsFor(string $action): array
    {
        return ActivityLog::query()->where('action', $action)->orderBy('id')->get()->all();
    }
}
