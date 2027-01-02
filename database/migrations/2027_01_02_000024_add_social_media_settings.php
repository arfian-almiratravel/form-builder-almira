<?php

use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_media_settings', function (Blueprint $table) {
            $table->id();
            $table->string('instagram_url', 2048)->nullable();
            $table->string('tiktok_url', 2048)->nullable();
            $table->string('facebook_url', 2048)->nullable();
            $table->string('youtube_url', 2048)->nullable();
            $table->string('linkedin_url', 2048)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();

        // Tautan resmi awal Almira Travel; setelah ini dapat diubah Admin.
        DB::table('social_media_settings')->insert([
            'instagram_url' => 'https://www.instagram.com/almiratravelofficial/',
            'tiktok_url' => 'https://www.tiktok.com/@almiratravel_official',
            'facebook_url' => 'https://www.facebook.com/travelalmira',
            'youtube_url' => 'https://www.youtube.com/channel/UCm3q8zWjouBe4nuD-oRw3eQ',
            'linkedin_url' => 'https://www.linkedin.com/company/almira-travel/about/',
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $definition = PermissionCatalog::definitions()[PermissionCatalog::SOCIAL_MEDIA_MANAGE];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::SOCIAL_MEDIA_MANAGE)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::SOCIAL_MEDIA_MANAGE,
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

    public function down(): void
    {
        Schema::dropIfExists('social_media_settings');

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::SOCIAL_MEDIA_MANAGE)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
