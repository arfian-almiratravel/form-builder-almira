<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $form_id
 * @property int $form_version_id
 * @property int|null $created_by
 * @property string|null $guest_token
 * @property string|null $submitter_ip
 * @property string|null $submitter_user_agent
 * @property string|null $submitter_page_url
 * @property Carbon $submitted_at
 * @property int $current_revision_no
 * @property int|null $last_edited_by
 * @property Carbon|null $last_edited_at
 * @property Carbon|null $recorded_at
 * @property int|null $recorded_by
 * @property int|null $submission_import_id
 * @property string|null $import_source_id
 * @property string $idempotency_key
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Form $form
 * @property-read FormVersion $formVersion
 * @property-read User|null $creator
 * @property-read User|null $lastEditor
 * @property-read User|null $recorder
 * @property-read SubmissionImport|null $submissionImport
 * @property-read Collection<int, SubmissionRevision> $revisions
 * @property-read Collection<int, File> $files
 */
class Submission extends Model
{
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_id',
        'form_version_id',
        'created_by',
        'guest_token',
        'submitter_ip',
        'submitter_user_agent',
        'submitter_page_url',
        'submitted_at',
        'current_revision_no',
        'last_edited_by',
        'last_edited_at',
        'recorded_at',
        'recorded_by',
        'submission_import_id',
        'import_source_id',
        'idempotency_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'form_version_id' => 'integer',
            'created_by' => 'integer',
            'submitted_at' => 'datetime',
            'current_revision_no' => 'integer',
            'last_edited_by' => 'integer',
            'last_edited_at' => 'datetime',
            'recorded_at' => 'datetime',
            'recorded_by' => 'integer',
            'submission_import_id' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * @return BelongsTo<FormVersion, $this>
     */
    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Nama yang ditampilkan di daftar/detail/export: nama user pembuat
     * (submission login), atau "Publik" untuk pengisi tanpa login.
     */
    public function respondentDisplayName(): string
    {
        $creatorName = $this->creator?->name;

        if (is_string($creatorName) && trim($creatorName) !== '') {
            return $creatorName;
        }

        return 'Publik';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_edited_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<SubmissionImport, $this>
     */
    public function submissionImport(): BelongsTo
    {
        return $this->belongsTo(SubmissionImport::class);
    }

    public function isRecorded(): bool
    {
        return $this->recorded_at !== null;
    }

    /**
     * @return HasMany<SubmissionRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(SubmissionRevision::class)->orderBy('revision_no');
    }

    /**
     * @return HasMany<File, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(File::class)->orderBy('id');
    }
}
