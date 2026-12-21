<?php

namespace Tests\Feature\T02;

use App\Models\Form;
use App\Models\FormCategory;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\FormPublisher;
use App\Services\FormVersionService;
use Database\Seeders\FormCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormCategoryTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    public function test_form_category_seeder_is_idempotent_and_creates_initial_categories(): void
    {
        (new FormCategorySeeder)->run();
        (new FormCategorySeeder)->run();

        $this->assertSame(3, FormCategory::query()->count());
        $this->assertSame(
            ['Umum', 'Haji', 'Umroh'],
            FormCategory::query()->orderBy('sort_order')->pluck('name')->all(),
        );
    }

    public function test_admin_can_list_create_update_categories_with_validation_and_last_active_guard(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $this->get('/admin/categories')->assertRedirect(route('login'));

        $this->actingAs($cs)->get('/admin/categories')->assertForbidden();
        $this->actingAs($cs)->post('/admin/categories', [
            'name' => 'CS Tidak Boleh',
        ])->assertForbidden();

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => '  Umum  ',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success', 'Kategori dibuat.');

        $umum = FormCategory::query()->where('name', 'Umum')->firstOrFail();
        $this->assertSame(1, $umum->sort_order);
        $this->assertTrue($umum->is_active);

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Umum',
        ])->assertSessionHasErrors('name');

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Haji',
            'sort_order' => 2,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Umroh',
            'sort_order' => 3,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $haji = FormCategory::query()->where('name', 'Haji')->firstOrFail();
        $umroh = FormCategory::query()->where('name', 'Umroh')->firstOrFail();

        $this->actingAs($admin)->put("/admin/categories/{$umroh->id}", [
            'name' => 'Umroh Plus',
            'sort_order' => 4,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success', 'Kategori diperbarui.');

        $this->assertSame('Umroh Plus', $umroh->fresh()->name);
        $this->assertSame(4, $umroh->fresh()->sort_order);

        // Duplicate name on update rejected.
        $this->actingAs($admin)->put("/admin/categories/{$haji->id}", [
            'name' => 'Umum',
            'sort_order' => 2,
            'is_active' => true,
        ])->assertSessionHasErrors('name');

        // Deactivate one while others remain active.
        $this->actingAs($admin)->put("/admin/categories/{$umroh->id}", [
            'name' => 'Umroh Plus',
            'sort_order' => 4,
            'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($umroh->fresh()->is_active);

        // Deactivate the second-to-last active category.
        $this->actingAs($admin)->put("/admin/categories/{$haji->id}", [
            'name' => 'Haji',
            'sort_order' => 2,
            'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Last active category cannot be deactivated.
        $this->actingAs($admin)->put("/admin/categories/{$umum->id}", [
            'name' => 'Umum',
            'sort_order' => 1,
            'is_active' => false,
        ])->assertSessionHasErrors('is_active');
        $this->assertTrue($umum->fresh()->is_active);

        // Create a form so forms_count is reflected in index.
        app(FormVersionService::class)->createFormWithDefaultDraft($admin, 'Form Umum', $umum->id);

        $this->actingAs($admin)
            ->get('/admin/categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/index')
                ->has('categories', 3)
                ->where('categories.0', [
                    'id' => $umum->id,
                    'name' => 'Umum',
                    'sort_order' => 1,
                    'is_active' => true,
                    'forms_count' => 1,
                ])
            );
    }

    public function test_form_creation_assigns_category_and_category_change_does_not_bump_revision_or_version(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $umum = FormCategory::query()->create([
            'name' => 'Umum',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $haji = FormCategory::query()->create([
            'name' => 'Haji',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $umroh = FormCategory::query()->create([
            'name' => 'Umroh',
            'sort_order' => 3,
            'is_active' => true,
        ]);
        $inactive = FormCategory::query()->create([
            'name' => 'Lama',
            'sort_order' => 4,
            'is_active' => false,
        ]);

        // Omitted category defaults to Umum.
        $this->actingAs($admin)->post('/admin/forms', [
            'name' => 'Form Default',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $defaultForm = Form::query()->where('name', 'Form Default')->firstOrFail();
        $this->assertSame($umum->id, $defaultForm->category_id);

        // Invalid/inactive category rejected.
        $this->actingAs($admin)->post('/admin/forms', [
            'name' => 'Form Invalid',
            'category_id' => $inactive->id,
        ])->assertSessionHasErrors('category_id');
        $this->actingAs($admin)->post('/admin/forms', [
            'name' => 'Form Invalid',
            'category_id' => 999999,
        ])->assertSessionHasErrors('category_id');

        // Create with chosen category via HTTP.
        $this->actingAs($admin)->post('/admin/forms', [
            'name' => 'Form Haji',
            'category_id' => $haji->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $form = Form::query()->where('name', 'Form Haji')->firstOrFail();
        $this->assertSame($haji->id, $form->category_id);

        // Publish v1 so it appears on CS forms and responses page.
        $draft = $this->workingDraft($form);
        $draft->schema = $this->validSingleFieldSchema();
        $draft->save();
        app(FormPublisher::class)->publish($form, $draft->id, $admin);

        $form->refresh();
        $versionsBefore = FormVersion::query()->where('form_id', $form->id)->count();

        $this->actingAs($admin)
            ->get(route('admin.forms.builder', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('form.category', ['id' => $haji->id, 'name' => 'Haji'])
                ->has('categories', 4)
                ->where('categories.3.is_active', false)
            );

        $this->actingAs($admin)
            ->get('/admin/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.id', $form->id)
                ->where('forms.0.category', ['id' => $haji->id, 'name' => 'Haji'])
                ->has('categories', 4)
            );

        $this->actingAs($cs)
            ->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.id', $form->id)
                ->where('forms.0.category', ['id' => $haji->id, 'name' => 'Haji'])
            );

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('form.category', ['id' => $haji->id, 'name' => 'Haji'])
            );

        // CS cannot change category; inactive category rejected.
        $this->actingAs($cs)->putJson(route('admin.forms.category.update', $form), [
            'category_id' => $umroh->id,
        ])->assertForbidden();

        $this->actingAs($admin)->putJson(route('admin.forms.category.update', $form), [
            'category_id' => $inactive->id,
        ])->assertStatus(422)->assertJsonValidationErrors('category_id');

        $this->actingAs($admin)->putJson(route('admin.forms.category.update', $form), [
            'category_id' => $umroh->id,
        ])->assertOk()
            ->assertJsonPath('data.form.category', ['id' => $umroh->id, 'name' => 'Umroh']);

        $form->refresh();
        $this->assertSame($umroh->id, $form->category_id);
        $this->assertSame(1, $form->currentVersion?->revision_no);
        $this->assertSame($versionsBefore, FormVersion::query()->where('form_id', $form->id)->count());
    }
}
