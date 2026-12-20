<?php

namespace Tests\Feature\T03;

use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\ConditionalLogicEvaluator;
use Illuminate\Support\Str;

class ConditionalLogicTest extends T03TestCase
{
    /**
     * @param  array<string, mixed>  $visibleWhen
     * @return array<string, mixed>
     */
    private function fieldWithRule(string $id, ?array $visibleWhen, string $type = 'text'): array
    {
        $field = [
            'id' => $id,
            'type' => $type,
            'key' => $id,
            'label' => 'Label '.$id,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'visibleWhen' => $visibleWhen,
        ];

        if ($type === 'select' || $type === 'radio') {
            $field['options'] = [
                ['value' => 'ya', 'label' => 'Ya'],
                ['value' => 'tidak', 'label' => 'Tidak'],
                ['value' => 'maybe', 'label' => 'Mungkin'],
            ];
        }

        return $field;
    }

    /**
     * @return array<string, mixed>
     */
    private function operatorSchema(): array
    {
        return $this->schemaWithFields([
            $this->fieldWithRule('fld_sumber', null, 'select'),
            $this->fieldWithRule('fld_umur', null, 'number'),
            $this->fieldWithRule('fld_tanggal', null, 'date_parts'),
            $this->fieldWithRule('fld_eq', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_sumber', 'operator' => 'eq', 'value' => 'ya']],
            ]),
            $this->fieldWithRule('fld_neq', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_sumber', 'operator' => 'neq', 'value' => 'ya']],
            ]),
            $this->fieldWithRule('fld_in', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_sumber', 'operator' => 'in', 'value' => ['ya', 'maybe']]],
            ]),
            $this->fieldWithRule('fld_not_in', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_sumber', 'operator' => 'not_in', 'value' => ['ya']]],
            ]),
            $this->fieldWithRule('fld_empty', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_sumber', 'operator' => 'empty']],
            ]),
            $this->fieldWithRule('fld_not_empty', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_sumber', 'operator' => 'not_empty']],
            ]),
            $this->fieldWithRule('fld_eq_angka', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_umur', 'operator' => 'eq', 'value' => 18]],
            ]),
            $this->fieldWithRule('fld_gt', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_umur', 'operator' => 'gt', 'value' => 17]],
            ]),
            $this->fieldWithRule('fld_gte', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_umur', 'operator' => 'gte', 'value' => 18]],
            ]),
            $this->fieldWithRule('fld_lt', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_umur', 'operator' => 'lt', 'value' => 19]],
            ]),
            $this->fieldWithRule('fld_lte', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_umur', 'operator' => 'lte', 'value' => 18]],
            ]),
            $this->fieldWithRule('fld_tgl_gt', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_tanggal', 'operator' => 'gt', 'value' => '2025-01-01']],
            ]),
            $this->fieldWithRule('fld_tgl_lte', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_tanggal', 'operator' => 'lte', 'value' => '2025-05-01']],
            ]),
        ]);
    }

    public function test_evaluator_implements_all_operators_strictly(): void
    {
        $evaluator = app(ConditionalLogicEvaluator::class);
        $schema = $this->operatorSchema();

        $visible = $evaluator->computeVisibility($schema, [
            'fld_sumber' => '  ya  ',
            'fld_umur' => 18,
            'fld_tanggal' => '2025-05-01',
        ]);

        $this->assertTrue($visible['fld_sumber']);
        $this->assertTrue($visible['fld_eq']);
        $this->assertFalse($visible['fld_neq']);
        $this->assertTrue($visible['fld_in']);
        $this->assertFalse($visible['fld_not_in']);
        $this->assertFalse($visible['fld_empty']);
        $this->assertTrue($visible['fld_not_empty']);
        $this->assertTrue($visible['fld_eq_angka']);
        $this->assertTrue($visible['fld_gt']);
        $this->assertTrue($visible['fld_gte']);
        $this->assertTrue($visible['fld_lt']);
        $this->assertTrue($visible['fld_lte']);
        $this->assertTrue($visible['fld_tgl_gt']);
        $this->assertTrue($visible['fld_tgl_lte']);

        $visible = $evaluator->computeVisibility($schema, [
            'fld_sumber' => 'tidak',
            'fld_umur' => 10,
            'fld_tanggal' => '2024-12-31',
        ]);

        $this->assertFalse($visible['fld_eq']);
        $this->assertTrue($visible['fld_neq']);
        $this->assertFalse($visible['fld_in']);
        $this->assertTrue($visible['fld_not_in']);
        $this->assertFalse($visible['fld_eq_angka']);
        $this->assertFalse($visible['fld_gt']);
        $this->assertFalse($visible['fld_gte']);
        $this->assertTrue($visible['fld_lt']);
        $this->assertTrue($visible['fld_lte']);
        $this->assertFalse($visible['fld_tgl_gt']);
        $this->assertTrue($visible['fld_tgl_lte']);

        $visible = $evaluator->computeVisibility($schema, [
            'fld_sumber' => null,
            'fld_umur' => '18', // wrong runtime type is not loosely coerced
            'fld_tanggal' => '',
        ]);

        $this->assertFalse($visible['fld_eq']);
        $this->assertTrue($visible['fld_neq']);
        $this->assertFalse($visible['fld_in']);
        $this->assertTrue($visible['fld_not_in']);
        $this->assertTrue($visible['fld_empty']);
        $this->assertFalse($visible['fld_not_empty']);
        $this->assertFalse($visible['fld_eq_angka']);
        $this->assertFalse($visible['fld_gt']);
        $this->assertFalse($visible['fld_gte']);
        $this->assertFalse($visible['fld_lt']);
        $this->assertFalse($visible['fld_lte']);
        $this->assertFalse($visible['fld_tgl_gt']);
        $this->assertFalse($visible['fld_tgl_lte']);
    }

    public function test_evaluator_supports_all_any_and_topological_chained_dependencies(): void
    {
        $evaluator = app(ConditionalLogicEvaluator::class);
        $schema = $this->schemaWithFields([
            $this->fieldWithRule('fld_a', null, 'select'),
            $this->fieldWithRule('fld_b', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_a', 'operator' => 'eq', 'value' => 'ya']],
            ]),
            $this->fieldWithRule('fld_c', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_b', 'operator' => 'eq', 'value' => 'isi']],
            ]),
            $this->fieldWithRule('fld_d', [
                'logic' => 'any',
                'conditions' => [
                    ['fieldId' => 'fld_c', 'operator' => 'not_empty'],
                    ['fieldId' => 'fld_a', 'operator' => 'eq', 'value' => 'tidak'],
                ],
            ]),
            $this->fieldWithRule('fld_e', [
                'logic' => 'all',
                'conditions' => [
                    ['fieldId' => 'fld_a', 'operator' => 'not_empty'],
                    ['fieldId' => 'fld_d', 'operator' => 'not_empty'],
                ],
            ]),
        ]);

        // a=tidak hides b, so c is hidden even though b was sent; d is visible
        // via the second any-condition and e follows d.
        $visible = $evaluator->computeVisibility($schema, [
            'fld_a' => 'tidak',
            'fld_b' => 'isi',
            'fld_c' => 'isi',
            'fld_d' => 'x',
        ]);

        $this->assertTrue($visible['fld_a']);
        $this->assertFalse($visible['fld_b']);
        $this->assertFalse($visible['fld_c']);
        $this->assertTrue($visible['fld_d']);
        $this->assertTrue($visible['fld_e']);

        // Chain fully visible.
        $visible = $evaluator->computeVisibility($schema, [
            'fld_a' => 'ya',
            'fld_b' => 'isi',
            'fld_c' => 'isi',
            'fld_d' => 'x',
        ]);

        $this->assertTrue($visible['fld_b']);
        $this->assertTrue($visible['fld_c']);
        $this->assertTrue($visible['fld_d']);
        $this->assertTrue($visible['fld_e']);

        // Hidden parent considered empty for dependent child.
        $schema2 = $this->schemaWithFields([
            $this->fieldWithRule('fld_gate', null, 'select'),
            $this->fieldWithRule('fld_mid', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_gate', 'operator' => 'eq', 'value' => 'ya']],
            ]),
            $this->fieldWithRule('fld_child', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_mid', 'operator' => 'eq', 'value' => 'on']],
            ]),
        ]);

        $visible = $evaluator->computeVisibility($schema2, [
            'fld_gate' => 'tidak',
            'fld_mid' => 'on',
            'fld_child' => 'x',
        ]);

        $this->assertFalse($visible['fld_mid']);
        $this->assertFalse($visible['fld_child']);
    }

    public function test_evaluator_handles_schema_cycles_defensively_without_hanging(): void
    {
        $evaluator = app(ConditionalLogicEvaluator::class);
        $schema = $this->schemaWithFields([
            $this->fieldWithRule('fld_x', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_y', 'operator' => 'eq', 'value' => '1']],
            ]),
            $this->fieldWithRule('fld_y', [
                'logic' => 'all',
                'conditions' => [['fieldId' => 'fld_x', 'operator' => 'eq', 'value' => '1']],
            ]),
        ]);

        $visible = $evaluator->computeVisibility($schema, ['fld_x' => '1', 'fld_y' => '1']);

        $this->assertArrayHasKey('fld_x', $visible);
        $this->assertArrayHasKey('fld_y', $visible);
        $this->assertIsBool($visible['fld_x']);
        $this->assertIsBool($visible['fld_y']);
    }

    public function test_submit_strips_hidden_fields_ignores_their_required_and_hidden_parents(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $fields = [
            [
                'id' => 'fld_bawa_anak',
                'type' => 'radio',
                'key' => 'bawa_anak',
                'label' => 'Bawa Anak',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'options' => [
                    ['value' => 'ya', 'label' => 'Ya'],
                    ['value' => 'tidak', 'label' => 'Tidak'],
                ],
                'visibleWhen' => null,
            ],
            $this->textField('fld_nama_anak', 'nama_anak', [
                'label' => 'Nama Anak',
                'required' => true,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_bawa_anak', 'operator' => 'eq', 'value' => 'ya']],
                ],
            ]),
            $this->textField('fld_komentar', 'komentar', [
                'label' => 'Komentar',
                'required' => true,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_bawa_anak', 'operator' => 'eq', 'value' => 'tidak']],
                ],
            ]),
            $this->textField('fld_rantai1', 'rantai1', [
                'label' => 'Rantai 1',
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_bawa_anak', 'operator' => 'eq', 'value' => 'ya']],
                ],
            ]),
            $this->textField('fld_rantai2', 'rantai2', [
                'label' => 'Rantai 2',
                'required' => true,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_rantai1', 'operator' => 'eq', 'value' => 'lanjut']],
                ],
            ]),
        ];

        $form = $this->publishFields($admin, $fields, 'Form Kondisional');

        $this->from(route('forms.fill', $form))->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => [
                'fld_bawa_anak' => 'tidak',
                'fld_nama_anak' => 'Tidak boleh tersimpan',
                'fld_komentar' => '  Komentar wajib  ',
                'fld_rantai1' => 'lanjut',
                'fld_rantai2' => 'Tidak boleh tersimpan juga',
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $revision = SubmissionRevision::query()->firstOrFail();
        $this->assertAnswerMapSame([
            'fld_bawa_anak' => 'tidak',
            'fld_komentar' => 'Komentar wajib',
        ], $revision->answers);

        // Visible conditional required fields fail with field-keyed errors.
        $this->from(route('forms.fill', $form))->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => [
                'fld_bawa_anak' => 'ya',
                'fld_rantai1' => 'lanjut',
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors([
            'answers.fld_nama_anak',
            'answers.fld_rantai2',
        ]);

        // Hidden parent makes the chained field hidden: required ignores it.
        $this->from(route('forms.fill', $form))->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => [
                'fld_bawa_anak' => 'ya',
                'fld_nama_anak' => 'Anak',
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, SubmissionRevision::query()->count());
        $latest = SubmissionRevision::query()->orderByDesc('id')->firstOrFail();
        $this->assertAnswerMapSame([
            'fld_bawa_anak' => 'ya',
            'fld_nama_anak' => 'Anak',
            'fld_rantai1' => null,
        ], $latest->answers);
    }
}
