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
        Schema::create('submission_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->foreignId('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 255);
            $table->string('disk', 30)->default('imports');
            $table->string('file_path', 255);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_extension', 10);
            $table->string('source_mode', 20)->default('columns');
            $table->json('source_columns')->nullable();
            $table->string('status', 30)->default('uploaded');
            $table->json('mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['form_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('submission_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_import_id')->constrained('submission_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('errors');
            $table->timestamps();

            $table->index(['submission_import_id', 'row_number']);
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->foreignId('submission_import_id')
                ->nullable()
                ->after('recorded_by')
                ->constrained('submission_imports')
                ->nullOnDelete();
            $table->string('import_source_id', 191)->nullable()->after('submission_import_id');

            $table->unique(['form_id', 'import_source_id']);
        });

        $now = now();
        $definition = PermissionCatalog::definitions()[PermissionCatalog::SUBMISSIONS_IMPORT];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::SUBMISSIONS_IMPORT)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::SUBMISSIONS_IMPORT,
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
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropUnique(['form_id', 'import_source_id']);
            $table->dropForeign(['submission_import_id']);
            $table->dropColumn(['submission_import_id', 'import_source_id']);
        });

        Schema::dropIfExists('submission_import_errors');
        Schema::dropIfExists('submission_imports');

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::SUBMISSIONS_IMPORT)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
