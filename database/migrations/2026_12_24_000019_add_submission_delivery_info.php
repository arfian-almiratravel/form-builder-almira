<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->string('submitter_ip', 45)->nullable()->after('guest_token');
            $table->string('submitter_user_agent', 512)->nullable()->after('submitter_ip');
            $table->string('submitter_page_url', 2048)->nullable()->after('submitter_user_agent');
        });
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn(['submitter_ip', 'submitter_user_agent', 'submitter_page_url']);
        });
    }
};
