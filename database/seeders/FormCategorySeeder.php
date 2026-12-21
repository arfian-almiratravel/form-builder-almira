<?php

namespace Database\Seeders;

use App\Models\FormCategory;
use Illuminate\Database\Seeder;

class FormCategorySeeder extends Seeder
{
    /**
     * Seed initial form categories (idempotent by name).
     */
    public function run(): void
    {
        $categories = [
            ['name' => FormCategory::DEFAULT_NAME, 'sort_order' => 1],
            ['name' => 'Haji', 'sort_order' => 2],
            ['name' => 'Umroh', 'sort_order' => 3],
        ];

        foreach ($categories as $category) {
            FormCategory::query()->updateOrCreate(
                ['name' => $category['name']],
                [
                    'sort_order' => $category['sort_order'],
                    'is_active' => true,
                ],
            );
        }

        $this->command?->info('FormCategorySeeder selesai: '.FormCategory::query()->count().' kategori.');
    }
}
