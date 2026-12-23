<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    /**
     * Create or update the local/testing Admin account from config('admin.seed').
     *
     * Idempotent: keyed by normalized email, so running it multiple times keeps
     * a single row. Never prints or logs the configured password.
     */
    public function run(): void
    {
        $name = trim((string) config('admin.seed.name', ''));
        $email = Str::lower(trim((string) config('admin.seed.email', '')));
        $password = (string) config('admin.seed.password', '');

        if ($name === '' || $email === '' || $password === '') {
            $this->command?->warn('AdminUserSeeder dilewati: ADMIN_NAME, ADMIN_EMAIL, dan ADMIN_PASSWORD harus diisi.');

            return;
        }

        $adminRole = Role::query()->where('slug', Role::SLUG_ADMIN)->firstOrFail();

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
                'role_id' => $adminRole->id,
                'password_set_at' => now(),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $user->loadMissing('role');

        $this->command?->info("AdminUserSeeder selesai untuk {$user->email} (role={$user->role->slug}, active=".($user->is_active ? 'ya' : 'tidak').').');
    }
}
