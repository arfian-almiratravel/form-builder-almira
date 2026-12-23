<?php

namespace Tests\Feature\T05;

use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

abstract class T05TestCase extends TestCase
{
    use RefreshDatabase;

    protected function roleId(string $slug): int
    {
        return (int) Role::query()->where('slug', $slug)->value('id');
    }

    protected function adminRoleId(): int
    {
        return $this->roleId(Role::SLUG_ADMIN);
    }

    protected function csRoleId(): int
    {
        return $this->roleId(Role::SLUG_CS);
    }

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

    protected function makeUserWithRole(string $slug, string $name = 'Pengguna Uji', ?string $email = null): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email ?? $slug.'-'.uniqid().'@example.test',
            'role_id' => $this->roleId($slug),
            'password' => Hash::make('PasswordUji123'),
        ]);
    }

    protected function makePendingUser(string $name, string $email, string $roleSlug = Role::SLUG_CS): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role_id' => $this->roleId($roleSlug),
            'password' => Hash::make('Sementara123'),
            'password_set_at' => null,
            'email_verified_at' => null,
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
            'role_id' => $this->csRoleId(),
            'is_active' => true,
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
            'role_id' => $target->role_id,
            'is_active' => $target->is_active,
        ], $overrides);
    }

    protected function extractTokenFromMail(UserInvitationMail $mail): string
    {
        $path = parse_url($mail->invitationUrl, PHP_URL_PATH) ?? '';
        $segments = explode('/', trim($path, '/'));
        $token = end($segments);

        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        return $token;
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
