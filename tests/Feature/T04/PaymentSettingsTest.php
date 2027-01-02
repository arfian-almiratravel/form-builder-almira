<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\PaymentSetting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\SubmissionExporter;
use App\Services\SubmissionImport\ImportValueNormalizer;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class PaymentSettingsTest extends T04TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function paymentField(): array
    {
        return [
            'id' => 'fld_pembayaran',
            'type' => 'payment_info',
            'width' => 12,
        ];
    }

    public function test_admin_page_shows_seeded_accounts_and_requires_permission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $this->actingAs($cs)
            ->get(route('admin.settings.payment.edit'))
            ->assertForbidden();

        $this->actingAs($cs)
            ->put(route('admin.settings.payment.update'), [
                'accounts' => [],
                'guide' => null,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.settings.payment.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/payment')
                ->has('paymentInfo.accounts', 13)
                ->where('paymentInfo.accounts.0', [
                    'bank' => 'Bank Mandiri',
                    'branch' => 'CAB. SAHARJO',
                    'currency' => 'IDR',
                    'account_number' => '1240006318183',
                    'account_holder' => 'PT. Almira Berkah Abadi',
                ])
                ->where('paymentInfo.accounts.3.bank', 'Bank BRI')
                ->where('paymentInfo.accounts.3.account_number', '187101000038306')
                ->where('paymentInfo.accounts.12.bank', 'Bank Danamon Syariah')
                ->where('paymentInfo.accounts.12.currency', 'USD')
                ->where('paymentInfo.guide', '')
                ->where('paymentInfo.updated_at', fn ($value) => is_string($value) && $value !== '')
                ->where('auth.can.managePayment', true)
            );
    }

    public function test_admin_update_validates_normalizes_and_logs_safe_activity(): void
    {
        $admin = User::factory()->admin()->create();
        $editUrl = route('admin.settings.payment.edit');
        $updateUrl = route('admin.settings.payment.update');

        $validAccount = [
            'bank' => 'Bank Mandiri',
            'branch' => 'CAB. SAHARJO',
            'currency' => 'IDR',
            'account_number' => '1240006318183',
            'account_holder' => 'PT. Almira Berkah Abadi',
        ];

        $invalidPayloads = [
            'missing accounts' => ['guide' => null],
            'bank empty' => ['accounts' => [array_merge($validAccount, ['bank' => '   '])]],
            'bank too long' => ['accounts' => [array_merge($validAccount, ['bank' => str_repeat('a', 81)])]],
            'branch too long' => ['accounts' => [array_merge($validAccount, ['branch' => str_repeat('a', 81)])]],
            'currency invalid' => ['accounts' => [array_merge($validAccount, ['currency' => 'EUR'])]],
            'number too short' => ['accounts' => [array_merge($validAccount, ['account_number' => '123'])],
            ],
            'number non digit' => ['accounts' => [array_merge($validAccount, ['account_number' => '12ab5678'])]],
            'number too long' => ['accounts' => [array_merge($validAccount, ['account_number' => str_repeat('1', 31)])]],
            'holder empty' => ['accounts' => [array_merge($validAccount, ['account_holder' => ''])]],
            'holder too long' => ['accounts' => [array_merge($validAccount, ['account_holder' => str_repeat('a', 101)])]],
            'guide too long' => ['accounts' => [$validAccount], 'guide' => str_repeat('a', 5001)],
        ];

        foreach ($invalidPayloads as $label => $payload) {
            $this->actingAs($admin)
                ->from($editUrl)
                ->put($updateUrl, $payload)
                ->assertSessionHasErrors();
        }

        $tooMany = array_fill(0, 31, $validAccount);
        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, ['accounts' => $tooMany])
            ->assertSessionHasErrors('accounts');

        $this->assertSame(0, ActivityLog::query()->where('action', 'payment_settings_updated')->count());
        $this->assertSame(13, count(PaymentSetting::current()->accountList()));

        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, [
                'accounts' => [
                    [
                        'bank' => '  Bank BRI  ',
                        'branch' => '   ',
                        'currency' => 'usd',
                        'account_number' => '1871-01 000038-30-6',
                        'account_holder' => '  PT. Almira Berkah Abadi  ',
                    ],
                    [
                        'bank' => 'Bank BCA',
                        'branch' => 'CAB SAHARJO',
                        'currency' => '',
                        'account_number' => '0920083188',
                        'account_holder' => 'PT. Almira Berkah Abadi',
                    ],
                ],
                'guide' => "  1. Transfer ke rekening tujuan.\n\n2. Simpan bukti transfer.  ",
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Informasi pembayaran disimpan.');

        $setting = PaymentSetting::current();

        $this->assertSame([
            [
                'bank' => 'Bank BRI',
                'branch' => null,
                'currency' => 'USD',
                'account_number' => '187101000038306',
                'account_holder' => 'PT. Almira Berkah Abadi',
            ],
            [
                'bank' => 'Bank BCA',
                'branch' => 'CAB SAHARJO',
                'currency' => null,
                'account_number' => '0920083188',
                'account_holder' => 'PT. Almira Berkah Abadi',
            ],
        ], $setting->accountList());
        $this->assertSame("1. Transfer ke rekening tujuan.\n\n2. Simpan bukti transfer.", $setting->guideText());
        $this->assertSame($admin->id, $setting->updated_by);

        $log = ActivityLog::query()->where('action', 'payment_settings_updated')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertEquals([
            'accounts_count' => 2,
            'has_guide' => true,
        ], $log->metadata);
        $this->assertStringNotContainsString('187101000038306', json_encode($log->metadata, JSON_THROW_ON_ERROR));

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/payment')
                ->where('paymentInfo.accounts.0.account_number', '187101000038306')
                ->where('paymentInfo.guide', "1. Transfer ke rekening tujuan.\n\n2. Simpan bukti transfer.")
            );
    }

    public function test_public_form_exposes_payment_info_including_embed_and_hides_when_both_empty(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->paymentField(),
        ], 'Form Pembayaran');

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->has('paymentInfo.accounts', 13)
                ->where('paymentInfo.accounts.0.bank', 'Bank Mandiri')
                ->where('paymentInfo.accounts.0.account_number', '1240006318183')
                ->where('paymentInfo.guide', null)
            );

        $this->get(route('forms.fill', ['form' => $form, 'embed' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->has('paymentInfo.accounts', 13)
                ->where('paymentInfo.accounts.0.bank', 'Bank Mandiri')
                ->where('paymentInfo.accounts.0.account_number', '1240006318183')
                ->where('paymentInfo.guide', null)
            );

        $this->actingAs($admin)
            ->put(route('admin.settings.payment.update'), [
                'accounts' => [],
                'guide' => '',
            ])
            ->assertSessionHas('success', 'Informasi pembayaran disimpan.');

        $this->assertSame(['accounts' => [], 'guide' => null], PaymentSetting::current()->publicPayload());

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('paymentInfo', [
                    'accounts' => [],
                    'guide' => null,
                ])
            );

        $submission = $this->createSubmission($admin, $form, ['fld_nama' => 'Budi']);

        $this->actingAs($admin)
            ->get(route('submissions.edit', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/edit')
                ->where('paymentInfo', [
                    'accounts' => [],
                    'guide' => null,
                ])
            );

        $this->actingAs($admin)
            ->get(route('admin.forms.preview', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/preview')
                ->where('paymentInfo', [
                    'accounts' => [],
                    'guide' => null,
                ])
            );
    }

    public function test_payment_info_is_presentation_only_and_cannot_stand_alone_as_answerable(): void
    {
        $admin = User::factory()->admin()->create();

        $form = $this->createFormViaService($admin, 'Form Presentasi Pembayaran');
        $draft = $this->workingDraft($form);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $form), [
            'version_id' => $draft->id,
            'schema' => $this->schemaWithFields([
                $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
                $this->paymentField(),
            ]),
        ])->assertOk();

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $form), [
            'version_id' => $draft->id,
        ])->assertOk()->assertJsonPath('data.form.status', 'published');

        $onlyPresentation = $this->createFormViaService($admin, 'Hanya Pembayaran');
        $onlyDraft = $this->workingDraft($onlyPresentation);
        $onlySchema = $this->schemaWithFields([$this->paymentField()]);

        $this->actingAs($admin)->putJson(route('admin.forms.builder.save', $onlyPresentation), [
            'version_id' => $onlyDraft->id,
            'schema' => $onlySchema,
        ])->assertOk();

        $this->actingAs($admin)->postJson(route('admin.forms.publish', $onlyPresentation), [
            'version_id' => $onlyDraft->id,
        ])->assertUnprocessable();
    }

    public function test_payment_info_is_excluded_from_answers_export_and_import(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->paymentField(),
        ], 'Form Ekspor Pembayaran');

        $this->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => [
                'fld_nama' => 'Budi',
                'fld_pembayaran' => 'Tidak boleh tersimpan',
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('answers');

        $this->assertSame(0, Submission::query()->count());
        $this->assertSame(0, SubmissionRevision::query()->count());

        $this->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Budi'],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $revision = SubmissionRevision::query()->firstOrFail();
        $this->assertSame(['fld_nama' => 'Budi'], $revision->answers);

        $columns = app(SubmissionExporter::class)->columnsForForm($form->id);
        $this->assertSame(
            [['key' => 'nama', 'label' => 'Nama']],
            $columns['fields'],
        );

        $normalized = app(ImportValueNormalizer::class)->normalize($this->paymentField(), 'Budi');
        $this->assertFalse($normalized['ok']);
        $this->assertSame('Tipe field tidak didukung.', $normalized['error']);
    }
}
