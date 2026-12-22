<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class SubmissionExportTest extends T04TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function exportFields(): array
    {
        return [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->selectField('fld_paket', 'paket', [
                'label' => 'Paket',
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler'],
                    ['value' => 'premium', 'label' => 'Premium'],
                ],
            ]),
            $this->regionField('fld_provinsi', 'provinsi', 'province', null, ['label' => 'Provinsi']),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'Berkas', 'maxFiles' => 3]),
            $this->dateField('fld_tanggal', 'tanggal', ['label' => 'Tanggal']),
            $this->numberField('fld_umur', 'umur', ['label' => 'Umur']),
            $this->currencyField('fld_biaya', 'biaya', ['label' => 'Biaya']),
            [
                'id' => 'fld_langkah',
                'type' => 'stepper',
                'key' => 'langkah',
                'label' => 'Langkah',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 6,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_heading',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul',
            ],
        ];
    }

    private function loadXlsx(TestResponse $response): Spreadsheet
    {
        $content = $response->baseResponse->getContent();
        $this->assertIsString($content);
        $this->assertNotSame('', $content);

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');

        if ($tmp === false) {
            $this->fail('Tidak dapat membuat file sementara.');
        }

        try {
            file_put_contents($tmp, $content);

            return IOFactory::load($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * @return array{headers: list<string>, rows: list<array<string, mixed>>}
     */
    private function sheetRows(Spreadsheet $spreadsheet): array
    {
        $sheet = $spreadsheet->getActiveSheet();
        $highestColumnIndex = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        $highestRow = $sheet->getHighestRow();

        $headers = [];

        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $headers[] = (string) $sheet->getCell(Coordinate::stringFromColumnIndex($col).'1')->getValue();
        }

        $rows = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $assoc = [];

            for ($col = 1; $col <= $highestColumnIndex; $col++) {
                $assoc[$headers[$col - 1]] = $sheet->getCell(Coordinate::stringFromColumnIndex($col).$row)->getValue();
            }

            $rows[] = $assoc;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * @return array{headers: list<string>, rows: list<list<string|null>>}
     */
    private function parseCsv(string $content): array
    {
        $stream = fopen('php://temp', 'r+');
        $this->assertNotFalse($stream);
        fwrite($stream, $content);
        rewind($stream);

        $parsed = [];

        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $parsed[] = $row;
        }

        fclose($stream);

        $headers = array_shift($parsed) ?? [];

        return ['headers' => $headers, 'rows' => $parsed];
    }

    public function test_export_requires_form_id_and_valid_format(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Wajib');

        $this->actingAs($cs)
            ->getJson(route('submissions.export'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('form_id');

        $this->actingAs($cs)
            ->getJson(route('submissions.export', ['form_id' => $form->id, 'format' => 'pdf']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('format');

        $this->actingAs($cs)
            ->getJson(route('submissions.export', ['form_id' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('form_id');

        $this->actingAs($cs)
            ->from(route('submissions.index'))
            ->get(route('submissions.export'))
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHasErrors('form_id')
            ->assertSessionHas('error', 'Form wajib dipilih untuk export.');

        $this->actingAs($cs)
            ->from(route('submissions.index'))
            ->get(route('submissions.export', ['form_id' => $form->id, 'format' => 'pdf']))
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHasErrors('format')
            ->assertSessionHas('error', 'Format export harus xlsx atau csv.');

        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_exported')->count());
    }

    public function test_xlsx_export_includes_metadata_formatted_values_currency_format_and_all_filtered_rows(): void
    {
        $this->seedRegionFixtures();

        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Export']);
        $form = $this->publishFields($admin, $this->exportFields(), 'Form Export');
        $version = $this->publishedVersion($form);
        $fileA = $this->createStoredFile($version, 'fld_berkas', $cs, 'ktp.pdf', 'application/pdf', 100);
        $fileB = $this->createStoredFile($version, 'fld_berkas', $cs, 'foto.png', 'image/png', 200);

        $detailed = $this->createSubmission(
            $cs,
            $form,
            [
                'fld_nama' => 'Budi Santoso',
                'fld_paket' => 'premium',
                'fld_provinsi' => '31',
                'fld_berkas' => [(string) $fileA->id, (string) $fileB->id],
                'fld_tanggal' => '2025-03-04',
                'fld_umur' => 42,
                'fld_biaya' => 1_250_000,
                'fld_langkah' => 3,
            ],
            $version,
            Carbon::parse('2026-12-18T01:02:03Z'),
        );
        $fileA->update(['submission_id' => $detailed->id]);
        $fileB->update(['submission_id' => $detailed->id]);

        // More rows than the index page size (20): all must be exported.
        for ($i = 0; $i < 20; $i++) {
            $this->createSubmission(
                $cs,
                $form,
                [
                    'fld_nama' => 'Peserta '.$i,
                    'fld_paket' => null,
                    'fld_provinsi' => null,
                    'fld_berkas' => [],
                    'fld_tanggal' => null,
                    'fld_umur' => null,
                    'fld_biaya' => null,
                    'fld_langkah' => null,
                ],
                $version,
                Carbon::parse('2026-12-17T01:00:00Z')->addMinutes($i),
            );
        }

        Mail::fake();

        $response = $this->actingAs($cs)->get(route('submissions.export', ['form_id' => $form->id]));
        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type'),
        );
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression(
            '/attachment; filename="submissions-form-'.$form->id.'-\d{8}-\d{6}\.xlsx"/',
            $disposition,
        );

        $spreadsheet = $this->loadXlsx($response);
        $sheet = $spreadsheet->getActiveSheet();
        $parsed = $this->sheetRows($spreadsheet);

        $expectedHeaders = [
            'submission_id',
            'form_version_no',
            'pengisi',
            'kontak_pengisi',
            'submitted_at',
            'current_revision_no',
            'last_edited_by',
            'last_edited_at',
            'Nama',
            'Paket',
            'Provinsi',
            'Berkas',
            'Tanggal',
            'Umur',
            'Biaya',
            'Langkah',
        ];
        $this->assertSame($expectedHeaders, $parsed['headers']);
        $this->assertCount(21, $parsed['rows']);

        $bySubmissionId = [];

        foreach ($parsed['rows'] as $row) {
            $bySubmissionId[(int) $row['submission_id']] = $row;
        }

        $row = $bySubmissionId[$detailed->id];
        $this->assertSame(1, $row['form_version_no']);
        $this->assertSame('CS Export', $row['pengisi']);
        $this->assertSame('', $row['kontak_pengisi'] ?? '');
        $this->assertSame('2026-12-18 08:02:03', $row['submitted_at']);
        $this->assertSame(1, $row['current_revision_no']);
        $this->assertSame('', $row['last_edited_by'] ?? '');
        $this->assertSame('', $row['last_edited_at'] ?? '');
        $this->assertSame('Budi Santoso', $row['Nama']);
        $this->assertSame('Premium', $row['Paket']);
        $this->assertSame('Daerah Khusus Ibukota Jakarta', $row['Provinsi']);
        $this->assertSame('ktp.pdf; foto.png', $row['Berkas']);
        $this->assertSame('2025-03-04', $row['Tanggal']);
        $this->assertSame(42, $row['Umur']);
        $this->assertSame(1_250_000, $row['Biaya']);
        $this->assertSame(3, $row['Langkah']);

        // Currency cell is numeric with Rp #,##0 format.
        $biayaColumn = array_search('Biaya', $parsed['headers'], true);
        $this->assertIsInt($biayaColumn);
        $detailedRowNumber = null;

        for ($r = 2; $r <= $sheet->getHighestRow(); $r++) {
            if ((int) $sheet->getCell('A'.$r)->getValue() === $detailed->id) {
                $detailedRowNumber = $r;
                break;
            }
        }

        $this->assertNotNull($detailedRowNumber);
        $currencyCoordinate = Coordinate::stringFromColumnIndex($biayaColumn + 1).$detailedRowNumber;
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell($currencyCoordinate)->getDataType());
        $this->assertSame(
            'Rp #,##0',
            $sheet->getStyle($currencyCoordinate)->getNumberFormat()->getFormatCode(),
        );

        $ids = array_map(static fn (array $row): int => (int) $row['submission_id'], $parsed['rows']);
        sort($ids);

        $this->assertCount(21, array_unique($ids));
        $this->assertContains($detailed->id, $ids);

        $log = ActivityLog::query()->where('action', 'submission_exported')->firstOrFail();
        $this->assertSame($cs->id, $log->user_id);
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'format' => 'xlsx',
            'exported_rows' => 21,
            'filters_count' => 1,
        ], $log->metadata ?? []);
        $this->assertStringNotContainsString('Budi Santoso', json_encode($log->metadata));
        $this->assertStringNotContainsString('ktp.pdf', json_encode($log->metadata));
        $this->assertStringNotContainsString($cs->email, json_encode($log->metadata));

        // CSV export uses the same values; currency is a plain integer without separators.
        $csvResponse = $this->actingAs($cs)->get(route('submissions.export', [
            'form_id' => $form->id,
            'format' => 'csv',
        ]));
        $csvContent = $csvResponse->streamedContent();
        $this->assertIsString($csvContent);
        $csvParsed = $this->parseCsv($csvContent);
        $this->assertSame($expectedHeaders, $csvParsed['headers']);

        $csvById = [];

        foreach ($csvParsed['rows'] as $csvRow) {
            $csvById[(int) $csvRow[0]] = $csvRow;
        }

        $csvDetailed = $csvById[$detailed->id];
        $this->assertSame('1250000', $csvDetailed[$biayaColumn]);
        $this->assertSame('Premium', $csvDetailed[9]);
        $this->assertSame('Daerah Khusus Ibukota Jakarta', $csvDetailed[10]);
        $this->assertSame('ktp.pdf; foto.png', $csvDetailed[11]);

        Mail::assertNothingQueued();
    }

    public function test_csv_export_is_utf8_rfc4180_and_respects_same_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create(['name' => 'CS A']);
        $csB = User::factory()->create(['name' => 'CS B']);
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form CSV');

        $this->createSubmission($csA, $form, ['fld_nama' => 'José, "Spesial"'], null, Carbon::parse('2026-12-16T17:00:00Z'));
        $this->createSubmission($csA, $form, ['fld_nama' => "Baris\nBaru"], null, Carbon::parse('2026-12-18T10:00:00Z'));
        $this->createSubmission($csA, $form, ['fld_nama' => 'Tanggal Lain'], null, Carbon::parse('2026-12-20T10:00:00Z'));
        $this->createSubmission($csB, $form, ['fld_nama' => 'CS B'], null, Carbon::parse('2026-12-18T10:00:00Z'));
        $deleted = $this->createSubmission($csA, $form, ['fld_nama' => 'Terhapus'], null, Carbon::parse('2026-12-18T11:00:00Z'));
        $deleted->delete();

        $response = $this->actingAs($csA)->get(route('submissions.export', [
            'form_id' => $form->id,
            'created_by' => $csA->id,
            'date_from' => '2026-12-18',
            'date_to' => '2026-12-18',
            'format' => 'csv',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression(
            '/attachment; filename="?submissions-form-'.$form->id.'-\d{8}-\d{6}\.csv"?/',
            (string) $response->headers->get('Content-Disposition'),
        );

        $content = $response->streamedContent();
        $this->assertIsString($content);
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'));

        $parsed = $this->parseCsv($content);
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'kontak_pengisi', 'submitted_at', 'current_revision_no',
            'last_edited_by', 'last_edited_at', 'Nama',
        ], $parsed['headers']);
        // Only csA, Jakarta date 2026-12-18, not deleted.
        $this->assertCount(1, $parsed['rows']);
        $this->assertSame("Baris\nBaru", $parsed['rows'][0][8]);

        // Without filters (other than form_id), active csA + csB rows are exported.
        $allResponse = $this->actingAs($csA)->get(route('submissions.export', [
            'form_id' => $form->id,
            'format' => 'csv',
        ]));
        $allContent = $allResponse->streamedContent();
        $this->assertIsString($allContent);
        $allParsed = $this->parseCsv($allContent);
        $this->assertCount(4, $allParsed['rows']);

        $names = array_map(static fn (array $row): string => (string) $row[8], $allParsed['rows']);
        $this->assertContains('José, "Spesial"', $names);

        // Admin can export trashed rows with trashed=only.
        $trashResponse = $this->actingAs($admin)->get(route('submissions.export', [
            'form_id' => $form->id,
            'trashed' => 'only',
            'format' => 'csv',
        ]));
        $trashContent = $trashResponse->streamedContent();
        $this->assertIsString($trashContent);
        $trashParsed = $this->parseCsv($trashContent);
        $this->assertCount(1, $trashParsed['rows']);
        $this->assertSame('Terhapus', $trashParsed['rows'][0][8]);

        $log = ActivityLog::query()->where('action', 'submission_exported')->orderBy('id')->firstOrFail();
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'format' => 'csv',
            'exported_rows' => 1,
            'filters_count' => 4,
        ], $log->metadata ?? []);
    }

    public function test_formula_injection_is_escaped_in_xlsx_and_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_teks', 'teks', ['label' => 'Teks', 'required' => true]),
        ], 'Form Injection');

        $values = [
            '=1+1',
            '+SUM(A1:A2)',
            '-2+3',
            '@cmd',
            'Normal',
        ];
        $submissionByValue = [];

        foreach ($values as $index => $value) {
            $submissionByValue[$value] = $this->createSubmission(
                $cs,
                $form,
                ['fld_teks' => $value],
                null,
                Carbon::parse('2026-12-17T01:00:00Z')->addMinutes($index),
            );
        }

        $xlsxResponse = $this->actingAs($cs)->get(route('submissions.export', ['form_id' => $form->id]));
        $spreadsheet = $this->loadXlsx($xlsxResponse);
        $sheet = $spreadsheet->getActiveSheet();
        $parsed = $this->sheetRows($spreadsheet);
        $teksColumn = array_search('Teks', $parsed['headers'], true);
        $idColumn = array_search('submission_id', $parsed['headers'], true);
        $this->assertIsInt($teksColumn);
        $this->assertIsInt($idColumn);

        foreach ($submissionByValue as $raw => $submission) {
            $rowNumber = null;

            for ($r = 2; $r <= $sheet->getHighestRow(); $r++) {
                if ((int) $sheet->getCell(Coordinate::stringFromColumnIndex($idColumn + 1).$r)->getValue() === $submission->id) {
                    $rowNumber = $r;
                    break;
                }
            }

            $this->assertNotNull($rowNumber);
            $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($teksColumn + 1).$rowNumber);
            $expected = in_array($raw, ['=1+1', '+SUM(A1:A2)', '-2+3', '@cmd'], true) ? "'".$raw : $raw;

            $this->assertSame($expected, $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        }

        $csvResponse = $this->actingAs($cs)->get(route('submissions.export', [
            'form_id' => $form->id,
            'format' => 'csv',
        ]));
        $content = $csvResponse->streamedContent();
        $this->assertIsString($content);
        $csvParsed = $this->parseCsv($content);
        $csvById = [];

        foreach ($csvParsed['rows'] as $row) {
            $csvById[(int) $row[0]] = $row;
        }

        foreach ($submissionByValue as $raw => $submission) {
            $expected = in_array($raw, ['=1+1', '+SUM(A1:A2)', '-2+3', '@cmd'], true) ? "'".$raw : $raw;
            $this->assertSame($expected, $csvById[$submission->id][8]);
        }
    }

    public function test_xlsx_export_uses_latest_revision_and_unions_multi_version_columns(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->create(['name' => 'Pembuat V1']);
        $editor = User::factory()->create(['name' => 'Editor V1']);
        $v2Creator = User::factory()->create(['name' => 'Pembuat V2']);

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->selectField('fld_paket', 'paket', [
                'label' => 'Paket Lama',
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler Lama'],
                    ['value' => 'premium', 'label' => 'Premium Lama'],
                ],
            ]),
            $this->textField('fld_lama', 'lama', ['label' => 'Field Lama']),
        ], 'Form Multi Versi');

        $submissionV1 = $this->createSubmission(
            $creator,
            $form,
            ['fld_nama' => 'V1 Awal', 'fld_paket' => 'reguler', 'fld_lama' => 'Ada'],
            null,
            Carbon::parse('2026-12-16T01:00:00Z'),
        );
        $this->addRevision(
            $submissionV1,
            $editor,
            ['fld_nama' => 'V1 Baru', 'fld_paket' => 'reguler', 'fld_lama' => 'Ada'],
            'Koreksi V1',
            Carbon::parse('2026-12-16T02:00:00Z'),
        );

        $form = $this->publishNewVersion($admin, $form, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Baru Label', 'required' => true]),
            $this->selectField('fld_paket', 'paket', [
                'label' => 'Paket Baru',
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler Baru'],
                    ['value' => 'premium', 'label' => 'Premium Baru'],
                ],
            ]),
            $this->textField('fld_telepon', 'telepon', ['label' => 'Telepon']),
        ]);
        $versionV2 = $this->publishedVersion($form);

        $submissionV2 = $this->createSubmission(
            $v2Creator,
            $form,
            ['fld_nama' => 'V2', 'fld_paket' => 'reguler', 'fld_telepon' => '0812'],
            $versionV2,
            Carbon::parse('2026-12-17T01:00:00Z'),
        );

        $response = $this->actingAs($admin)->get(route('submissions.export', ['form_id' => $form->id]));
        $spreadsheet = $this->loadXlsx($response);
        $parsed = $this->sheetRows($spreadsheet);

        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'kontak_pengisi', 'submitted_at', 'current_revision_no',
            'last_edited_by', 'last_edited_at',
            'Nama Baru Label',
            'Paket Baru',
            'Telepon',
            'Field Lama',
        ], $parsed['headers']);

        $byId = [];

        foreach ($parsed['rows'] as $row) {
            $byId[(int) $row['submission_id']] = $row;
        }

        $rowV1 = $byId[$submissionV1->id];
        $this->assertSame(1, $rowV1['form_version_no']);
        $this->assertSame(2, $rowV1['current_revision_no']);
        $this->assertSame('Editor V1', $rowV1['last_edited_by']);
        $this->assertSame('2026-12-16 09:00:00', $rowV1['last_edited_at']);
        $this->assertSame('V1 Baru', $rowV1['Nama Baru Label']);
        $this->assertSame('Reguler Lama', $rowV1['Paket Baru']);
        $this->assertSame('', $rowV1['Telepon'] ?? '');
        $this->assertSame('Ada', $rowV1['Field Lama']);

        $rowV2 = $byId[$submissionV2->id];
        $this->assertSame(2, $rowV2['form_version_no']);
        $this->assertSame('V2', $rowV2['Nama Baru Label']);
        $this->assertSame('Reguler Baru', $rowV2['Paket Baru']);
        $this->assertSame('0812', $rowV2['Telepon']);
        $this->assertSame('', $rowV2['Field Lama'] ?? '');
    }

    public function test_export_headers_use_labels_only_and_disambiguate_duplicate_labels(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama_satu', 'nama_satu', ['label' => 'Nama Lengkap']),
            $this->textField('fld_nama_dua', 'nama_dua', ['label' => 'Nama Lengkap']),
            $this->textField('fld_alamat', 'alamat', ['label' => 'Alamat']),
        ], 'Form Label Ganda');

        $this->createSubmission($cs, $form, [
            'fld_nama_satu' => 'Satu',
            'fld_nama_dua' => 'Dua',
            'fld_alamat' => 'Jl. Contoh',
        ], null, Carbon::parse('2026-12-18T01:00:00Z'));

        $csvResponse = $this->actingAs($cs)->get(route('submissions.export', [
            'form_id' => $form->id,
            'format' => 'csv',
        ]));
        $parsed = $this->parseCsv($csvResponse->streamedContent());

        $expectedHeaders = [
            'submission_id', 'form_version_no', 'pengisi', 'kontak_pengisi', 'submitted_at', 'current_revision_no',
            'last_edited_by', 'last_edited_at',
            'Nama Lengkap', 'Nama Lengkap (2)', 'Alamat',
        ];

        $this->assertSame($expectedHeaders, $parsed['headers']);
        $this->assertSame('Satu', $parsed['rows'][0][8]);
        $this->assertSame('Dua', $parsed['rows'][0][9]);
        $this->assertSame('Jl. Contoh', $parsed['rows'][0][10]);

        $xlsxResponse = $this->actingAs($cs)->get(route('submissions.export', [
            'form_id' => $form->id,
            'format' => 'xlsx',
        ]));
        $xlsxParsed = $this->sheetRows($this->loadXlsx($xlsxResponse));
        $this->assertSame($expectedHeaders, $xlsxParsed['headers']);
    }
}
