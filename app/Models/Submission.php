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
 * @property string|null $respondent_name
 * @property string|null $respondent_contact
 * @property string|null $guest_token
 * @property Carbon $submitted_at
 * @property int $current_revision_no
 * @property int|null $last_edited_by
 * @property Carbon|null $last_edited_at
 * @property string $idempotency_key
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Form $form
 * @property-read FormVersion $formVersion
 * @property-read User|null $creator
 * @property-read User|null $lastEditor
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
        'respondent_name',
        'respondent_contact',
        'guest_token',
        'submitted_at',
        'current_revision_no',
        'last_edited_by',
        'last_edited_at',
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
     * Nama pengisi yang ditampilkan di daftar/detail/export: metadata
     * pengisi publik, fallback ke nama user pembuat (submission lama).
     */
    public function respondentDisplayName(): string
    {
        $name = is_string($this->respondent_name) ? trim($this->respondent_name) : '';

        if ($name !== '') {
            return $name;
        }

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
