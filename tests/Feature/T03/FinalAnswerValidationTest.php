<?php

namespace Tests\Feature\T03;

use App\Models\File;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class FinalAnswerValidationTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function fields(): array
    {
        return [
            $this->textField('fld_wajib', 'wajib', ['label' => 'Wajib', 'required' => true]),
            $this->textField('fld_teks', 'teks', [
                'label' => 'Teks',
                'required' => false,
                'validation' => ['minLength' => 2, 'maxLength' => 5],
            ]),
            [
                'id' => 'fld_catatan',
                'type' => 'textarea',
                'key' => 'catatan',
                'label' => 'Catatan',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'validation' => ['minLength' => 1, 'maxLength' => 10],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_email',
                'type' => 'email',
                'key' => 'email',
                'label' => 'Email',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_telepon',
                'type' => 'phone',
                'key' => 'telepon',
                'label' => 'Telepon',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_angka',
                'type' => 'number',
                'key' => 'angka',
                'label' => 'Angka',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'validation' => ['min' => 1, 'max' => 10],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_biaya',
                'type' => 'currency',
                'key' => 'biaya',
                'label' => 'Biaya',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'validation' => ['min' => 1000, 'max' => 5000],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_langkah',
                'type' => 'stepper',
                'key' => 'langkah',
                'label' => 'Langkah',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_tanggal',
                'type' => 'date_parts',
                'key' => 'tanggal',
                'label' => 'Tanggal',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'validation' => ['minDate' => '2020-01-01', 'maxDate' => '2030-12-31'],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_paket',
                'type' => 'select',
                'key' => 'paket',
                'label' => 'Paket',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler'],
                    ['value' => 'premium', 'label' => 'Premium'],
                ],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_status',
                'type' => 'radio',
                'key' => 'status',
                'label' => 'Status',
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
            $this->textField('fld_tersembunyi', 'tersembunyi', [
                'label' => 'Tersembunyi',
                'required' => true,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [['fieldId' => 'fld_status', 'operator' => 'eq', 'value' => 'tidak']],
                ],
            ]),
            [
                'id' => 'fld_provinsi',
                'type' => 'region_select',
                'key' => 'provinsi',
                'label' => 'Provinsi',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'level' => 'province',
                'dependsOn' => null,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_kota',
                'type' => 'region_select',
                'key' => 'kota',
                'label' => 'Kota',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'level' => 'regency',
                'dependsOn' => 'fld_provinsi',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_kecamatan',
                'type' => 'region_select',
                'key' => 'kecamatan',
                'label' => 'Kecamatan',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'level' => 'district',
                'dependsOn' => 'fld_kota',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => true,
                'maxFiles' => 2,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_berkas_wajib',
                'type' => 'file_upload',
                'key' => 'berkas_wajib',
                'label' => 'Berkas Wajib',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'multiple' => false,
                'maxFiles' => 1,
                'accept' => ['image/png'],
                'visibleWhen' => null,
            ],
        ];
    }

    public function test_valid_final_answers_are_canonicalized_and_optional_empty_values_normalized(): void
    {
        $this->seedRegionFixtures();
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fields(), 'Form Validasi Final');
        $version = $this->publishedVersion($form);

        $optionalFile = $this->createStoredFile($version, 'fld_berkas', $cs, 'ktp.jpg', 'image/jpeg', 1000);
        $requiredFile = $this->createStoredFile($version, 'fld_berkas_wajib', $cs, 'wajib.png', 'image/png', 2000);

        $this->submitAnswers($cs, $form, [
            'fld_wajib' => '  Wajib  ',
            'fld_teks' => '  ab  ',
            'fld_catatan' => ' catatan ',
            'fld_email' => '  user@example.test  ',
            'fld_telepon' => ' +62 812-3456-7890 ',
            'fld_angka' => 5,
            'fld_biaya' => 1500,
            'fld_langkah' => 3,
            'fld_tanggal' => '2025-12-31',
            'fld_paket' => 'premium',
            'fld_status' => 'ya',
            'fld_tersembunyi' => 'disembunyikan',
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_kecamatan' => '31.71.01',
            'fld_berkas' => [(string) $optionalFile->id],
            'fld_berkas_wajib' => [(string) $requiredFile->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $revision = SubmissionRevision::query()->firstOrFail();

        $this->assertAnswerMapSame([
            'fld_wajib' => 'Wajib',
            'fld_teks' => 'ab',
            'fld_catatan' => 'catatan',
            'fld_email' => 'user@example.test',
            'fld_telepon' => '+62 812-3456-7890',
            'fld_angka' => 5,
            'fld_biaya' => 1500,
            'fld_langkah' => 3,
            'fld_tanggal' => '2025-12-31',
            'fld_paket' => 'premium',
            'fld_status' => 'ya',
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_kecamatan' => '31.71.01',
            'fld_berkas' => [(string) $optionalFile->id],
            'fld_berkas_wajib' => [(string) $requiredFile->id],
        ], $revision->answers);

        $this->assertArrayNotHasKey('fld_tersembunyi', $revision->answers);

        // Second submission: only required values; optional visible fields are
        // still stored as null / [] (file optional empty).
        $secondRequiredFile = $this->createStoredFile($version, 'fld_berkas_wajib', $cs, 'wajib2.png', 'image/png', 2000);

        $this->submitAnswers($cs, $form, [
            'fld_wajib' => 'Wajib',
            'fld_email' => 'user@example.test',
            'fld_telepon' => '081234567890',
            'fld_paket' => 'reguler',
            'fld_status' => 'ya',
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_kecamatan' => '31.71.01',
            'fld_berkas_wajib' => [(string) $secondRequiredFile->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $second = SubmissionRevision::query()->orderByDesc('id')->firstOrFail();
        $this->assertAnswerMapSame([
            'fld_wajib' => 'Wajib',
            'fld_teks' => null,
            'fld_catatan' => null,
            'fld_email' => 'user@example.test',
            'fld_telepon' => '081234567890',
            'fld_angka' => null,
            'fld_biaya' => null,
            'fld_langkah' => null,
            'fld_tanggal' => null,
            'fld_paket' => 'reguler',
            'fld_status' => 'ya',
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_kecamatan' => '31.71.01',
            'fld_berkas' => [],
            'fld_berkas_wajib' => [(string) $secondRequiredFile->id],
        ], $second->answers);
    }

    public function test_final_validation_rejects_unknown_keys_and_format_errors_per_field(): void
    {
        $this->seedRegionFixtures();
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fields(), 'Form Error Validasi');
        $version = $this->publishedVersion($form);
        $requiredFile = $this->createStoredFile($version, 'fld_berkas_wajib', $cs, 'wajib.png', 'image/png', 500);

        $base = $this->baseValidAnswers((string) $requiredFile->id);

        // Unknown key and presentation-like key map to `answers`.
        $this->submitAnswers($cs, $form, $base + ['fld_asing' => 'x'])
            ->assertSessionHasErrors('answers');

        // Required scalar and required file.
        $missing = $base;
        unset($missing['fld_wajib'], $missing['fld_berkas_wajib']);
        $this->submitAnswers($cs, $form, $missing)
            ->assertSessionHasErrors(['answers.fld_wajib', 'answers.fld_berkas_wajib']);

        $cases = [
            ['fld_teks', 'a', 'answers.fld_teks'],
            ['fld_teks', 'abcdef', 'answers.fld_teks'],
            ['fld_catatan', str_repeat('x', 11), 'answers.fld_catatan'],
            ['fld_email', 'bukan-email', 'answers.fld_email'],
            ['fld_email', str_repeat('a', 250).'@example.test', 'answers.fld_email'],
            ['fld_telepon', 'abc12345', 'answers.fld_telepon'],
            ['fld_telepon', '12345', 'answers.fld_telepon'],
            ['fld_telepon', '+1234567890123456', 'answers.fld_telepon'],
            ['fld_angka', '5', 'answers.fld_angka'],
            ['fld_angka', 5.0, 'answers.fld_angka'],
            ['fld_angka', 0, 'answers.fld_angka'],
            ['fld_angka', 11, 'answers.fld_angka'],
            ['fld_biaya', 999, 'answers.fld_biaya'],
            ['fld_biaya', 5001, 'answers.fld_biaya'],
            ['fld_biaya', 1000.5, 'answers.fld_biaya'],
            ['fld_langkah', -1, 'answers.fld_langkah'],
            ['fld_langkah', 10000, 'answers.fld_langkah'],
            ['fld_tanggal', '31-12-2025', 'answers.fld_tanggal'],
            ['fld_tanggal', '2025-02-30', 'answers.fld_tanggal'],
            ['fld_tanggal', '2019-12-31', 'answers.fld_tanggal'],
            ['fld_tanggal', '2031-01-01', 'answers.fld_tanggal'],
            ['fld_paket', 'gold', 'answers.fld_paket'],
            ['fld_status', 'mungkin', 'answers.fld_status'],
            ['fld_teks', ['bukan', 'teks'], 'answers.fld_teks'],
        ];

        foreach ($cases as [$fieldId, $value, $errorKey]) {
            $answers = $base;
            $answers[$fieldId] = $value;

            $this->submitAnswers($cs, $form, $answers)
                ->assertSessionHasErrors($errorKey);
        }

        // Hidden required field does not fail even when missing.
        $answers = $base;
        unset($answers['fld_tersembunyi']);
        $this->submitAnswers($cs, $form, $answers)->assertSessionHasNoErrors();

        // Only the final valid submission was created.
        $this->assertSame(1, Submission::query()->count());
    }

    public function test_final_validation_rejects_invalid_region_relationships(): void
    {
        $this->seedRegionFixtures();
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->fields(), 'Form Error Wilayah');
        $version = $this->publishedVersion($form);
        $requiredFile = $this->createStoredFile($version, 'fld_berkas_wajib', $cs, 'wajib.png', 'image/png', 500);
        $base = $this->baseValidAnswers((string) $requiredFile->id);

        // Province code not in master.
        $answers = $base;
        $answers['fld_provinsi'] = '99';
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors(['answers.fld_provinsi']);

        // Regency belongs to another province.
        $answers = $base;
        $answers['fld_kota'] = '32.73';
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors('answers.fld_kota');

        // Child filled while parent empty.
        $answers = $base;
        unset($answers['fld_provinsi']);
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors(['answers.fld_provinsi', 'answers.fld_kota']);

        // District belongs to another regency.
        $answers = $base;
        $answers['fld_kota'] = '31.01';
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors('answers.fld_kecamatan');

        // Non-existent district code.
        $answers = $base;
        $answers['fld_kecamatan'] = '99.99.99';
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors('answers.fld_kecamatan');

        $this->assertSame(0, Submission::query()->count());
        $this->assertSame(1, File::query()->whereKey($requiredFile->id)->count());
    }

    public function test_final_validation_checks_file_ownership_count_mime_size_version_and_binding(): void
    {
        $this->seedRegionFixtures();
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $other = User::factory()->create();
        $form = $this->publishFields($admin, $this->fields(), 'Form Error File');
        $version = $this->publishedVersion($form);

        $requiredFile = $this->createStoredFile($version, 'fld_berkas_wajib', $cs, 'wajib.png', 'image/png', 500);
        $base = $this->baseValidAnswers((string) $requiredFile->id);

        $otherFile = $this->createStoredFile($version, 'fld_berkas', $other, 'lain.jpg', 'image/jpeg', 500);
        $wrongMimeForRequired = $this->createStoredFile($version, 'fld_berkas_wajib', $cs, 'salah.jpg', 'image/jpeg', 500);
        $webp = $this->createStoredFile($version, 'fld_berkas', $cs, 'foto.webp', 'image/webp', 500);
        $tooBig = $this->createStoredFile($version, 'fld_berkas', $cs, 'besar.jpg', 'image/jpeg', 4_194_305);
        $validA = $this->createStoredFile($version, 'fld_berkas', $cs, 'a.jpg', 'image/jpeg', 500);
        $validB = $this->createStoredFile($version, 'fld_berkas', $cs, 'b.jpg', 'image/jpeg', 500);
        $validC = $this->createStoredFile($version, 'fld_berkas', $cs, 'c.jpg', 'image/jpeg', 500);

        $otherVersion = $this->publishedVersion($this->publishFields($admin, $this->fields(), 'Form Emergency'));
        $wrongVersion = $this->createStoredFile($otherVersion, 'fld_berkas', $cs, 'versi.jpg', 'image/jpeg', 500);

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $version->id,
            'created_by' => $other->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'idempotency_key' => '33333333-3333-4333-8333-333333333333',
        ]);
        $boundFile = $this->createStoredFile($version, 'fld_berkas', $cs, 'terikat.jpg', 'image/jpeg', 500, $submission->id);

        $invalidCases = [
            ['999999'],
            [(string) $otherFile->id],
            [(string) $webp->id],
            [(string) $tooBig->id],
            [(string) $wrongVersion->id],
            [(string) $boundFile->id],
            [(string) $validA->id, (string) $validA->id],
            [(string) $validA->id, (string) $validB->id, (string) $validC->id],
            [123],
        ];

        foreach ($invalidCases as $ids) {
            $answers = $base;
            $answers['fld_berkas'] = $ids;
            $this->submitAnswers($cs, $form, $answers)
                ->assertSessionHasErrors('answers.fld_berkas');
        }

        // Wrong field id and wrong MIME on the required field.
        $answers = $base;
        $answers['fld_berkas_wajib'] = [(string) $validA->id];
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors('answers.fld_berkas_wajib');

        $answers = $base;
        $answers['fld_berkas_wajib'] = [(string) $wrongMimeForRequired->id];
        $this->submitAnswers($cs, $form, $answers)
            ->assertSessionHasErrors('answers.fld_berkas_wajib');

        $this->assertSame(1, File::query()->whereKey($requiredFile->id)->count());
        $this->assertSame(1, Submission::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function baseValidAnswers(string $requiredFileId): array
    {
        return [
            'fld_wajib' => 'Wajib',
            'fld_email' => 'user@example.test',
            'fld_telepon' => '081234567890',
            'fld_paket' => 'reguler',
            'fld_status' => 'ya',
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_kecamatan' => '31.71.01',
            'fld_berkas_wajib' => [$requiredFileId],
        ];
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function submitAnswers(User $user, Form $form, array $answers): TestResponse
    {
        return $this->from(route('forms.fill', $form))
            ->actingAs($user)
            ->post(route('forms.submit', $form), [
                'answers' => $answers,
                'idempotency_key' => (string) Str::uuid(),
            ]);
    }
}
