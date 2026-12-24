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
            $table->boolean('meta_pixel_enabled')->default(false)->after('gtm_container_id');
            $table->string('meta_pixel_id', 20)->nullable()->after('meta_pixel_enabled');
        });

        $now = now();
        $definition = PermissionCatalog::definitions()[PermissionCatalog::META_PIXEL_MANAGE];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::META_PIXEL_MANAGE)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::META_PIXEL_MANAGE,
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
            ->where('key', PermissionCatalog::META_PIXEL_MANAGE)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['meta_pixel_enabled', 'meta_pixel_id']);
        });
    }
};
