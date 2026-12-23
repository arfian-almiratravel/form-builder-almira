<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('group', 50);
            $table->string('label', 100);
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        $now = now();
        $permissionIds = [];

        foreach (PermissionCatalog::definitions() as $key => $definition) {
            $permissionIds[$key] = DB::table('permissions')->insertGetId([
                'key' => $key,
                'group' => $definition['group'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roles = [
            'admin' => [
                'name' => 'Admin',
                'description' => 'Pengelola penuh sistem.',
                'is_system' => true,
                'permissions' => PermissionCatalog::keys(),
            ],
            'cs' => [
                'name' => 'CS',
                'description' => 'Customer service: melihat, mengekspor, dan mengedit submission.',
                'is_system' => false,
                'permissions' => [
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                ],
            ],
            'operasional' => [
                'name' => 'Operasional',
                'description' => 'Operasional harian: mengelola form dan submission.',
                'is_system' => false,
                'permissions' => [
                    PermissionCatalog::FORMS_MANAGE,
                    PermissionCatalog::FORMS_PUBLISH,
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                    PermissionCatalog::SUBMISSIONS_DELETE,
                ],
            ],
            'manager' => [
                'name' => 'Manager',
                'description' => 'Manajer: mengelola form, kategori, template, dan memantau submission.',
                'is_system' => false,
                'permissions' => [
                    PermissionCatalog::FORMS_MANAGE,
                    PermissionCatalog::FORMS_PUBLISH,
                    PermissionCatalog::FORMS_CATEGORIES_MANAGE,
                    PermissionCatalog::FORMS_TEMPLATES_MANAGE,
                    PermissionCatalog::SUBMISSIONS_VIEW,
                    PermissionCatalog::SUBMISSIONS_EXPORT,
                    PermissionCatalog::SUBMISSIONS_EDIT,
                    PermissionCatalog::SUBMISSIONS_DELETE,
                ],
            ],
        ];

        $roleIds = [];

        foreach ($roles as $slug => $role) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => $role['name'],
                'slug' => $slug,
                'description' => $role['description'],
                'is_system' => $role['is_system'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $roleIds[$slug] = $roleId;

            foreach ($role['permissions'] as $permissionKey) {
                DB::table('permission_role')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionIds[$permissionKey],
                ]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')
                ->nullable()
                ->after('password')
                ->constrained('roles')
                ->restrictOnDelete();
            $table->timestamp('password_set_at')->nullable()->after('role_id');
        });

        $adminRoleId = $roleIds['admin'];
        $csRoleId = $roleIds['cs'];

        foreach (DB::table('users')->select(['id', 'role', 'created_at'])->orderBy('id')->get() as $user) {
            $oldRole = is_string($user->role) ? $user->role : 'cs';

            DB::table('users')->where('id', $user->id)->update([
                'role_id' => $oldRole === 'admin' ? $adminRoleId : $csRoleId,
                'password_set_at' => $user->created_at ?? $now,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });

        Schema::create('user_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'accepted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_invitations');

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('cs')->after('password')->index();
        });

        $roleSlugs = DB::table('roles')->pluck('slug', 'id');

        foreach (DB::table('users')->select(['id', 'role_id'])->orderBy('id')->get() as $user) {
            $slug = is_int($user->role_id) || is_string($user->role_id)
                ? ($roleSlugs[$user->role_id] ?? 'cs')
                : 'cs';

            DB::table('users')->where('id', $user->id)->update([
                'role' => $slug === 'admin' ? 'admin' : 'cs',
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('password_set_at');
        });

        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
