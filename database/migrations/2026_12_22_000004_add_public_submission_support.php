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
        Schema::table('submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->string('respondent_name', 255)->nullable()->after('created_by');
            $table->string('respondent_contact', 255)->nullable()->after('respondent_name');
            $table->char('guest_token', 36)->nullable()->after('respondent_contact');
            $table->index('guest_token');
        });

        Schema::table('submission_revisions', function (Blueprint $table) {
            $table->unsignedBigInteger('edited_by')->nullable()->change();
        });

        Schema::table('files', function (Blueprint $table) {
            $table->unsignedBigInteger('uploaded_by')->nullable()->change();
            $table->char('guest_token', 36)->nullable()->after('uploaded_by');
            $table->index('guest_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropIndex(['guest_token']);
            $table->dropColumn('guest_token');
            $table->unsignedBigInteger('uploaded_by')->nullable(false)->change();
        });

        Schema::table('submission_revisions', function (Blueprint $table) {
            $table->unsignedBigInteger('edited_by')->nullable(false)->change();
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->dropIndex(['guest_token']);
            $table->dropColumn(['guest_token', 'respondent_contact', 'respondent_name']);
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
        });
    }
};
