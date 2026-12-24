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
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('submissions_new_since')->nullable()->after('two_factor_email_code_attempts');
        });

        // Semua submission yang sudah ada sebelum fitur ini aktif dianggap
        // sudah dibaca untuk pengguna lama.
        DB::table('users')->update([
            'submissions_new_since' => now(),
        ]);

        Schema::create('submission_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamps();

            $table->unique(['submission_id', 'user_id']);
            $table->index(['user_id', 'submission_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('submission_reads');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('submissions_new_since');
        });
    }
};
