<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->string('slug', 120)->nullable()->after('category_id');
        });

        $used = [];
        $rows = DB::table('forms')->orderBy('id')->get(['id', 'name']);

        foreach ($rows as $row) {
            $base = trim(Str::slug((string) $row->name), '-');

            if ($base === '') {
                $base = 'form';
            }

            $base = Str::limit($base, 100, '');
            $slug = $base;
            $suffix = 2;

            while (isset($used[$slug])) {
                $slug = $base.'-'.$suffix;
                $suffix++;
            }

            DB::table('forms')->where('id', $row->id)->update(['slug' => $slug]);
            $used[$slug] = true;
        }

        Schema::table('forms', function (Blueprint $table) {
            $table->string('slug', 120)->nullable(false)->change();
            $table->unique('slug');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
