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
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('telegram_enabled')->default(false)->after('meta_pixel_submit_event');
            $table->json('telegram_recipients')->nullable()->after('telegram_enabled');
        });

        Schema::create('telegram_bot_settings', function (Blueprint $table) {
            $table->id();
            $table->text('bot_token')->nullable();
            $table->string('bot_username', 64)->nullable();
            $table->string('bot_name', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('telegram_notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->foreignId('submission_id')->constrained('submissions')->cascadeOnDelete();
            $table->string('chat_id', 64);
            $table->string('chat_title', 255)->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['submission_id', 'chat_id']);
            $table->index(['form_id', 'id']);
            $table->index('status');
        });

        $now = now();
        $definition = PermissionCatalog::definitions()[PermissionCatalog::TELEGRAM_MANAGE];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::TELEGRAM_MANAGE)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::TELEGRAM_MANAGE,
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
        Schema::dropIfExists('telegram_notification_logs');
        Schema::dropIfExists('telegram_bot_settings');

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::TELEGRAM_MANAGE)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['telegram_enabled', 'telegram_recipients']);
        });
    }
};
