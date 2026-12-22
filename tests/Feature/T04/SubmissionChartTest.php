<?php

namespace Tests\Feature\T04;

use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionChartTest extends T04TestCase
{
    public function test_chart_aggregates_filtered_submissions_per_form_with_default_30_day_period(): void
    {
        // 2026-12-22 10:00 Asia/Jakarta.
        Carbon::setTestNow(Carbon::parse('2026-12-22 03:00:00', 'UTC'));

        try {
            $admin = User::factory()->admin()->create();
            $csA = User::factory()->create(['name' => 'CS A']);
            $csB = User::factory()->create(['name' => 'CS B']);

            $formA = $this->publishFields($admin, [
                $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            ], 'Form Alpha');
            $formB = $this->publishFields($admin, [
                $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            ], 'Form Beta');
            $formC = $this->publishFields($admin, [
                $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            ], 'Form Gamma');

            // Form Alpha: 3 dalam 30 hari terakhir (termasuk batas 23 Nov 00:00 Jakarta) + 1 di luar.
            $this->createSubmission($csA, $formA, ['fld_nama' => 'A1'], null, Carbon::parse('2026-12-22T01:00:00Z'));
            $this->createSubmission($csB, $formA, ['fld_nama' => 'A2'], null, Carbon::parse('2026-12-01T03:00:00Z'));
            $this->createSubmission($csA, $formA, ['fld_nama' => 'A3'], null, Carbon::parse('2026-11-22T17:00:00Z'));
            $this->createSubmission($csB, $formA, ['fld_nama' => 'A4'], null, Carbon::parse('2026-11-22T16:59:59Z'));

            // Form Beta: 2 aktif + 1 terhapus dalam periode.
            $this->createSubmission($csA, $formB, ['fld_nama' => 'B1'], null, Carbon::parse('2026-12-10T03:00:00Z'));
            $this->createSubmission($csB, $formB, ['fld_nama' => 'B2'], null, Carbon::parse('2026-12-11T03:00:00Z'));
            $deleted = $this->createSubmission($csA, $formB, ['fld_nama' => 'B3'], null, Carbon::parse('2026-12-12T03:00:00Z'));
            $deleted->delete();

            // Form Gamma: hanya di luar periode default.
            $this->createSubmission($csA, $formC, ['fld_nama' => 'C1'], null, Carbon::parse('2026-11-20T03:00:00Z'));

            // Default 30 hari terakhir: 23 Nov - 22 Des 2026 (Asia/Jakarta), aktif saja,
            // dihitung dari seluruh data terfilter (bukan hanya halaman tabel).
            $this->actingAs($csA)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('submissions/index')
                    ->where('chart.period', [
                        'date_from' => '2026-11-23',
                        'date_to' => '2026-12-22',
                        'is_default' => true,
                    ])
                    ->where('chart.total', 5)
                    ->has('chart.data', 2)
                    ->where('chart.data.0', [
                        'form_id' => $formA->id,
                        'form_name' => 'Form Alpha',
                        'total' => 3,
                    ])
                    ->where('chart.data.1', [
                        'form_id' => $formB->id,
                        'form_name' => 'Form Beta',
                        'total' => 2,
                    ])
                    ->where('submissions.meta.total', 7)
                );

            // Filter tanggal eksplisit dipakai apa adanya dan menonaktifkan periode default.
            $this->actingAs($csA)
                ->get(route('submissions.index', [
                    'date_from' => '2026-12-01',
                    'date_to' => '2026-12-01',
                ]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('chart.period', [
                        'date_from' => '2026-12-01',
                        'date_to' => '2026-12-01',
                        'is_default' => false,
                    ])
                    ->where('chart.total', 1)
                    ->has('chart.data', 1)
                    ->where('chart.data.0', [
                        'form_id' => $formA->id,
                        'form_name' => 'Form Alpha',
                        'total' => 1,
                    ])
                );

            // Hanya date_from: tanpa batas akhir, periode default tidak dipakai.
            $this->actingAs($csA)
                ->get(route('submissions.index', ['date_from' => '2026-12-20']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('chart.period', [
                        'date_from' => '2026-12-20',
                        'date_to' => null,
                        'is_default' => false,
                    ])
                    ->where('chart.total', 1)
                    ->where('chart.data.0', [
                        'form_id' => $formA->id,
                        'form_name' => 'Form Alpha',
                        'total' => 1,
                    ])
                );

            // Filter CS diikuti chart (CS A: A1, A3, B1).
            $this->actingAs($csA)
                ->get(route('submissions.index', ['created_by' => $csA->id]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('chart.total', 3)
                    ->has('chart.data', 2)
                    ->where('chart.data.0', [
                        'form_id' => $formA->id,
                        'form_name' => 'Form Alpha',
                        'total' => 2,
                    ])
                    ->where('chart.data.1', [
                        'form_id' => $formB->id,
                        'form_name' => 'Form Beta',
                        'total' => 1,
                    ])
                );

            // Filter form diikuti chart.
            $this->actingAs($csA)
                ->get(route('submissions.index', ['form_id' => $formB->id]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('chart.total', 2)
                    ->has('chart.data', 1)
                    ->where('chart.data.0', [
                        'form_id' => $formB->id,
                        'form_name' => 'Form Beta',
                        'total' => 2,
                    ])
                );

            // Admin trash filter: default aktif, 'only' hanya terhapus, 'with' aktif + terhapus.
            $this->actingAs($admin)
                ->get(route('submissions.index', ['trashed' => 'only']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('chart.period.is_default', true)
                    ->where('chart.total', 1)
                    ->where('chart.data.0', [
                        'form_id' => $formB->id,
                        'form_name' => 'Form Beta',
                        'total' => 1,
                    ])
                );

            $this->actingAs($admin)
                ->get(route('submissions.index', ['trashed' => 'with']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('chart.period.is_default', true)
                    ->where('chart.total', 6)
                    ->has('chart.data', 2)
                    ->where('chart.data.0', [
                        'form_id' => $formA->id,
                        'form_name' => 'Form Alpha',
                        'total' => 3,
                    ])
                    ->where('chart.data.1', [
                        'form_id' => $formB->id,
                        'form_name' => 'Form Beta',
                        'total' => 3,
                    ])
                );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_chart_is_empty_when_no_submissions_in_default_period(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 03:00:00', 'UTC'));

        try {
            $admin = User::factory()->admin()->create();
            $cs = User::factory()->create();
            $form = $this->publishFields($admin, [
                $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            ], 'Form Lama');

            $this->createSubmission($cs, $form, ['fld_nama' => 'Lama'], null, Carbon::parse('2026-11-01T03:00:00Z'));

            $this->actingAs($cs)
                ->get(route('submissions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('submissions/index')
                    ->where('chart.period', [
                        'date_from' => '2026-11-23',
                        'date_to' => '2026-12-22',
                        'is_default' => true,
                    ])
                    ->where('chart.total', 0)
                    ->has('chart.data', 0)
                    ->where('submissions.meta.total', 1)
                );
        } finally {
            Carbon::setTestNow();
        }
    }
}
