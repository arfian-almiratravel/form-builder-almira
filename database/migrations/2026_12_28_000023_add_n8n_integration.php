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
            $table->boolean('n8n_enabled')->default(false)->after('telegram_recipients');
            $table->string('n8n_webhook_url', 2048)->nullable()->after('n8n_enabled');
            $table->text('n8n_secret')->nullable()->after('n8n_webhook_url');
        });

        Schema::create('n8n_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->foreignId('submission_id')->nullable()->constrained('submissions')->cascadeOnDelete();
            $table->string('event', 64);
            $table->uuid('event_id')->unique();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['form_id', 'id']);
            $table->index('status');
        });

        $now = now();
        $definition = PermissionCatalog::definitions()[PermissionCatalog::N8N_MANAGE];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::N8N_MANAGE)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::N8N_MANAGE,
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
        Schema::dropIfExists('n8n_deliveries');

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['n8n_enabled', 'n8n_webhook_url', 'n8n_secret']);
        });

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::N8N_MANAGE)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
