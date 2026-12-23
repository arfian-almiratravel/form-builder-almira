<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $form_id
 * @property string|null $name
 * @property string $auth_type
 * @property int|null $google_account_id
 * @property string $spreadsheet_id
 * @property string $sheet_name
 * @property bool $is_active
 * @property bool $export_existing
 * @property int|null $sheet_id
 * @property list<array{key: string, label: string}>|null $field_columns
 * @property int $app_columns_count
 * @property Carbon|null $last_synced_at
 * @property string $sync_status
 * @property int $sync_total
 * @property int $sync_processed
 * @property Carbon|null $sync_started_at
 * @property Carbon|null $sync_finished_at
 * @property string|null $last_error
 * @property Carbon|null $last_error_at
 * @property int $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Form $form
 * @property-read User $creator
 * @property-read User|null $updater
 * @property-read GoogleAccount|null $googleAccount
 * @property-read Collection<int, FormSheetSyncLog> $logs
 */
class FormSheetIntegration extends Model
{
    public const AUTH_SERVICE_ACCOUNT = 'service_account';

    public const AUTH_OAUTH = 'oauth';

    public const STATUS_IDLE = 'idle';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_id',
        'name',
        'auth_type',
        'google_account_id',
        'spreadsheet_id',
        'sheet_name',
        'is_active',
        'export_existing',
        'sheet_id',
        'field_columns',
        'app_columns_count',
        'last_synced_at',
        'sync_status',
        'sync_total',
        'sync_processed',
        'sync_started_at',
        'sync_finished_at',
        'last_error',
        'last_error_at',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'google_account_id' => 'integer',
            'is_active' => 'boolean',
            'export_existing' => 'boolean',
            'sheet_id' => 'integer',
            'field_columns' => 'array',
            'app_columns_count' => 'integer',
            'last_synced_at' => 'datetime',
            'sync_total' => 'integer',
            'sync_processed' => 'integer',
            'sync_started_at' => 'datetime',
            'sync_finished_at' => 'datetime',
            'last_error_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return BelongsTo<GoogleAccount, $this>
     */
    public function googleAccount(): BelongsTo
    {
        return $this->belongsTo(GoogleAccount::class);
    }

    /**
     * @return HasMany<FormSheetSyncLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(FormSheetSyncLog::class);
    }

    public function isOAuth(): bool
    {
        return $this->auth_type === self::AUTH_OAUTH;
    }

    public function displayName(): string
    {
        $name = trim((string) ($this->name ?? ''));

        return $name !== '' ? $name : 'Spreadsheet Utama';
    }

    public function isSyncing(): bool
    {
        return in_array($this->sync_status, [self::STATUS_QUEUED, self::STATUS_RUNNING], true);
    }
}
