<?php

namespace Tests\Feature\T04;

use App\Jobs\SyncFormSheetChunkJob;
use App\Jobs\SyncFormSheetHeaderJob;
use App\Jobs\SyncFormSheetSubmissionJob;
use App\Models\FormSheetIntegration;
use App\Models\Submission;
use App\Models\User;
use App\Services\FormArchiver;
use App\Services\FormPublisher;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheets\GoogleSheetsGateway;
use App\Services\GoogleSheetSyncService;
use App\Services\SubmissionRevisionService;
use App\Services\SubmissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeGoogleSheetsGateway;

class GoogleSheetIntegrationTest extends T04TestCase
{
    private const SPREADSHEET_ID = '1AbCdEfGhIjKlMnOpQrStUvWxYz1234567890';

    private FakeGoogleSheetsGateway $sheets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sheets = new FakeGoogleSheetsGateway;
        $this->app->instance(GoogleSheetsGateway::class, $this->sheets);
    }

    private function activeIntegration(User $admin, int $formId, string $sheetName = 'Submission'): FormSheetIntegration
    {
        $this->sheets->seedSpreadsheet(self::SPREADSHEET_ID);

        return FormSheetIntegration::query()->create([
            'form_id' => $formId,
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => $sheetName,
            'is_active' => true,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    public function test_admin_can_configure_test_activate_and_schedule_sync_all(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_telepon', 'telepon', ['label' => 'Telepon']),
        ], 'Form Sheet Admin');
        $this->sheets->seedSpreadsheet(self::SPREADSHEET_ID);

        $pageUrl = "/admin/forms/{$form->slug}/integrations/google-sheets";

        $this->get($pageUrl)->assertRedirect(route('login'));
        $this->actingAs($cs)->get($pageUrl)->assertForbidden();
        $this->actingAs($cs)->put($pageUrl, [
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => 'Submission',
            'is_active' => false,
        ])->assertForbidden();
        $this->actingAs($cs)->postJson("{$pageUrl}/test", [
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => 'Submission',
        ])->assertForbidden();
        $this->actingAs($cs)->post("{$pageUrl}/sync")->assertForbidden();

        $this->actingAs($admin)
            ->get($pageUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/google-sheet')
                ->where('form.slug', $form->slug)
                ->where('form.name', 'Form Sheet Admin')
                ->where('integration', null)
                ->where('credentialsConfigured', true)
            );

        // Validasi link/ID, nama tab, dan is_active.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->put($pageUrl, [
                'spreadsheet_id' => 'bukan-link-valid',
                'sheet_name' => 'Bad/Name',
                'is_active' => false,
            ])
            ->assertSessionHasErrors(['spreadsheet_id', 'sheet_name']);

        // Simpan nonaktif: link dinormalisasi menjadi ID, belum ada panggilan Google.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->put($pageUrl, [
                'spreadsheet_id' => 'https://docs.google.com/spreadsheets/d/'.self::SPREADSHEET_ID.'/edit#gid=0',
                'sheet_name' => 'Submission',
                'is_active' => false,
            ])
            ->assertRedirect($pageUrl)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengaturan integrasi Google Sheets disimpan.');

        $integration = FormSheetIntegration::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame(self::SPREADSHEET_ID, $integration->spreadsheet_id);
        $this->assertFalse($integration->is_active);
        $this->assertSame([], $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission'));

        // Test koneksi membuat tab + header bila belum ada.
        $this->actingAs($admin)
            ->postJson("{$pageUrl}/test", [
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
            ])
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.spreadsheet_id', self::SPREADSHEET_ID);

        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at',
            'Nama', 'Telepon',
        ], $rows[0] ?? []);

        // Kegagalan Google saat aktivasi tidak mengaktifkan integrasi.
        $this->sheets->exception = new GoogleSheetsException('Akses ke spreadsheet ditolak.');
        $this->actingAs($admin)
            ->from($pageUrl)
            ->put($pageUrl, [
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => true,
            ])
            ->assertSessionHasErrors('spreadsheet_id');
        $this->assertFalse($integration->fresh()->is_active);
        $this->sheets->exception = null;

        // Aktivasi menguji koneksi lalu menyimpan kolom aplikasi.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->put($pageUrl, [
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => true,
            ])
            ->assertRedirect($pageUrl)
            ->assertSessionHasNoErrors();

        $integration->refresh();
        $this->assertTrue($integration->is_active);
        $this->assertSame(9, $integration->app_columns_count);
        $this->assertCount(2, $integration->field_columns ?? []);
        $this->assertNotNull($integration->sheet_id);

        // Sync semua: status queued + job chunk pertama dikirim.
        Queue::fake();
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post("{$pageUrl}/sync")
            ->assertRedirect($pageUrl)
            ->assertSessionHas('success', 'Sinkronisasi semua submission dijadwalkan.');

        $integration->refresh();
        $this->assertSame(FormSheetIntegration::STATUS_QUEUED, $integration->sync_status);
        $this->assertSame(0, $integration->sync_total);
        Queue::assertPushed(SyncFormSheetChunkJob::class, function (SyncFormSheetChunkJob $job) use ($integration): bool {
            return $job->integrationId === $integration->id && $job->afterId === 0;
        });
    }

    public function test_submission_sync_lifecycle_and_new_columns_preserve_manual_columns(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Sync']);

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => false]),
        ], 'Form Siklus Sheet');

        $integration = $this->activeIntegration($admin, $form->id);
        $service = app(GoogleSheetSyncService::class);
        $integration = $service->syncHeader($form, $integration);

        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at', 'Nama',
        ], $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission')[0]);

        $submission = $this->createSubmission(
            $cs,
            $form,
            ['fld_nama' => 'Budi'],
            null,
            Carbon::parse('2026-12-22T01:00:00Z'),
        );

        $service->syncSubmission($submission);
        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertCount(2, $rows);
        $this->assertSame((string) $submission->id, (string) $rows[1][0]);
        $this->assertSame('CS Sync', $rows[1][2]);
        $this->assertSame('Budi', $rows[1][7]);

        // Admin menambahkan kolom manual di kanan kolom aplikasi + catatan di baris submission.
        $this->sheets->batchUpdateValues(self::SPREADSHEET_ID, [
            ['range' => "'Submission'!I1:I2", 'values' => [['Catatan Admin'], ['manual note']]],
        ]);

        // Publish versi baru dengan field Email baru.
        $draft = $this->workingDraft($form);
        $draft->schema = $this->schemaWithFields([
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => false]),
            $this->textField('fld_email', 'email', ['label' => 'Email']),
        ], $this->baseSettings('Form Siklus Sheet'));
        $draft->save();

        // Queue sync di test berjalan sinkron sehingga job header langsung menambah kolom.
        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        $form->refresh();

        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at',
            'Nama', 'Email', 'Catatan Admin',
        ], $rows[0]);
        $this->assertSame('manual note', $rows[1][9]);
        $this->assertSame('', $rows[1][8]);

        $integration->refresh();
        $this->assertSame(9, $integration->app_columns_count);

        // Edit submission lewat service -> job sync memperbarui baris yang sama.
        // Submission ini terikat versi v1 (tanpa field Email), jadi kolom Email kosong.
        app(SubmissionRevisionService::class)->update(
            $submission,
            $cs,
            ['fld_nama' => 'Budi Edit'],
            1,
            'Koreksi data',
        );

        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertCount(2, $rows);
        $this->assertSame('Budi Edit', $rows[1][7]);
        $this->assertSame('', $rows[1][8]);
        $this->assertSame('manual note', $rows[1][9]);
        $this->assertSame(2, $rows[1][4]);

        // Soft delete -> baris dihapus dari sheet; restore -> baris ditambahkan lagi.
        $this->actingAs($admin)
            ->delete(route('submissions.destroy', $submission))
            ->assertRedirect(route('submissions.index'));
        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertCount(1, $rows);

        $submission = Submission::withTrashed()->findOrFail($submission->id);
        $this->actingAs($admin)
            ->post(route('submissions.restore', $submission))
            ->assertRedirect();
        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertCount(2, $rows);
        $this->assertSame('Budi Edit', $rows[1][7]);
        $this->assertSame('', $rows[1][8]);
        $this->assertSame('', $rows[1][9] ?? '');
        $this->assertSame('Catatan Admin', $rows[0][9]);

        // Submission baru memakai versi v2 (punya Email) -> nilai kolom baru terisi.
        $version2 = $this->publishedVersion($form->fresh());
        $newSubmission = $this->createSubmission(
            $cs,
            $form->fresh(),
            ['fld_nama' => 'Siti', 'fld_email' => 'siti@example.com'],
            $version2,
        );
        $service->syncSubmission($newSubmission);
        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertSame('Siti', $rows[2][7]);
        $this->assertSame('siti@example.com', $rows[2][8]);
        $this->assertSame('', $rows[2][9] ?? '');

        // Nilai berawalan "=" diamankan seperti export (apostrof) dan ditulis RAW.
        $formulaSubmission = $this->createSubmission(
            $cs,
            $form->fresh(),
            ['fld_nama' => '=SUM(1,2)', 'fld_email' => 'formula@example.com'],
            $version2,
        );
        $service->syncSubmission($formulaSubmission);
        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertSame("'=SUM(1,2)", $rows[3][7]);
    }

    public function test_sync_all_processes_chunks_reconciles_stale_rows_and_updates_progress(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Chunk']);
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Chunk Sheet');

        $integration = $this->activeIntegration($admin, $form->id);
        $service = app(GoogleSheetSyncService::class);
        $integration = $service->syncHeader($form, $integration);

        // Seed baris stale (submission_id tidak aktif) + kolom manual.
        $this->sheets->batchUpdateValues(self::SPREADSHEET_ID, [
            [
                'range' => "'Submission'!A2:I2",
                'values' => [['999999', 1, 'Publik', '2026-12-01 08:00:00', 1, '', '', 'Stale', 'manual stale']],
            ],
            ['range' => "'Submission'!I1", 'values' => [['Catatan Admin']]],
        ]);

        $submissions = [];

        for ($i = 1; $i <= 51; $i++) {
            $submissions[] = $this->createSubmission(
                $cs,
                $form,
                ['fld_nama' => 'Isi '.$i],
                null,
                Carbon::parse('2026-12-22T01:00:00Z')->addSeconds($i),
            );
        }

        // 1 submission terhapus tidak boleh ikut dikirim.
        $deleted = $this->createSubmission($cs, $form, ['fld_nama' => 'Terhapus']);
        $deleted->delete();

        Queue::fake();
        $service->startSyncAll($integration);
        $integration->refresh();
        $this->assertSame(FormSheetIntegration::STATUS_QUEUED, $integration->sync_status);
        $this->assertSame(51, $integration->sync_total);
        $this->assertSame(0, $integration->sync_processed);
        Queue::assertPushed(SyncFormSheetChunkJob::class, fn (SyncFormSheetChunkJob $job): bool => $job->afterId === 0);

        // Chunk pertama: 50 baris, masih ada sisa 1.
        (new SyncFormSheetChunkJob($integration->id, 0))->handle($service);
        $integration->refresh();
        $this->assertSame(FormSheetIntegration::STATUS_RUNNING, $integration->sync_status);
        $this->assertSame(50, $integration->sync_processed);
        Queue::assertPushed(SyncFormSheetChunkJob::class, fn (SyncFormSheetChunkJob $job): bool => $job->afterId === (int) $submissions[49]->id);

        // Chunk kedua: sisa 1 baris, rekonsiliasi baris stale, selesai.
        (new SyncFormSheetChunkJob($integration->id, (int) $submissions[49]->id))->handle($service);
        $integration->refresh();
        $this->assertSame(FormSheetIntegration::STATUS_COMPLETED, $integration->sync_status);
        $this->assertSame(51, $integration->sync_total);
        $this->assertSame(51, $integration->sync_processed);
        $this->assertNotNull($integration->last_synced_at);

        $rows = $this->sheets->sheetRows(self::SPREADSHEET_ID, 'Submission');
        $this->assertCount(52, $rows);
        $this->assertSame('Catatan Admin', $rows[0][8]);
        $this->assertSame('', $rows[1][8] ?? '');
        $sheetIds = array_map(static fn (array $row): string => (string) ($row[0] ?? ''), array_slice($rows, 1));
        sort($sheetIds, SORT_NUMERIC);
        $expectedIds = array_map(static fn (Submission $submission): string => (string) $submission->id, $submissions);
        sort($expectedIds, SORT_NUMERIC);
        $this->assertSame($expectedIds, $sheetIds);
        $this->assertNotContains('999999', $sheetIds);
        $this->assertNotContains((string) $deleted->id, $sheetIds);
    }

    public function test_submission_and_publish_events_dispatch_sheet_jobs_only_when_integration_active(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Event Sheet');

        // Belum ada integrasi aktif: event tidak mengirim job.
        Queue::fake();
        $submission = app(SubmissionService::class)->submit(
            $form,
            $cs,
            ['fld_nama' => 'Event'],
            (string) Str::uuid(),
        )['submission'];
        Queue::assertNotPushed(SyncFormSheetSubmissionJob::class);
        Queue::assertNotPushed(SyncFormSheetHeaderJob::class);

        $integration = $this->activeIntegration($admin, $form->id);

        // Submit final baru.
        $second = app(SubmissionService::class)->submit(
            $form,
            $cs,
            ['fld_nama' => 'Event 2'],
            (string) Str::uuid(),
        )['submission'];
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, fn (SyncFormSheetSubmissionJob $job): bool => $job->submissionId === $second->id);

        // Edit.
        app(SubmissionRevisionService::class)->update($second, $cs, ['fld_nama' => 'Event 2 Edit'], 1);
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, 2);

        // Soft delete + restore.
        $this->actingAs($admin)->delete(route('submissions.destroy', $second))->assertRedirect(route('submissions.index'));
        $second = Submission::withTrashed()->findOrFail($second->id);
        $this->actingAs($admin)->post(route('submissions.restore', $second))->assertRedirect();
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, 4);

        // Publish ulang + archive mengirim job header.
        $draft = $this->workingDraft($form);
        $draft->schema = $this->schemaWithFields([
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->textField('fld_email', 'email', ['label' => 'Email']),
        ], $this->baseSettings('Form Event Sheet'));
        $draft->save();
        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        Queue::assertPushed(SyncFormSheetHeaderJob::class, 1);

        app(FormArchiver::class)->archive($form->fresh(), $admin);
        Queue::assertPushed(SyncFormSheetHeaderJob::class, 2);
        $this->assertNotNull($integration->fresh());
    }
}
