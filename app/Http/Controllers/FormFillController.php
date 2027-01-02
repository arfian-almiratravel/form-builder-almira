<?php

namespace App\Http\Controllers;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Http\Requests\SaveDraftRequest;
use App\Http\Requests\SubmitFormRequest;
use App\Models\File;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\PaymentSetting;
use App\Models\SocialMediaSetting;
use App\Models\SubmissionDraft;
use App\Models\User;
use App\Services\DraftService;
use App\Services\FileStorageService;
use App\Services\FormEmbedService;
use App\Services\FormSchemaReader;
use App\Services\GoogleTagManagerService;
use App\Services\MetaPixelService;
use App\Services\SubmissionService;
use App\Support\Iso8601;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FormFillController extends Controller
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly GoogleTagManagerService $gtm,
        private readonly MetaPixelService $metaPixel,
        private readonly FormEmbedService $embed,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->actor($request);

        $forms = Form::query()
            ->where('status', FormStatus::Published->value)
            ->whereNotNull('current_version_id')
            ->with(['currentVersion', 'category'])
            ->withCount('submissions')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $drafts = SubmissionDraft::query()
            ->where('user_id', $user->id)
            ->whereIn('form_id', $forms->pluck('id')->all())
            ->get()
            ->keyBy('form_id');

        $payload = [];

        foreach ($forms as $form) {
            $published = $form->currentVersion;

            if ($published === null || $published->status !== FormVersionStatus::Published) {
                continue;
            }

            $draft = $drafts->get($form->id);

            $payload[] = [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'description' => $form->description,
                'category' => [
                    'id' => $form->category->id,
                    'name' => $form->category->name,
                ],
                'published_version_no' => $published->version_no,
                'published_revision_no' => $published->revision_no ?? 1,
                'submissions_count' => (int) ($form->submissions_count ?? 0),
                'draft' => $draft !== null ? [
                    'updated_at' => Iso8601::utcRequired($draft->updated_at),
                ] : null,
            ];
        }

        return Inertia::render('forms/index', [
            'forms' => $payload,
        ]);
    }

    public function fill(
        Request $request,
        Form $form,
        DraftService $drafts,
        FileStorageService $fileStorage,
    ): Response {
        $this->ensureFillable($form);
        $published = $this->publishedVersion($form);
        $embed = $request->boolean('embed');
        $user = $embed ? null : $request->user();
        $submitted = $request->boolean('submitted');
        $migration = ['draft' => null, 'migrated' => false];
        $draftPayload = null;
        $filesPayload = [];
        $referencedFileIds = [];

        if ($user instanceof User) {
            $migration = $drafts->migrateIfNeeded($form, $published, $user);
            $draft = $migration['draft'];

            if ($draft !== null) {
                /** @var array<string, mixed> $answers */
                $answers = $draft->answers;

                $draftPayload = [
                    'answers' => (object) $answers,
                    'updated_at' => Iso8601::utcRequired($draft->updated_at),
                ];

                $referencedFileIds = $this->referencedFileIds($answers, $published->schema);
            }

            if ($referencedFileIds !== []) {
                $files = File::query()
                    ->whereIn('id', $referencedFileIds)
                    ->where('uploaded_by', $user->id)
                    ->whereNull('submission_id')
                    ->get();

                foreach ($files as $file) {
                    $filesPayload[(string) $file->id] = $fileStorage->meta($file);
                }
            }
        }

        $gtmSubmittedEvent = $user === null && ! $embed
            ? $request->session()->pull('gtm_submitted_event')
            : null;
        $metaPixelSubmittedEvent = $user === null && ! $embed
            ? $request->session()->pull('meta_pixel_submitted_event')
            : null;
        $embedSubmittedEvent = $embed
            ? $this->embed->normalizeSubmittedEvent(
                $form,
                $request->session()->pull('embed_submitted_event'),
            )
            : null;

        return Inertia::render('forms/fill', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
            ],
            'socialLinks' => $embed ? [] : SocialMediaSetting::current()->links(),
            'paymentInfo' => PaymentSetting::current()->publicPayload(),
            'version' => [
                'id' => $published->id,
                'version_no' => $published->version_no,
                'schema' => $published->schema,
            ],
            'draft' => $draftPayload,
            'files' => $filesPayload === [] ? (object) [] : $filesPayload,
            'upgradeNotice' => $migration['migrated'] ? DraftService::UPGRADE_NOTICE : null,
            'submitted' => $submitted,
            'embed' => $embed
                ? [
                    'submitted_event' => $embedSubmittedEvent,
                    'meta_submit_event' => $this->metaPixel->submitEvent($form),
                ]
                : null,
            'gtm' => $user === null && ! $embed
                ? $this->gtm->fillProps($form, $submitted, $gtmSubmittedEvent)
                : null,
            'metaPixel' => $user === null && ! $embed
                ? $this->metaPixel->fillProps($form, $submitted, $metaPixelSubmittedEvent)
                : null,
        ]);
    }

    public function submitEmbed(SubmitFormRequest $request, Form $form, SubmissionService $submissions): JsonResponse
    {
        $this->ensureFillable($form);
        $this->publishedVersion($form);

        $validated = $request->validated();
        $answers = is_array($validated['answers'] ?? null) ? $validated['answers'] : [];
        $idempotencyKey = (string) $validated['idempotency_key'];
        $guestTokenValue = $validated['guest_token'] ?? null;

        if (! is_string($guestTokenValue) || $guestTokenValue === '') {
            throw ValidationException::withMessages([
                'guest_token' => ['Token pengisi tidak valid.'],
            ]);
        }

        $rawPageUrl = $request->input('page_url');
        $pageUrl = is_string($rawPageUrl) ? $rawPageUrl : null;

        $result = $submissions->submit(
            $form,
            null,
            $answers,
            $idempotencyKey,
            $request->ip(),
            strtolower($guestTokenValue),
            $request->userAgent(),
            $pageUrl,
        );

        $created = $result['status'] === 'created';

        return response()->json([
            'data' => [
                'status' => $result['status'],
                'submission_id' => $result['submission']->id,
                'submitted_event' => $created ? $this->embed->submittedEvent($form) : null,
            ],
        ]);
    }

    public function saveDraft(SaveDraftRequest $request, Form $form, DraftService $drafts): RedirectResponse|JsonResponse
    {
        $this->ensureFillable($form);
        $published = $this->publishedVersion($form);
        $user = $this->actor($request);

        $validated = $request->validated();
        $answers = is_array($validated['answers'] ?? null) ? $validated['answers'] : [];

        $draft = $drafts->saveDraft($form, $published, $user, $answers);

        if ($request->expectsJson()) {
            /** @var array<string, mixed> $savedAnswers */
            $savedAnswers = $draft->answers;

            return response()
                ->json([
                    'data' => [
                        'draft' => [
                            'answers' => $savedAnswers === [] ? (object) [] : $savedAnswers,
                            'updated_at' => Iso8601::utcRequired($draft->updated_at ?? Carbon::now('UTC')),
                        ],
                    ],
                ])
                ->header('Cache-Control', 'no-store, private');
        }

        return redirect()->back()->with('success', 'Draft tersimpan.');
    }

    public function submit(
        SubmitFormRequest $request,
        Form $form,
        SubmissionService $submissions,
    ): RedirectResponse {
        $this->ensureFillable($form);
        $this->publishedVersion($form);
        $embed = $request->boolean('embed');
        $user = $request->user();
        $actor = ! $embed && $user instanceof User ? $user : null;

        $validated = $request->validated();
        $answers = is_array($validated['answers'] ?? null) ? $validated['answers'] : [];
        $idempotencyKey = (string) $validated['idempotency_key'];
        $guestToken = null;

        if ($actor === null) {
            $guestTokenValue = $validated['guest_token'] ?? null;

            if (! is_string($guestTokenValue) || $guestTokenValue === '') {
                throw ValidationException::withMessages([
                    'guest_token' => ['Token pengisi tidak valid.'],
                ]);
            }

            $guestToken = strtolower($guestTokenValue);
        }

        $rawPageUrl = $request->input('page_url');
        $pageUrl = is_string($rawPageUrl) ? $rawPageUrl : null;

        $result = $submissions->submit(
            $form,
            $actor,
            $answers,
            $idempotencyKey,
            $request->ip(),
            $guestToken,
            $request->userAgent(),
            $pageUrl,
        );

        if ($actor === null) {
            if ($result['status'] === 'created') {
                if ($embed) {
                    $request->session()->flash(
                        'embed_submitted_event',
                        $this->embed->submittedEvent($form),
                    );
                } else {
                    if ($this->gtm->isConfigured($form)) {
                        $request->session()->flash('gtm_submitted_event', $this->gtm->submittedEvent($form));
                    }

                    if ($this->metaPixel->isConfigured($form)) {
                        $request->session()->flash('meta_pixel_submitted_event', $this->metaPixel->submittedEvent($form));
                    }
                }
            }

            $redirectParams = ['form' => $form, 'submitted' => 1];

            if ($embed) {
                $redirectParams['embed'] = 1;
            }

            return redirect()
                ->route('forms.fill', $redirectParams)
                ->with(
                    $result['status'] === 'existing' ? 'info' : 'success',
                    $result['status'] === 'existing'
                        ? 'Form ini sudah dikirim sebelumnya.'
                        : 'Form berhasil dikirim.',
                );
        }

        $submission = $result['submission'];

        if ($result['status'] === 'existing') {
            return redirect()
                ->route('submissions.show', $submission)
                ->with('info', 'Form ini sudah dikirim sebelumnya.');
        }

        return redirect()
            ->route('submissions.show', $submission)
            ->with('success', 'Form berhasil dikirim.');
    }

    private function ensureFillable(Form $form): void
    {
        if ($form->status !== FormStatus::Published) {
            abort(404);
        }
    }

    private function publishedVersion(Form $form): FormVersion
    {
        if ($form->status !== FormStatus::Published || $form->current_version_id === null) {
            abort(404);
        }

        $version = $form->currentVersion()->first();

        if ($version === null || $version->status !== FormVersionStatus::Published) {
            abort(404);
        }

        return $version;
    }

    /**
     * @param  array<string, mixed>  $answers
     * @param  array<array-key, mixed>  $schema
     * @return list<int>
     */
    private function referencedFileIds(array $answers, array $schema): array
    {
        $ids = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::FileUpload) {
                continue;
            }

            $value = $answers[$fieldId] ?? null;

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                    $ids[] = (int) $item;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
