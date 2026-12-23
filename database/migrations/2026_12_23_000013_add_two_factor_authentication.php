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
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_method', 20)->nullable()->after('password_set_at');
            $table->text('two_factor_secret')->nullable()->after('two_factor_method');
            $table->string('two_factor_pending_method', 20)->nullable()->after('two_factor_secret');
            $table->text('two_factor_pending_secret')->nullable()->after('two_factor_pending_method');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_pending_secret');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_confirmed_at');
            $table->string('two_factor_email_code_hash', 255)->nullable()->after('two_factor_recovery_codes');
            $table->timestamp('two_factor_email_code_expires_at')->nullable()->after('two_factor_email_code_hash');
            $table->timestamp('two_factor_email_code_sent_at')->nullable()->after('two_factor_email_code_expires_at');
            $table->unsignedTinyInteger('two_factor_email_code_attempts')->default(0)->after('two_factor_email_code_sent_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_method',
                'two_factor_secret',
                'two_factor_pending_method',
                'two_factor_pending_secret',
                'two_factor_confirmed_at',
                'two_factor_recovery_codes',
                'two_factor_email_code_hash',
                'two_factor_email_code_expires_at',
                'two_factor_email_code_sent_at',
                'two_factor_email_code_attempts',
            ]);
        });
    }
};
