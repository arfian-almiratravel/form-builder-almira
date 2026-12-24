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
        Schema::table('submissions', function (Blueprint $table) {
            $table->timestamp('recorded_at')->nullable()->after('last_edited_at');
            $table->foreignId('recorded_by')->nullable()->after('recorded_at')
                ->constrained('users')->nullOnDelete();
            $table->index('recorded_at');
        });

        // Semua submission yang sudah ada sebelum fitur pencatatan aktif
        // dianggap sudah dicatat (baseline).
        DB::statement('UPDATE submissions SET recorded_at = submitted_at WHERE recorded_at IS NULL');

        Schema::dropIfExists('submission_reads');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('submissions_new_since');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('submissions_new_since')->nullable()->after('two_factor_email_code_attempts');
        });

        Schema::create('submission_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamps();

            $table->unique(['submission_id', 'user_id']);
            $table->index(['user_id', 'submission_id']);
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->dropForeign(['recorded_by']);
            $table->dropIndex(['recorded_at']);
            $table->dropColumn(['recorded_at', 'recorded_by']);
        });
    }
};
