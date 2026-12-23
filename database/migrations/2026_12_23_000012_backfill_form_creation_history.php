<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FORM_MORPH_CLASS = 'App\\Models\\Form';

    /**
     * Backfill riwayat "Form dibuat" untuk form yang sudah ada sebelum fitur
     * riwayat aktivitas ditambahkan. Idempotent dan memakai waktu pembuatan asli.
     */
    public function up(): void
    {
        $now = now();
        $forms = DB::table('forms')
            ->select(['id', 'category_id', 'created_by', 'created_at'])
            ->orderBy('id')
            ->get();

        foreach ($forms as $form) {
            $formId = (int) $form->id;
            $exists = DB::table('activity_logs')
                ->where('action', 'form_created')
                ->where('subject_type', self::FORM_MORPH_CLASS)
                ->where('subject_id', $formId)
                ->exists();

            if ($exists) {
                continue;
            }

            $categoryId = $form->category_id !== null ? (int) $form->category_id : null;
            $categoryName = $categoryId !== null
                ? DB::table('form_categories')->where('id', $categoryId)->value('name')
                : null;

            DB::table('activity_logs')->insert([
                'user_id' => $form->created_by !== null ? (int) $form->created_by : null,
                'action' => 'form_created',
                'subject_type' => self::FORM_MORPH_CLASS,
                'subject_id' => $formId,
                'metadata' => json_encode([
                    'form_id' => $formId,
                    'category_id' => $categoryId,
                    'category_name' => is_string($categoryName) ? $categoryName : null,
                    'template_id' => null,
                    'backfilled' => true,
                ], JSON_THROW_ON_ERROR),
                'ip_address' => null,
                'created_at' => $form->created_at ?? $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('activity_logs')
            ->where('action', 'form_created')
            ->where('subject_type', self::FORM_MORPH_CLASS)
            ->where('metadata->backfilled', true)
            ->delete();
    }
};
