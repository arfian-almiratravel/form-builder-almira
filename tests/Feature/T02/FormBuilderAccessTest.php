<?php

namespace Tests\Feature\T02;

use App\Enums\FormStatus;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\FormAssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormBuilderAccessTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    public function test_guest_is_redirected_to_login_for_form_builder_pages_and_json_gets_401(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Guest');
        $draft = $this->workingDraft($form);
        $logsBefore = ActivityLog::query()->count();

        foreach ([
            route('admin.forms.index'),
            route('admin.forms.builder', $form),
            route('admin.forms.preview', $form),
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $this->postJson(route('admin.forms.store'), ['name' => 'Form Baru'])->assertUnauthorized();
        $this->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $this->validSingleFieldSchema(),
        ])->assertUnauthorized();
        $this->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])->assertUnauthorized();
        $this->postJson(route('admin.forms.archive', $form))->assertUnauthorized();
        $this->post(
            route('admin.forms.assets.store', $form),
            [],
            ['Accept' => 'application/json'],
        )->assertUnauthorized();

        $this->assertSame(1, Form::query()->count());
        $this->assertSame(1, FormVersion::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
    }

    public function test_cs_is_forbidden_for_all_admin_form_routes_and_cannot_mutate_data(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->createFormViaService($admin, 'Form CS');
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $schemaBefore = $draft->schema;
        $logsBefore = ActivityLog::query()->count();

        $this->actingAs($cs)->get(route('admin.forms.index'))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.builder', $form))->assertForbidden();
        $this->actingAs($cs)->get(route('admin.forms.preview', $form))->assertForbidden();

        $this->actingAs($cs)->postJson(route('admin.forms.store'), ['name' => 'Form CS Buat'])
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->actingAs($cs)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $this->schemaWithFields([
                $this->textField('fld_nama_lengkap', 'nama_lengkap', ['label' => 'Diubah CS']),
            ]),
        ])->assertForbidden();

        $this->actingAs($cs)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertForbidden();

        $this->actingAs($cs)->postJson(route('admin.forms.archive', $form))->assertForbidden();

        $this->actingAs($cs)->post(
            route('admin.forms.assets.store', $form),
            [],
            ['Accept' => 'application/json'],
        )->assertForbidden();

        $this->assertSame(1, Form::query()->count());
        $this->assertSame(FormStatus::Draft, $form->fresh()->status);
        $this->assertEquals($schemaBefore, $draft->fresh()->schema);
        $this->assertSame(1, FormVersion::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
    }

    public function test_inactive_admin_is_rejected_from_admin_form_routes(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $this->actingAs($inactiveAdmin)
            ->get(route('admin.forms.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', EnsureUserIsActive::INACTIVE_MESSAGE);

        $this->actingAs($inactiveAdmin)
            ->postJson(route('admin.forms.store'), ['name' => 'Form Nonaktif'])
            ->assertRedirect(route('login'));

        $this->assertSame(0, Form::query()->count());
    }

    public function test_cs_can_still_view_form_asset_but_not_manage_forms(): void
    {
        Storage::fake('form_assets');
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->createFormViaService($admin, 'Form Aset CS');

        $asset = app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image('logo.png', 10, 10),
        );

        $this->actingAs($cs)->get('/form-assets/'.$asset->id)->assertOk();
        $this->actingAs($cs)->get(route('admin.forms.index'))->assertForbidden();
    }
}
