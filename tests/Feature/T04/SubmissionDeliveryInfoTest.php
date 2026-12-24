<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionDeliveryInfoTest extends T04TestCase
{
    private function makeForm(User $admin): Form
    {
        return $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Info Pengiriman');
    }

    public function test_guest_submission_stores_delivery_info_and_shows_detail_to_cs(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeForm($admin);
        $ip = '175.158.42.201';
        $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36';
        $pageUrl = 'https://www.umrohalmiratravel.com/form-pendaftaran-haji-plus-2026/';

        $this->withServerVariables([
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => $userAgent,
        ])->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Nama Tamu'],
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => (string) Str::uuid(),
            'page_url' => $pageUrl,
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $submission = Submission::query()->firstOrFail();
        $this->assertNull($submission->created_by);
        $this->assertSame($ip, $submission->submitter_ip);
        $this->assertSame($userAgent, $submission->submitter_user_agent);
        $this->assertSame($pageUrl, $submission->submitter_page_url);

        // Metadata activity log tetap tanpa IP/UA/URL (hanya kolom ip_address log existing).
        $log = ActivityLog::query()->where('action', 'submission_submitted')->firstOrFail();
        $metadataJson = json_encode($log->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($ip, $metadataJson);
        $this->assertStringNotContainsString('umrohalmiratravel', $metadataJson);
        $this->assertStringNotContainsString('Mozilla', $metadataJson);

        // Detail dapat dilihat user dengan akses submission (CS).
        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission.submitter_ip', $ip)
                ->where('submission.submitter_user_agent', $userAgent)
                ->where('submission.submitter_page_url', $pageUrl)
            );
    }

    public function test_logged_in_and_embed_submissions_store_info_and_idempotent_retry_keeps_original(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeForm($admin);
        $key = (string) Str::uuid();
        $pageUrl = route('forms.fill', $form);

        $this->actingAs($cs)
            ->withServerVariables([
                'REMOTE_ADDR' => '10.10.0.5',
                'HTTP_USER_AGENT' => 'InternalBrowser/1.0',
            ])
            ->post(route('forms.submit', $form), [
                'answers' => ['fld_nama' => 'Nama Internal'],
                'idempotency_key' => $key,
                'page_url' => $pageUrl,
            ])->assertRedirect();

        $submission = Submission::query()->firstOrFail();
        $this->assertSame($cs->id, $submission->created_by);
        $this->assertSame('10.10.0.5', $submission->submitter_ip);
        $this->assertSame('InternalBrowser/1.0', $submission->submitter_user_agent);
        $this->assertSame($pageUrl, $submission->submitter_page_url);

        // Retry idempotent dengan header/page_url berbeda tidak menimpa info pengiriman.
        $this->actingAs($cs)
            ->withServerVariables([
                'REMOTE_ADDR' => '203.0.113.99',
                'HTTP_USER_AGENT' => 'OtherBrowser/9.9',
            ])
            ->post(route('forms.submit', $form), [
                'answers' => ['fld_nama' => 'Nama Internal'],
                'idempotency_key' => $key,
                'page_url' => 'https://evil.example/other',
            ])->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHas('info', 'Form ini sudah dikirim sebelumnya.');

        $submission->refresh();
        $this->assertSame('10.10.0.5', $submission->submitter_ip);
        $this->assertSame('InternalBrowser/1.0', $submission->submitter_user_agent);
        $this->assertSame($pageUrl, $submission->submitter_page_url);

        // Submit embed tamu menyimpan page_url halaman induk WordPress.
        auth()->logout();
        $embedPageUrl = 'https://www.umrohalmiratravel.com/diskon-umroh/';

        $this->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.7',
            'HTTP_USER_AGENT' => 'EmbedBrowser/2.0',
        ])->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Nama Embed'],
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => (string) Str::uuid(),
            'embed' => true,
            'page_url' => $embedPageUrl,
        ])->assertRedirect(route('forms.fill', ['form' => $form, 'submitted' => 1, 'embed' => 1]));

        $embedSubmission = Submission::query()->latest('id')->firstOrFail();
        $this->assertNull($embedSubmission->created_by);
        $this->assertSame('198.51.100.7', $embedSubmission->submitter_ip);
        $this->assertSame('EmbedBrowser/2.0', $embedSubmission->submitter_user_agent);
        $this->assertSame($embedPageUrl, $embedSubmission->submitter_page_url);
    }

    public function test_invalid_page_url_and_oversized_user_agent_do_not_block_submission_and_legacy_is_null(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->makeForm($admin);

        $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.55',
            'HTTP_USER_AGENT' => str_repeat('A', 600),
        ])->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Nama Sanitasi'],
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => (string) Str::uuid(),
            'page_url' => 'javascript:alert(1)',
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $submission = Submission::query()->firstOrFail();
        $this->assertSame('203.0.113.55', $submission->submitter_ip);
        $this->assertSame(str_repeat('A', 512), $submission->submitter_user_agent);
        $this->assertNull($submission->submitter_page_url);

        // URL terlalu panjang juga diabaikan tanpa menggagalkan submit.
        $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.56',
            'HTTP_USER_AGENT' => 'ValidUA/1.0',
        ])->post(route('forms.submit', $form), [
            'answers' => ['fld_nama' => 'Nama URL Panjang'],
            'idempotency_key' => (string) Str::uuid(),
            'guest_token' => (string) Str::uuid(),
            'page_url' => 'https://example.com/'.str_repeat('a', 2100),
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $second = Submission::query()->latest('id')->firstOrFail();
        $this->assertNull($second->submitter_page_url);
        $this->assertSame('ValidUA/1.0', $second->submitter_user_agent);

        // Submission lama (direct create) fields null.
        $legacy = $this->createSubmission($cs, $form, ['fld_nama' => 'Legacy']);
        $this->assertNull($legacy->submitter_ip);
        $this->assertNull($legacy->submitter_user_agent);
        $this->assertNull($legacy->submitter_page_url);

        $this->actingAs($cs)
            ->get(route('submissions.show', $legacy))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission.submitter_ip', null)
                ->where('submission.submitter_user_agent', null)
                ->where('submission.submitter_page_url', null)
            );
    }
}
