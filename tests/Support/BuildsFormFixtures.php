<?php

namespace Tests\Support;

use App\Enums\FormVersionStatus;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\FormVersionService;

trait BuildsFormFixtures
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function baseSettings(string $title = 'Form Uji'): array
    {
        return [
            'submitLabel' => 'Kirim',
            'successMessage' => 'Jawaban berhasil dikirim.',
            'header' => [
                'assetId' => null,
                'title' => $title,
                'subtitle' => 'Silahkan isi dan lengkapi data dibawah ini',
            ],
            'theme' => [
                'primaryColor' => '#1d4ed8',
                'buttonTextColor' => '#ffffff',
                'backgroundColor' => '#f3f4f6',
                'surfaceColor' => '#ffffff',
                'textColor' => '#111827',
            ],
            'footer' => [
                'text' => 'PT. Almira Berkah Abadi',
                'backgroundColor' => '#e87722',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function textField(string $id, string $key, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'text',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'visibleWhen' => null,
        ], $overrides);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>|null  $settings
     * @return array<string, mixed>
     */
    protected function schemaWithFields(array $fields, ?array $settings = null): array
    {
        return [
            'schemaVersion' => 1,
            'sections' => [
                [
                    'id' => 'sec_utama',
                    'title' => 'Bagian Utama',
                    'description' => null,
                    'fields' => $fields,
                ],
            ],
            'settings' => $settings ?? $this->baseSettings(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validSingleFieldSchema(): array
    {
        return $this->schemaWithFields([
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => true,
            ]),
        ]);
    }

    protected function createFormViaService(User $admin, string $name = 'Form Uji'): Form
    {
        return app(FormVersionService::class)->createFormWithDefaultDraft($admin, $name);
    }

    protected function workingDraft(Form $form): FormVersion
    {
        /** @var FormVersion $draft */
        $draft = FormVersion::query()
            ->where('form_id', $form->id)
            ->where('status', FormVersionStatus::Draft->value)
            ->orderByDesc('version_no')
            ->firstOrFail();

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    protected function setDraftSchema(Form $form, array $schema): FormVersion
    {
        $draft = $this->workingDraft($form);
        $draft->schema = $schema;
        $draft->save();

        return $draft->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    protected function allFieldTypesSchema(?int $assetId = null): array
    {
        $settings = $this->baseSettings();

        if ($assetId !== null) {
            $settings['header']['assetId'] = $assetId;
        }

        $image = [
            'id' => 'fld_gambar',
            'type' => 'image',
            'width' => 12,
            'assetId' => $assetId ?? 1,
            'alt' => 'Logo',
            'caption' => 'Logo form',
        ];

        return $this->schemaWithFields([
            [
                'id' => 'fld_heading',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul Bagian',
            ],
            $this->textField('fld_judul_teks', 'judul_teks', [
                'label' => 'Judul Teks',
                'required' => true,
                'validation' => ['minLength' => 1, 'maxLength' => 100],
                'placeholder' => 'Contoh teks',
                'helpText' => 'Bantuan',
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
                'validation' => ['minLength' => 0, 'maxLength' => 500],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_email',
                'type' => 'email',
                'key' => 'email_utama',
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
                'key' => 'nomor_telepon',
                'label' => 'Telepon',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'defaultValue' => '+62 812-3456-7890',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_umur',
                'type' => 'number',
                'key' => 'jumlah_umur',
                'label' => 'Umur',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 6,
                'validation' => ['min' => 0, 'max' => 120],
                'defaultValue' => 18,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_biaya',
                'type' => 'currency',
                'key' => 'biaya_paket',
                'label' => 'Biaya',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 6,
                'validation' => ['min' => 0, 'max' => 999999999999],
                'defaultValue' => 1000000,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_langkah',
                'type' => 'stepper',
                'key' => 'jumlah_langkah',
                'label' => 'Langkah',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 6,
                'validation' => ['min' => 1, 'max' => 10],
                'defaultValue' => 1,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_tanggal',
                'type' => 'date_parts',
                'key' => 'tanggal_lahir',
                'label' => 'Tanggal Lahir',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 6,
                'validation' => ['minDate' => '2020-01-01', 'maxDate' => '2030-12-31'],
                'defaultValue' => '2025-01-01',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_pilihan',
                'type' => 'select',
                'key' => 'pilihan_paket',
                'label' => 'Paket',
                'placeholder' => 'Pilih paket',
                'helpText' => null,
                'required' => true,
                'width' => 6,
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler'],
                    ['value' => 'premium', 'label' => 'Premium'],
                ],
                'defaultValue' => 'reguler',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_jenis',
                'type' => 'radio',
                'key' => 'jenis_kelamin',
                'label' => 'Jenis Kelamin',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 6,
                'layout' => ['optionColumns' => 2],
                'options' => [
                    ['value' => 'pria', 'label' => 'Pria'],
                    ['value' => 'wanita', 'label' => 'Wanita'],
                ],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_anak',
                'type' => 'text',
                'key' => 'nama_anak',
                'label' => 'Nama Anak',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [
                        ['fieldId' => 'fld_pilihan', 'operator' => 'eq', 'value' => 'premium'],
                    ],
                ],
            ],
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
                'key' => 'kota_kabupaten',
                'label' => 'Kota/Kabupaten',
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
                'id' => 'fld_desa',
                'type' => 'region_select',
                'key' => 'desa_kelurahan',
                'label' => 'Desa/Kelurahan',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'level' => 'village',
                'dependsOn' => 'fld_kecamatan',
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas_pendukung',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => true,
                'maxFiles' => 3,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_paragraf',
                'type' => 'paragraph',
                'width' => 12,
                'text' => 'Penjelasan tambahan.',
            ],
            $image,
        ], $settings);
    }
}
