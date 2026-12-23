<?php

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
        Schema::table('form_sheet_integrations', function (Blueprint $table) {
            $table->string('name', 100)->nullable()->after('form_id');
            $table->boolean('export_existing')->default(true)->after('is_active');
            $table->index('form_id', 'form_sheet_integrations_form_id_index');
        });

        DB::table('form_sheet_integrations')
            ->whereNull('name')
            ->update(['name' => 'Spreadsheet Utama']);

        Schema::table('form_sheet_integrations', function (Blueprint $table) {
            $table->dropUnique('form_sheet_integrations_form_id_unique');
        });

        Schema::create('form_sheet_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_sheet_integration_id')
                ->constrained('form_sheet_integrations')
                ->cascadeOnDelete();
            $table->foreignId('submission_id')
                ->constrained('submissions')
                ->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['form_sheet_integration_id', 'submission_id'],
                'form_sheet_sync_logs_integration_submission_unique',
            );
            $table->index(['form_sheet_integration_id', 'status'], 'form_sheet_sync_logs_integration_status_index');
            $table->index('submission_id', 'form_sheet_sync_logs_submission_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('form_sheet_sync_logs');

        Schema::table('form_sheet_integrations', function (Blueprint $table) {
            $table->dropIndex('form_sheet_integrations_form_id_index');
            $table->unique('form_id');
            $table->dropColumn(['name', 'export_existing']);
        });
    }
};
