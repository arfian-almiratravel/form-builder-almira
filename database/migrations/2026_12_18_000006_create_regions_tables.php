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
        Schema::create('provinces', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->string('name', 100);
        });

        Schema::create('regencies', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->string('province_code', 10);
            $table->string('name', 100);

            $table->index('province_code');
            $table->index('name');
            $table->foreign('province_code')->references('code')->on('provinces')->cascadeOnDelete();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->string('regency_code', 10);
            $table->string('name', 100);

            $table->index('regency_code');
            $table->index('name');
            $table->foreign('regency_code')->references('code')->on('regencies')->cascadeOnDelete();
        });

        Schema::create('villages', function (Blueprint $table) {
            $table->string('code', 15)->primary();
            $table->string('district_code', 10);
            $table->string('name', 150);
            $table->string('postal_code', 10)->nullable();

            $table->index('district_code');
            $table->index('name');
            $table->foreign('district_code')->references('code')->on('districts')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('villages');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('regencies');
        Schema::dropIfExists('provinces');
    }
};
