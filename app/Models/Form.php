<?php

namespace App\Models;

use App\Enums\FormStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $category_id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property FormStatus $status
 * @property bool $gtm_enabled
 * @property string|null $gtm_container_id
 * @property bool $meta_pixel_enabled
 * @property string|null $meta_pixel_id
 * @property string $meta_pixel_submit_event
 * @property bool $telegram_enabled
 * @property array<array-key, mixed>|null $telegram_recipients
 * @property int|null $current_version_id
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read FormVersion|null $currentVersion
 * @property-read FormCategory $category
 * @property-read User $creator
 */
class Form extends Model
{
    /**
     * Segmen root-level yang tidak boleh dipakai sebagai slug form karena
     * bertabrakan dengan route statis/aplikasi (URL publik kanonik /{slug}).
     *
     * @var list<string>
     */
    public const RESERVED_SLUGS = [
        'login',
        'logout',
        'register',
        'forgot-password',
        'reset-password',
        'email',
        'verify-email',
        'confirm-password',
        'password',
        'user',
        'two-factor',
        'invitation',
        'forms',
        'submissions',
        'admin',
        'settings',
        'embed',
        'files',
        'form-assets',
        'regions',
        'guest-files',
        'up',
        'build',
        'storage',
        'sanctum',
        'api',
        'home',
        'dashboard',
        'livewire',
        '_ignition',
        'telescope',
        'horizon',
        'broadcasting',
        'vendor',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'n8n_secret',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'name',
        'description',
        'status',
        'gtm_enabled',
        'gtm_container_id',
        'meta_pixel_enabled',
        'meta_pixel_id',
        'meta_pixel_submit_event',
        'telegram_enabled',
        'telegram_recipients',
        'n8n_enabled',
        'n8n_webhook_url',
        'n8n_secret',
        'current_version_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'status' => FormStatus::class,
            'gtm_enabled' => 'boolean',
            'meta_pixel_enabled' => 'boolean',
            'telegram_enabled' => 'boolean',
            'telegram_recipients' => 'array',
            'n8n_enabled' => 'boolean',
            'n8n_secret' => 'encrypted',
            'current_version_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Form $form): void {
            $slug = $form->getAttribute('slug');

            if (! is_string($slug) || $slug === '') {
                $form->setAttribute('slug', static::uniqueSlugFor((string) $form->name));
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Buat slug unik dari judul form (lowercase, huruf/angka/tanda hubung).
     * Judul duplikat mendapat akhiran -2, -3, dst.
     */
    public static function uniqueSlugFor(string $name): string
    {
        $base = trim(Str::slug($name), '-');

        if ($base === '') {
            $base = 'form';
        }

        $base = Str::limit($base, 100, '');

        if (static::isReservedSlug($base)) {
            $base .= '-form';
        }

        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    public static function isReservedSlug(string $slug): bool
    {
        return in_array(strtolower(trim($slug)), self::RESERVED_SLUGS, true);
    }

    /**
     * Pola regex parameter slug untuk route publik root-level `GET /{form}`.
     */
    public static function routeSlugPattern(): string
    {
        $reserved = implode('|', array_map(
            static fn (string $slug): string => preg_quote($slug, '/'),
            self::RESERVED_SLUGS,
        ));

        return '(?!(?:'.$reserved.')(?:$|/))[a-z0-9]+(?:-[a-z0-9]+)*';
    }

    /**
     * @return BelongsTo<FormCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FormCategory::class, 'category_id');
    }

    /**
     * @return HasMany<FormVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class)->orderBy('version_no');
    }

    /**
     * @return BelongsTo<FormVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<N8nDelivery, $this>
     */
    public function n8nDeliveries(): HasMany
    {
        return $this->hasMany(N8nDelivery::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<FormAsset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(FormAsset::class)->orderBy('id');
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /**
     * @return HasMany<SubmissionImport, $this>
     */
    public function submissionImports(): HasMany
    {
        return $this->hasMany(SubmissionImport::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<FormSheetIntegration, $this>
     */
    public function googleSheetIntegrations(): HasMany
    {
        return $this->hasMany(FormSheetIntegration::class)->orderBy('id');
    }

    /**
     * @return HasMany<GoogleAccount, $this>
     */
    public function googleAccounts(): HasMany
    {
        return $this->hasMany(GoogleAccount::class)->orderBy('id');
    }
}
