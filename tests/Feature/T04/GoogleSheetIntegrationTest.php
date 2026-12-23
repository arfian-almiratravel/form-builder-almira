<?php

namespace Tests\Feature\T04;

use App\Jobs\SyncFormSheetChunkJob;
use App\Jobs\SyncFormSheetHeaderJob;
use App\Jobs\SyncFormSheetSubmissionJob;
use App\Mail\FormSheetSyncFailedMail;
use App\Models\File;
use App\Models\FormSheetIntegration;
use App\Models\FormSheetSyncLog;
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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeGoogleSheetsGateway;

class GoogleSheetIntegrationTest extends T04TestCase
{
    private const SPREADSHEET_ID = '1AbCdEfGhIjKlMnOpQrStUvWxYz1234567890';

    private const SPREADSHEET_ID_2 = '1ZyXwVuTsRqPoNmLkJiHgFeDcBa0987654321';

    private FakeGoogleSheetsGateway $sheets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sheets = new FakeGoogleSheetsGateway;
        $this->app->instance(GoogleSheetsGateway::class, $this->sheets);
    }

    private function createIntegration(
        User $admin,
        int $formId,
        string $name = 'Koneksi 1',
        string $sheetName = 'Submission',
        bool $isActive = true,
        string $spreadsheetId = self::SPREADSHEET_ID,
        bool $exportExisting = true,
    ): FormSheetIntegration {
        $this->sheets->seedSpreadsheet($spreadsheetId);

        return FormSheetIntegration::query()->create([
            'form_id' => $formId,
            'name' => $name,
            'spreadsheet_id' => $spreadsheetId,
            'sheet_name' => $sheetName,
            'is_active' => $isActive,
            'export_existing' => $exportExisting,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    /**
     * @return list<list<mixed>>
     */
    private function rows(string $sheetName = 'Submission', string $spreadsheetId = self::SPREADSHEET_ID): array
    {
        return $this->sheets->sheetRows($spreadsheetId, $sheetName);
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function setRows(array $rows, string $sheetName = 'Submission'): void
    {
        $this->sheets->spreadsheets[self::SPREADSHEET_ID][$sheetName]['rows'] = array_map(
            static fn (array $row): array => array_values($row),
            $rows,
        );
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $columnIndexes  zero-based
     * @return list<list<mixed>>
     */
    private function removeColumns(array $rows, array $columnIndexes): array
    {
        foreach ($rows as &$row) {
            foreach (array_reverse($columnIndexes) as $columnIndex) {
                array_splice($row, $columnIndex, 1);
            }
        }
        unset($row);

        return $rows;
    }

    public function test_admin_can_manage_multiple_connections_with_permissions_and_validation(): void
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
        $this->actingAs($cs)->post($pageUrl, [
            'name' => 'CS',
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => 'Submission',
            'is_active' => false,
            'export_existing' => false,
        ])->assertForbidden();
        $this->actingAs($cs)->postJson("{$pageUrl}/test", [
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => 'Submission',
        ])->assertForbidden();

        $this->actingAs($admin)
            ->get($pageUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/forms/google-sheet')
                ->where('form.slug', $form->slug)
                ->where('form.name', 'Form Sheet Admin')
                ->where('integrations', [])
                ->where('selectedConnectionId', null)
                ->where('logs', [])
                ->where('credentialsConfigured', true)
            );

        // Validasi nama koneksi, link/ID, dan nama tab.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => '',
                'spreadsheet_id' => 'bukan-link-valid',
                'sheet_name' => 'Bad/Name',
                'is_active' => false,
                'export_existing' => false,
            ])
            ->assertSessionHasErrors(['name', 'spreadsheet_id', 'sheet_name']);

        // Simpan nonaktif: link dinormalisasi menjadi ID, belum ada panggilan Google.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Operasional',
                'spreadsheet_id' => 'https://docs.google.com/spreadsheets/d/'.self::SPREADSHEET_ID.'/edit#gid=0',
                'sheet_name' => 'Submission',
                'is_active' => false,
                'export_existing' => false,
            ])
            ->assertSessionHasNoErrors();

        $first = FormSheetIntegration::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('Operasional', $first->name);
        $this->assertSame(self::SPREADSHEET_ID, $first->spreadsheet_id);
        $this->assertFalse($first->is_active);
        $this->assertFalse($first->export_existing);
        $this->assertSame([], $this->rows());

        // Duplikat spreadsheet + tab pada form yang sama ditolak.
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Duplikat',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => false,
                'export_existing' => false,
            ])
            ->assertSessionHasErrors('spreadsheet_id');
        $this->assertSame(1, FormSheetIntegration::query()->where('form_id', $form->id)->count());

        // Test koneksi membuat tab + header bila belum ada.
        $this->actingAs($admin)
            ->postJson("{$pageUrl}/test", [
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
            ])
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.spreadsheet_id', self::SPREADSHEET_ID);

        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at',
            'Nama', 'Telepon',
        ], $this->rows()[0] ?? []);

        // Tambah koneksi kedua aktif + backfill otomatis.
        Queue::fake();
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Kedua',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission 2',
                'is_active' => true,
                'export_existing' => true,
            ])
            ->assertSessionHasNoErrors();

        $second = FormSheetIntegration::query()
            ->where('form_id', $form->id)
            ->where('name', 'Kedua')
            ->firstOrFail();
        $this->assertTrue($second->is_active);
        $this->assertSame(FormSheetIntegration::STATUS_QUEUED, $second->sync_status);
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at',
            'Nama', 'Telepon',
        ], $this->rows('Submission 2')[0] ?? []);
        Queue::assertPushed(SyncFormSheetChunkJob::class, fn (SyncFormSheetChunkJob $job): bool => $job->integrationId === $second->id && $job->afterId === 0);

        // CS ditolak dari route koneksi yang sudah ada.
        $this->actingAs($cs)->put("{$pageUrl}/{$first->id}", [
            'name' => 'CS',
            'spreadsheet_id' => self::SPREADSHEET_ID,
            'sheet_name' => 'Submission',
            'is_active' => false,
            'export_existing' => false,
        ])->assertForbidden();
        $this->actingAs($cs)->delete("{$pageUrl}/{$first->id}")->assertForbidden();
        $this->actingAs($cs)->post("{$pageUrl}/{$first->id}/sync")->assertForbidden();

        // Aktivasi koneksi pertama: test koneksi + sync header + backfill.
        Queue::fake();
        $this->actingAs($admin)
            ->from($pageUrl)
            ->put("{$pageUrl}/{$first->id}", [
                'name' => 'Operasional',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => true,
                'export_existing' => true,
            ])
            ->assertSessionHasNoErrors();

        $first->refresh();
        $this->assertTrue($first->is_active);
        $this->assertSame(9, $first->app_columns_count);
        $this->assertSame(FormSheetIntegration::STATUS_QUEUED, $first->sync_status);
        Queue::assertPushed(SyncFormSheetChunkJob::class, fn (SyncFormSheetChunkJob $job): bool => $job->integrationId === $first->id);

        // Kegagalan Google saat aktivasi tidak mengaktifkan koneksi.
        $this->sheets->exception = new GoogleSheetsException('Akses ke spreadsheet ditolak.');
        $this->actingAs($admin)
            ->from($pageUrl)
            ->put("{$pageUrl}/{$first->id}", [
                'name' => 'Operasional',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => true,
                'export_existing' => true,
            ])
            ->assertSessionHasErrors('spreadsheet_id');
        $this->sheets->exception = null;

        // Sync manual per koneksi.
        $first->forceFill([
            'sync_status' => FormSheetIntegration::STATUS_COMPLETED,
            'sync_finished_at' => Carbon::now('UTC'),
        ])->save();
        Queue::fake();
        $this->actingAs($admin)
            ->from($pageUrl)
            ->post("{$pageUrl}/{$first->id}/sync")
            ->assertRedirect($pageUrl)
            ->assertSessionHas('success', 'Sinkronisasi semua submission dijadwalkan.');
        Queue::assertPushed(SyncFormSheetChunkJob::class, fn (SyncFormSheetChunkJob $job): bool => $job->integrationId === $first->id);

        // Hapus koneksi kedua; spreadsheet tetap ada dan koneksi pertama tetap.
        $this->actingAs($admin)
            ->delete("{$pageUrl}/{$second->id}")
            ->assertRedirect($pageUrl)
            ->assertSessionHas('success', 'Koneksi Google Sheets dihapus. Spreadsheet tidak ikut terhapus.');
        $this->assertDatabaseMissing('form_sheet_integrations', ['id' => $second->id]);
        $this->assertDatabaseHas('form_sheet_integrations', ['id' => $first->id]);
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at',
            'Nama', 'Telepon',
        ], $this->rows('Submission 2')[0] ?? []);
    }

    public function test_flexible_column_mapping_moves_deletes_and_appends_without_breaking_sync(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Sync']);

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => false]),
        ], 'Form Siklus Sheet');

        $integration = $this->createIntegration($admin, $form->id);
        $service = app(GoogleSheetSyncService::class);
        $integration = $service->syncHeader($form, $integration);

        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at', 'Nama',
        ], $this->rows()[0]);

        $submission = $this->createSubmission(
            $cs,
            $form,
            ['fld_nama' => 'Budi'],
            null,
            Carbon::parse('2026-12-22T01:00:00Z'),
        );

        $service->syncSubmissionForIntegration($integration->id, $submission->id);
        $rows = $this->rows();
        $this->assertCount(2, $rows);
        $this->assertSame((string) $submission->id, (string) $rows[1][0]);
        $this->assertSame('CS Sync', $rows[1][2]);
        $this->assertSame('Budi', $rows[1][7]);

        $log = FormSheetSyncLog::query()->firstOrFail();
        $this->assertSame(FormSheetSyncLog::STATUS_DELIVERED, $log->status);
        $this->assertSame(1, $log->attempts);

        // Admin menambahkan kolom manual di kanan kolom aplikasi + catatan di baris submission.
        $this->sheets->batchUpdateValues(self::SPREADSHEET_ID, [
            ['range' => "'Submission'!I1:I2", 'values' => [['Catatan Admin'], ['manual note']]],
        ]);

        // Pindahkan kolom: tukar C (pengisi) dan H (Nama).
        $rows = $this->rows();

        foreach ($rows as &$row) {
            $row = array_pad($row, 9, '');
            [$row[2], $row[7]] = [$row[7], $row[2]];
        }
        unset($row);
        $this->setRows($rows);

        $this->assertSame('Nama', $this->rows()[0][2]);
        $this->assertSame('pengisi', $this->rows()[0][7]);

        // Edit lewat service -> job sync berjalan sinkron dan menulis ke kolom yang dipindah.
        app(SubmissionRevisionService::class)->update(
            $submission,
            $cs,
            ['fld_nama' => 'Budi Edit'],
            1,
            'Koreksi data',
        );

        $rows = $this->rows();
        $this->assertCount(2, $rows);
        $this->assertSame('Budi Edit', $rows[1][2]);
        $this->assertSame('CS Sync', $rows[1][7]);
        $this->assertSame('manual note', $rows[1][8]);
        $this->assertSame(2, $rows[1][4]);
        $log->refresh();
        $this->assertSame(2, $log->attempts);
        $this->assertSame(FormSheetSyncLog::STATUS_DELIVERED, $log->status);

        // Publish versi baru: Nama diganti label menjadi "Nama Lengkap" + field Email baru.
        $draft = $this->workingDraft($form);
        $draft->schema = $this->schemaWithFields([
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Lengkap', 'required' => false]),
            $this->textField('fld_email', 'email', ['label' => 'Email']),
        ], $this->baseSettings('Form Siklus Sheet'));
        $draft->save();

        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        $form->refresh();

        $rows = $this->rows();
        $this->assertSame('Nama Lengkap', $rows[0][2]);
        $this->assertSame('Email', $rows[0][9]);
        $this->assertSame('Catatan Admin', $rows[0][8]);
        $this->assertSame('manual note', $rows[1][8]);
        $this->assertSame('', $rows[1][9] ?? '');

        $integration->refresh();
        $this->assertSame(9, $integration->app_columns_count);

        // Submission baru versi v2 -> Nama Lengkap di C, Email di J, kolom manual di I tidak disentuh.
        $version2 = $this->publishedVersion($form->fresh());
        $newSubmission = $this->createSubmission(
            $cs,
            $form->fresh(),
            ['fld_nama' => 'Siti', 'fld_email' => 'siti@example.com'],
            $version2,
        );
        $service->syncSubmissionForIntegration($integration->id, $newSubmission->id);
        $rows = $this->rows();
        $this->assertSame('Siti', $rows[2][2]);
        $this->assertSame('', $rows[2][8] ?? '');
        $this->assertSame('siti@example.com', $rows[2][9]);

        // Catatan manual pada baris Siti (kolom I) harus bertahan saat kolom aplikasi berubah.
        $this->sheets->batchUpdateValues(self::SPREADSHEET_ID, [
            ['range' => "'Submission'!I3", 'values' => [['manual siti']]],
        ]);

        // Nilai berawalan "=" diamankan seperti export (apostrof) dan ditulis RAW.
        $formulaSubmission = $this->createSubmission(
            $cs,
            $form->fresh(),
            ['fld_nama' => '=SUM(1,2)', 'fld_email' => 'formula@example.com'],
            $version2,
        );
        $service->syncSubmissionForIntegration($integration->id, $formulaSubmission->id);
        $rows = $this->rows();
        $this->assertSame("'=SUM(1,2)", $rows[3][2]);

        // Soft delete -> baris dihapus dan log menjadi deleted; restore -> baris kembali delivered.
        $this->actingAs($admin)
            ->delete(route('submissions.destroy', $submission))
            ->assertRedirect(route('submissions.index'));
        $rows = $this->rows();
        $this->assertCount(3, $rows);
        $this->assertSame(FormSheetSyncLog::STATUS_DELETED, $log->fresh()->status);

        $submission = Submission::withTrashed()->findOrFail($submission->id);
        $this->actingAs($admin)
            ->post(route('submissions.restore', $submission))
            ->assertRedirect();
        $rows = $this->rows();
        $this->assertCount(4, $rows);
        $this->assertSame(FormSheetSyncLog::STATUS_DELIVERED, $log->fresh()->status);
        $restoredRow = collect($rows)->first(fn (array $row): bool => (string) ($row[0] ?? '') === (string) $submission->id);
        $this->assertNotNull($restoredRow);
        $this->assertSame('Budi Edit', $restoredRow[2]);
        $this->assertSame('', $restoredRow[8] ?? '');

        // Hapus kolom "Nama Lengkap" (C) -> sync tetap jalan, kolom yang dihapus tidak ditulis ulang.
        $this->setRows($this->removeColumns($this->rows(), [2]));
        $this->assertSame('submitted_at', $this->rows()[0][2]);
        $this->assertArrayNotHasKey('Nama Lengkap', array_flip($this->rows()[0]));

        app(SubmissionRevisionService::class)->update(
            $newSubmission,
            $cs,
            ['fld_nama' => 'Siti Edit', 'fld_email' => 'siti.edit@example.com'],
            1,
            'Edit setelah kolom dihapus',
        );

        $rows = $this->rows();
        $sitiRow = collect($rows)->first(fn (array $row): bool => (string) ($row[0] ?? '') === (string) $newSubmission->id);
        $this->assertNotNull($sitiRow);
        $this->assertSame('siti.edit@example.com', $sitiRow[8]);
        $this->assertSame('manual siti', $sitiRow[7]);
        $budiRow = collect($rows)->first(fn (array $row): bool => (string) ($row[0] ?? '') === (string) $submission->id);
        $this->assertNotNull($budiRow);
        $this->assertSame('', $budiRow[7] ?? '');

        // Menghapus kolom submission_id ditolak dengan pesan jelas.
        $this->setRows($this->removeColumns($this->rows(), [0]));

        try {
            $service->syncHeader($form->fresh(), $integration->fresh());
            $this->fail('Sync header seharusnya menolak tab tanpa kolom submission_id.');
        } catch (GoogleSheetsException $exception) {
            $this->assertStringContainsString('submission_id', $exception->getMessage());
        }
    }

    public function test_sync_all_processes_chunks_logs_reconciles_stale_rows_and_updates_progress(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Chunk']);
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Chunk Sheet');

        $integration = $this->createIntegration($admin, $form->id);
        $service = app(GoogleSheetSyncService::class);
        $integration = $service->syncHeader($form, $integration);

        // Seed baris stale (submission_id tidak dikenal) + kolom manual.
        $this->sheets->batchUpdateValues(self::SPREADSHEET_ID, [
            [
                'range' => "'Submission'!A2:I2",
                'values' => [['999999', 1, 'Publik', '2026-12-01 08:00:00', 1, '', '', 'Stale', 'manual stale']],
            ],
            ['range' => "'Submission'!I1", 'values' => [['Catatan Admin']]],
        ]);

        // Submission terhapus yang masih punya baris + log delivered.
        $deleted = $this->createSubmission($cs, $form, ['fld_nama' => 'Terhapus']);
        $service->syncSubmissionForIntegration($integration->id, $deleted->id);
        $deleted->delete();
        $deletedLog = FormSheetSyncLog::query()
            ->where('form_sheet_integration_id', $integration->id)
            ->where('submission_id', $deleted->id)
            ->firstOrFail();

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
        $this->assertSame(50, FormSheetSyncLog::query()
            ->where('form_sheet_integration_id', $integration->id)
            ->whereIn('submission_id', array_map(static fn (Submission $s): int => $s->id, array_slice($submissions, 0, 50)))
            ->where('status', FormSheetSyncLog::STATUS_DELIVERED)
            ->count());

        // Chunk kedua: sisa 1 baris, rekonsiliasi baris stale, selesai.
        (new SyncFormSheetChunkJob($integration->id, (int) $submissions[49]->id))->handle($service);
        $integration->refresh();
        $this->assertSame(FormSheetIntegration::STATUS_COMPLETED, $integration->sync_status);
        $this->assertSame(51, $integration->sync_total);
        $this->assertSame(51, $integration->sync_processed);
        $this->assertNotNull($integration->last_synced_at);

        $rows = $this->rows();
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
        $this->assertSame(FormSheetSyncLog::STATUS_DELETED, $deletedLog->fresh()->status);

        $this->assertSame(51, FormSheetSyncLog::query()
            ->where('form_sheet_integration_id', $integration->id)
            ->whereIn('submission_id', array_map(static fn (Submission $s): int => $s->id, $submissions))
            ->where('status', FormSheetSyncLog::STATUS_DELIVERED)
            ->count());
    }

    public function test_activation_backfill_respects_export_existing_toggle(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Backfill Sheet');
        $this->sheets->seedSpreadsheet(self::SPREADSHEET_ID);

        $pageUrl = "/admin/forms/{$form->slug}/integrations/google-sheets";
        Queue::fake();

        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Dengan Backfill',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission',
                'is_active' => true,
                'export_existing' => true,
            ])
            ->assertSessionHasNoErrors();

        $withBackfill = FormSheetIntegration::query()->where('name', 'Dengan Backfill')->firstOrFail();
        $this->assertSame(FormSheetIntegration::STATUS_QUEUED, $withBackfill->sync_status);
        Queue::assertPushed(SyncFormSheetChunkJob::class, fn (SyncFormSheetChunkJob $job): bool => $job->integrationId === $withBackfill->id);

        Queue::fake();

        $this->actingAs($admin)
            ->from($pageUrl)
            ->post($pageUrl, [
                'name' => 'Tanpa Backfill',
                'spreadsheet_id' => self::SPREADSHEET_ID,
                'sheet_name' => 'Submission 2',
                'is_active' => true,
                'export_existing' => false,
            ])
            ->assertSessionHasNoErrors();

        $withoutBackfill = FormSheetIntegration::query()->where('name', 'Tanpa Backfill')->firstOrFail();
        $this->assertTrue($withoutBackfill->is_active);
        $this->assertSame(FormSheetIntegration::STATUS_IDLE, $withoutBackfill->sync_status);
        Queue::assertNotPushed(SyncFormSheetChunkJob::class);
    }

    public function test_failure_records_log_sends_first_failure_email_and_resend_works(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin-sheet@example.com']);
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Email Sheet');

        $integration = $this->createIntegration($admin, $form->id);
        $service = app(GoogleSheetSyncService::class);
        $integration = $service->syncHeader($form, $integration);

        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Awal']);
        $service->syncSubmissionForIntegration($integration->id, $submission->id);
        $log = FormSheetSyncLog::query()->firstOrFail();
        $this->assertSame(FormSheetSyncLog::STATUS_DELIVERED, $log->status);

        Mail::fake();
        $this->sheets->exception = new GoogleSheetsException('Akses ke spreadsheet ditolak.');

        try {
            (new SyncFormSheetSubmissionJob($integration->id, $submission->id))->handle($service);
            $this->fail('Job seharusnya melempar exception agar di-retry.');
        } catch (GoogleSheetsException) {
            // expected
        }

        $log->refresh();
        $this->assertSame(FormSheetSyncLog::STATUS_FAILED, $log->status);
        $this->assertSame(2, $log->attempts);
        $this->assertSame('Akses ke spreadsheet ditolak.', $log->last_error);
        $this->assertNotNull($integration->fresh()->last_error);
        Mail::assertQueued(FormSheetSyncFailedMail::class, 1);
        Mail::assertQueued(FormSheetSyncFailedMail::class, fn (FormSheetSyncFailedMail $mail): bool => $mail->hasTo('admin-sheet@example.com'));

        // Kegagalan berikutnya saat masih gagal tidak mengirim email baru.
        try {
            (new SyncFormSheetSubmissionJob($integration->id, $submission->id))->handle($service);
            $this->fail('Job seharusnya melempar exception agar di-retry.');
        } catch (GoogleSheetsException) {
            // expected
        }

        $this->assertSame(3, $log->fresh()->attempts);
        Mail::assertQueued(FormSheetSyncFailedMail::class, 1);

        // Resend setelah masalah diperbaiki -> log delivered, error dibersihkan.
        $this->sheets->exception = null;
        $this->actingAs($admin)
            ->post("/admin/forms/{$form->slug}/integrations/google-sheets/{$integration->id}/logs/{$log->id}/resend")
            ->assertRedirect();
        $log->refresh();
        $this->assertSame(FormSheetSyncLog::STATUS_DELIVERED, $log->status);
        $this->assertSame(4, $log->attempts);
        $this->assertNull($log->last_error);
        $this->assertNull($integration->fresh()->last_error);

        // Gagal lagi setelah sukses -> email pertama untuk siklus kegagalan baru dikirim lagi.
        $this->sheets->exception = new GoogleSheetsException('Spreadsheet tidak ditemukan. Periksa link/ID spreadsheet.');

        try {
            (new SyncFormSheetSubmissionJob($integration->id, $submission->id))->handle($service);
            $this->fail('Job seharusnya melempar exception agar di-retry.');
        } catch (GoogleSheetsException) {
            // expected
        }

        $this->assertSame(FormSheetSyncLog::STATUS_FAILED, $log->fresh()->status);
        Mail::assertQueued(FormSheetSyncFailedMail::class, 2);
    }

    public function test_file_upload_cells_render_clickable_filenames_to_file_urls(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS File']);
        $form = $this->publishFields($admin, [
            $this->fileField('fld_foto', 'foto', [
                'label' => 'Foto Kartu Keluarga',
                'maxFiles' => 3,
            ]),
        ], 'Form File Sheet');

        $integration = $this->createIntegration($admin, $form->id);
        $service = app(GoogleSheetSyncService::class);
        $integration = $service->syncHeader($form, $integration);

        $version = $this->publishedVersion($form);
        $fileA = File::query()->create([
            'form_version_id' => $version->id,
            'field_id' => 'fld_foto',
            'uploaded_by' => $cs->id,
            'original_name' => 'ebook.jpg',
            'disk' => 'local',
            'path' => 'files/ebook.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 100,
        ]);
        $fileB = File::query()->create([
            'form_version_id' => $version->id,
            'field_id' => 'fld_foto',
            'uploaded_by' => $cs->id,
            'original_name' => 'foto.png',
            'disk' => 'local',
            'path' => 'files/foto.png',
            'mime_type' => 'image/png',
            'size_bytes' => 200,
        ]);

        $submission = $this->createSubmission(
            $cs,
            $form,
            ['fld_foto' => [(string) $fileA->id, (string) $fileB->id]],
            $version,
        );
        $fileA->update(['submission_id' => $submission->id]);
        $fileB->update(['submission_id' => $submission->id]);

        $service->syncSubmissionForIntegration($integration->id, $submission->id);

        $rows = $this->rows();
        $this->assertSame('ebook.jpg; foto.png', $rows[1][7]);
        $this->assertCount(1, $this->sheets->cellLinks);

        $link = $this->sheets->cellLinks[0];
        $this->assertSame(self::SPREADSHEET_ID, $link['spreadsheet_id']);
        $this->assertSame(2, $link['row']);
        $this->assertSame(8, $link['column']);
        $this->assertSame('ebook.jpg; foto.png', $link['text']);
        $this->assertSame([
            ['start' => 0, 'uri' => route('files.show', ['file' => $fileA->id])],
            ['start' => 9, 'uri' => null],
            ['start' => 11, 'uri' => route('files.show', ['file' => $fileB->id])],
        ], $link['runs']);
    }

    public function test_submission_and_publish_events_dispatch_jobs_for_all_active_connections(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Event Sheet');

        // Belum ada integrasi aktif: event tidak mengirim job.
        Queue::fake();
        app(SubmissionService::class)->submit(
            $form,
            $cs,
            ['fld_nama' => 'Event'],
            (string) Str::uuid(),
        );
        Queue::assertNotPushed(SyncFormSheetSubmissionJob::class);
        Queue::assertNotPushed(SyncFormSheetHeaderJob::class);

        $first = $this->createIntegration($admin, $form->id, 'Koneksi 1', 'Submission');
        $second = $this->createIntegration($admin, $form->id, 'Koneksi 2', 'Submission 2');
        $this->createIntegration($admin, $form->id, 'Nonaktif', 'Submission 3', false);

        // Submit final baru -> 2 job (satu per koneksi aktif) + log pending.
        $secondSubmission = app(SubmissionService::class)->submit(
            $form,
            $cs,
            ['fld_nama' => 'Event 2'],
            (string) Str::uuid(),
        )['submission'];
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, 2);
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, fn (SyncFormSheetSubmissionJob $job): bool => $job->integrationId === $first->id && $job->submissionId === $secondSubmission->id);
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, fn (SyncFormSheetSubmissionJob $job): bool => $job->integrationId === $second->id && $job->submissionId === $secondSubmission->id);
        $this->assertSame(2, FormSheetSyncLog::query()->where('submission_id', $secondSubmission->id)->where('status', FormSheetSyncLog::STATUS_PENDING)->count());

        // Edit.
        app(SubmissionRevisionService::class)->update($secondSubmission, $cs, ['fld_nama' => 'Event 2 Edit'], 1);
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, 4);

        // Soft delete + restore.
        $this->actingAs($admin)->delete(route('submissions.destroy', $secondSubmission))->assertRedirect(route('submissions.index'));
        $secondSubmission = Submission::withTrashed()->findOrFail($secondSubmission->id);
        $this->actingAs($admin)->post(route('submissions.restore', $secondSubmission))->assertRedirect();
        Queue::assertPushed(SyncFormSheetSubmissionJob::class, 8);

        // Publish ulang + archive mengirim job header ke semua koneksi aktif.
        $draft = $this->workingDraft($form);
        $draft->schema = $this->schemaWithFields([
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->textField('fld_email', 'email', ['label' => 'Email']),
        ], $this->baseSettings('Form Event Sheet'));
        $draft->save();
        app(FormPublisher::class)->publish($form, $draft->id, $admin);
        Queue::assertPushed(SyncFormSheetHeaderJob::class, 2);

        app(FormArchiver::class)->archive($form->fresh(), $admin);
        Queue::assertPushed(SyncFormSheetHeaderJob::class, 4);
        $this->assertNotNull($first->fresh());
        $this->assertNotNull($second->fresh());
    }
}
