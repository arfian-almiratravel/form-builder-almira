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
        Schema::create('google_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('google_user_id', 191);
            $table->string('email', 255);
            $table->string('name', 255)->nullable();
            $table->string('avatar_url', 500)->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->text('scopes')->nullable();
            $table->timestamp('needs_reconnect_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'google_user_id'], 'google_accounts_user_google_unique');
            $table->index('email');
        });

        Schema::table('form_sheet_integrations', function (Blueprint $table) {
            $table->string('auth_type', 20)->default('service_account')->after('name');
            $table->foreignId('google_account_id')
                ->nullable()
                ->after('auth_type')
                ->constrained('google_accounts')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('form_sheet_integrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('google_account_id');
            $table->dropColumn('auth_type');
        });

        Schema::dropIfExists('google_accounts');
    }
};
