<?php

namespace Tests\Feature\T03;

use App\Models\File;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\FormArchiver;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class PublicFormTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function publicFields(): array
    {
        return [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => true,
            ]),
            $this->textField('fld_alamat', 'alamat', [
                'label' => 'Alamat',
                'required' => false,
            ]),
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
        ];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @param  array<string, mixed>  $extra
     */
    private function guestSubmit(
        Form $form,
        array $answers,
        string $guestToken,
        string $respondentName = 'Budi Jamaah',
        ?string $idempotencyKey = null,
        array $extra = [],
    ): TestResponse {
        return $this->post(route('forms.submit', $form), array_merge([
            'answers' => $answers,
            'idempotency_key' => $idempotencyKey ?? (string) Str::uuid(),
            'respondent_name' => $respondentName,
            'respondent_contact' => '081234567890',
            'guest_token' => $guestToken,
        ], $extra));
    }

    /**
     * @return list<list<string|null>>
     */
    private function parseCsv(string $content): array
    {
        $stream = fopen('php://temp', 'r+');
        $this->assertNotFalse($stream);
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }

    public function test_guest_can_open_public_form_by_slug_and_internal_pages_stay_protected(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, $this->publicFields(), 'Form Publik Jamaah');
        $draftForm = $this->createFormViaService($admin, 'Form Draft Publik');
        $archived = $this->publishFields($admin, $this->publicFields(), 'Form Arsip Publik');
        app(FormArchiver::class)->archive($archived, $admin);

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('form.slug', 'form-publik-jamaah')
                ->where('draft', null)
                ->where('files', [])
                ->where('submitted', false)
            );

        // URL lama /fill tetap diarahkan ke URL publik kanonik.
        $this->get('/forms/form-publik-jamaah/fill')
            ->assertRedirect('/forms/form-publik-jamaah');

        // Form draft/arsip tetap 404 untuk publik.
        $this->get(route('forms.fill', $draftForm))->assertNotFound();
        $this->get(route('forms.fill', $archived))->assertNotFound();

        // Area internal tetap wajib login.
        $this->get('/forms')->assertRedirect(route('login'));
        $this->get(route('forms.submissions.index', $form))->assertRedirect(route('login'));
        $this->put(route('forms.draft.save', $form), ['answers' => []])->assertRedirect(route('login'));
        $this->get('/submissions')->assertRedirect(route('login'));
        $this->get('/admin/forms/'.$form->slug.'/builder')->assertRedirect(route('login'));
    }

    public function test_guest_can_submit_with_metadata_and_guest_submission_is_visible_internal(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Internal']);
        $form = $this->publishFields($admin, $this->publicFields(), 'Form Pendaftaran Jamaah');
        $guestToken = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

        $response = $this->guestSubmit($form, [
            'fld_nama_lengkap' => 'Jamaah Satu',
            'fld_alamat' => 'Jl. Mawar No. 1',
        ], $guestToken);

        $response->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form berhasil dikirim.');

        $submission = Submission::query()->firstOrFail();
        $this->assertNull($submission->created_by);
        $this->assertSame('Budi Jamaah', $submission->respondent_name);
        $this->assertSame('081234567890', $submission->respondent_contact);
        $this->assertSame($guestToken, $submission->guest_token);

        $revision = SubmissionRevision::query()->firstOrFail();
        $this->assertNull($revision->edited_by);
        $this->assertSame(1, $revision->revision_no);
        Mail::assertNothingQueued();

        // Halaman sukses publik.
        $this->get(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
            );

        // Daftar Semua Submission menampilkan nama pengisi.
        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->where('submissions.data.0.id', $submission->id)
                ->where('submissions.data.0.created_by', ['id' => null, 'name' => 'Budi Jamaah'])
            );

        // Halaman Respons per form menampilkan nama pengisi dan jawaban.
        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/submissions/index')
                ->where('submissions.data.0.created_by', ['id' => null, 'name' => 'Budi Jamaah'])
                ->where('submissions.data.0.values.nama_lengkap', 'Jamaah Satu')
            );

        // Detail submission menampilkan kontak pengisi dan revisi awal tanpa editor user.
        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission.created_by', ['id' => null, 'name' => 'Budi Jamaah'])
                ->where('submission.respondent_contact', '081234567890')
                ->where('revisions.0.edited_by', null)
            );

        // Export memuat kolom pengisi/kontak_pengisi dan nilai jawaban.
        $export = $this->actingAs($cs)->get(route('submissions.export', [
            'form_id' => $form->id,
            'format' => 'csv',
        ]));
        $export->assertOk();
        $rows = $this->parseCsv((string) $export->streamedContent());
        $this->assertSame([
            'submission_id', 'form_version_no', 'pengisi', 'kontak_pengisi', 'submitted_at',
            'current_revision_no', 'last_edited_by', 'last_edited_at',
            'Nama Lengkap', 'Alamat', 'Berkas',
        ], $rows[0]);
        $row = array_combine($rows[0], $rows[1]);
        $this->assertIsArray($row);
        $this->assertSame('Budi Jamaah', $row['pengisi']);
        $this->assertSame('081234567890', $row['kontak_pengisi']);
        $this->assertSame('Jamaah Satu', $row['Nama Lengkap']);
        $this->assertSame('Jl. Mawar No. 1', $row['Alamat']);
    }

    public function test_guest_submit_validation_honeypot_idempotency_and_logged_in_fallback(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Pengisi']);
        $form = $this->publishFields($admin, $this->publicFields(), 'Form Validasi Publik');
        $guestToken = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $answers = ['fld_nama_lengkap' => 'Nama Valid'];

        // Nama pengisi wajib untuk tamu.
        $this->post(route('forms.submit', $form), [
            'answers' => $answers,
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => $guestToken,
        ])->assertSessionHasErrors('respondent_name');

        // guest_token wajib untuk tamu.
        $this->post(route('forms.submit', $form), [
            'answers' => $answers,
            'idempotency_key' => (string) Str::uuid(),
            'respondent_name' => 'Budi',
        ])->assertSessionHasErrors('guest_token');

        // Honeypot menolak pengiriman bot.
        $this->guestSubmit($form, $answers, $guestToken, 'Budi', null, [
            'website' => 'https://spam.example',
        ])->assertSessionHasErrors('website');

        $this->assertSame(0, Submission::query()->count());

        // Idempotency: key yang sama dari tamu yang sama mengembalikan submission yang sudah ada.
        $key = (string) Str::uuid();
        $first = $this->guestSubmit($form, $answers, $guestToken, 'Budi', $key);
        $first->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]));
        $submission = Submission::query()->firstOrFail();

        $second = $this->guestSubmit($form, $answers, $guestToken, 'Budi', $key);
        $second->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertSessionHas('info', 'Form ini sudah dikirim sebelumnya.');

        // Key sama dari tamu lain ditolak.
        $this->guestSubmit($form, $answers, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'Tamu Lain', $key)
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, Submission::query()->count());

        // User login tetap bisa submit tanpa metadata (fallback ke nama user).
        $this->actingAs($cs)->post(route('forms.submit', $form), [
            'answers' => $answers,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect();

        $loggedInSubmission = Submission::query()->latest('id')->firstOrFail();
        $this->assertSame($cs->id, $loggedInSubmission->created_by);
        $this->assertSame('CS Pengisi', $loggedInSubmission->respondent_name);
        $this->assertNull($loggedInSubmission->guest_token);
    }

    public function test_guest_file_upload_ownership_binds_to_guest_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, $this->publicFields(), 'Form Upload Jamaah');
        $version = $this->publishedVersion($form);
        $tokenA = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $tokenB = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';

        $upload = $this->post('/files', [
            'file' => $this->makeUploadedJpeg('ktp-jamaah.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'guest_token' => $tokenA,
        ], ['Accept' => 'application/json']);

        $upload->assertCreated();
        $file = File::query()->firstOrFail();
        $this->assertNull($file->uploaded_by);
        $this->assertSame($tokenA, $file->guest_token);
        $this->assertStringContainsString('/guest-files/'.$file->id.'?', (string) $upload->json('data.file.preview_url'));

        // Tamu dengan token berbeda tidak boleh memakai file milik tamu lain.
        $this->guestSubmit($form, [
            'fld_nama_lengkap' => 'Tamu B',
            'fld_berkas' => [(string) $file->id],
        ], $tokenB)->assertSessionHasErrors('answers.fld_berkas');

        $this->assertSame(0, Submission::query()->count());
        $this->assertNull($file->refresh()->submission_id);

        // Tamu pemilik file dapat submit dan file terikat ke submission.
        $this->guestSubmit($form, [
            'fld_nama_lengkap' => 'Tamu A',
            'fld_berkas' => [(string) $file->id],
        ], $tokenA)->assertSessionHasNoErrors();

        $submission = Submission::query()->firstOrFail();
        $this->assertSame($submission->id, $file->refresh()->submission_id);
        $this->assertNull($submission->created_by);

        // Tamu tidak boleh mengunggah untuk submission yang sudah ada.
        $this->post('/files', [
            'file' => $this->makeUploadedJpeg('lain.jpg'),
            'field_id' => 'fld_berkas',
            'form_version_id' => $version->id,
            'submission_id' => $submission->id,
            'guest_token' => $tokenA,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('submission_id');
    }

    public function test_internal_user_can_edit_guest_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create(['name' => 'CS Editor']);
        $form = $this->publishFields($admin, $this->publicFields(), 'Form Edit Publik');
        $guestToken = 'ffffffff-ffff-4fff-8fff-ffffffffffff';

        $this->guestSubmit($form, [
            'fld_nama_lengkap' => 'Nama Awal',
            'fld_alamat' => 'Alamat Awal',
        ], $guestToken)->assertSessionHasNoErrors();

        $submission = Submission::query()->firstOrFail();

        $this->actingAs($cs)
            ->put(route('submissions.update', $submission), [
                'answers' => [
                    'fld_nama_lengkap' => 'Nama Diperbaiki CS',
                    'fld_alamat' => 'Alamat Awal',
                ],
                'base_revision_no' => 1,
                'change_reason' => 'Koreksi CS',
            ])
            ->assertRedirect(route('submissions.show', $submission));

        $submission->refresh();
        $this->assertSame(2, $submission->current_revision_no);
        $this->assertSame($cs->id, $submission->last_edited_by);

        $latestRevision = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', 2)
            ->firstOrFail();
        $this->assertSame($cs->id, $latestRevision->edited_by);
        $this->assertSame('Nama Diperbaiki CS', $latestRevision->answers['fld_nama_lengkap'] ?? null);
    }
}
