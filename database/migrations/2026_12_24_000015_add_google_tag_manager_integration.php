<?php

use App\Models\Role;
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
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('gtm_enabled')->default(false)->after('status');
            $table->string('gtm_container_id', 20)->nullable()->after('gtm_enabled');
        });

        $now = now();
        $definition = PermissionCatalog::definitions()[PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE,
                'group' => $definition['group'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $adminRoleId = DB::table('roles')->where('slug', Role::SLUG_ADMIN)->value('id');

        if ($adminRoleId !== null) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $adminRoleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['gtm_enabled', 'gtm_container_id']);
        });
    }
};
