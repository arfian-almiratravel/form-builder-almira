<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('form_sheet_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->unique()->constrained('forms')->cascadeOnDelete();
            $table->string('spreadsheet_id', 255);
            $table->string('sheet_name', 100);
            $table->boolean('is_active')->default(false);
            $table->unsignedBigInteger('sheet_id')->nullable();
            $table->json('field_columns')->nullable();
            $table->unsignedInteger('app_columns_count')->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('sync_status', 20)->default('idle');
            $table->unsignedInteger('sync_total')->default(0);
            $table->unsignedInteger('sync_processed')->default(0);
            $table->timestamp('sync_started_at')->nullable();
            $table->timestamp('sync_finished_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('form_sheet_integrations');
    }
};
