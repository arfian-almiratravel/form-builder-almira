<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\FormTemplate;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Support\Iso8601;
use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class ActivityHistoryService
{
    public const SUBJECT_FORM = 'form';

    public const SUBJECT_SUBMISSION = 'submission';

    public const SUBJECT_USER = 'user';

    public const SUBJECT_ROLE = 'role';

    public const SUBJECT_TEMPLATE = 'template';

    /**
     * @var array<string, class-string>
     */
    private const SUBJECT_CLASSES = [
        self::SUBJECT_FORM => Form::class,
        self::SUBJECT_SUBMISSION => Submission::class,
        self::SUBJECT_USER => User::class,
        self::SUBJECT_ROLE => Role::class,
        self::SUBJECT_TEMPLATE => FormTemplate::class,
    ];

    /**
     * @var array<string, string>
     */
    private const SUBJECT_LABELS = [
        self::SUBJECT_FORM => 'Form',
        self::SUBJECT_SUBMISSION => 'Submission',
        self::SUBJECT_USER => 'Pengguna',
        self::SUBJECT_ROLE => 'Role',
        self::SUBJECT_TEMPLATE => 'Template',
    ];

    /**
     * @var array<string, string>
     */
    private const ACTION_LABELS = [
        'form_created' => 'Membuat form',
        'form_draft_saved' => 'Menyimpan draft form',
        'form_category_changed' => 'Mengubah kategori form',
        'form_published' => 'Mempublikasikan form',
        'form_archived' => 'Mengarsipkan form',
        'form_deleted' => 'Menghapus form',
        'form_asset_uploaded' => 'Mengunggah aset form',
        'template_created' => 'Membuat template',
        'template_used' => 'Memakai template',
        'template_updated' => 'Memperbarui template',
        'template_deleted' => 'Menghapus template',
        'submission_submitted' => 'Mengirim submission',
        'submission_edited' => 'Mengedit submission',
        'submission_recorded' => 'Menandai sudah dicatat',
        'submission_unrecorded' => 'Menandai belum dicatat',
        'submission_deleted' => 'Menghapus submission',
        'submission_restored' => 'Memulihkan submission',
        'submission_exported' => 'Mengekspor submission',
        'user_created' => 'Membuat pengguna',
        'user_updated' => 'Memperbarui pengguna',
        'user_deactivated' => 'Menonaktifkan pengguna',
        'user_invitation_sent' => 'Mengirim undangan',
        'user_invitation_resent' => 'Mengirim ulang undangan',
        'user_invitation_accepted' => 'Menerima undangan',
        'user_invitation_cancelled' => 'Membatalkan undangan',
        'user_invitation_email_failed' => 'Email undangan gagal',
        'role_created' => 'Membuat role',
        'role_updated' => 'Memperbarui role',
        'role_deleted' => 'Menghapus role',
        'email_queued' => 'Menjadwalkan email',
        'email_failed' => 'Email gagal dijadwalkan',
        'form_sheet_synced' => 'Sinkronisasi Google Sheets',
        'form_sheet_sync_started' => 'Mulai sinkronisasi Google Sheets',
        'form_sheet_sync_completed' => 'Sinkronisasi Google Sheets selesai',
        'form_sheet_sync_failed' => 'Sinkronisasi Google Sheets gagal',
        'form_gtm_updated' => 'Memperbarui integrasi Google Tag Manager',
        'form_meta_pixel_updated' => 'Memperbarui integrasi Meta Pixel',
        'telegram_bot_updated' => 'Memperbarui bot Telegram',
        'telegram_bot_status_updated' => 'Mengubah status bot Telegram',
        'telegram_bot_deleted' => 'Menghapus bot Telegram',
        'form_telegram_updated' => 'Memperbarui integrasi Telegram',
        'form_n8n_updated' => 'Memperbarui integrasi n8n',
        'social_media_updated' => 'Memperbarui sosial media',
        'payment_settings_updated' => 'Memperbarui informasi pembayaran',
        'two_factor_enabled' => 'Mengaktifkan 2FA',
        'two_factor_switched' => 'Mengganti metode 2FA',
        'two_factor_disabled' => 'Menonaktifkan 2FA',
        'two_factor_recovery_used' => 'Memakai recovery code 2FA',
        'two_factor_recovery_regenerated' => 'Membuat ulang recovery code 2FA',
        'two_factor_reset' => 'Mereset 2FA pengguna',
        'two_factor_email_failed' => 'Email kode 2FA gagal',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function timelineFor(Form|Submission $subject, ?User $viewer = null, int $limit = 50): array
    {
        $logs = ActivityLog::query()
            ->with(['user:id,name'])
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (int) $subject->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $this->presentMany($logs, $viewer);
    }

    /**
     * @param  array<array-key, ActivityLog>|EloquentCollection<int, ActivityLog>  $logs
     * @return list<array<string, mixed>>
     */
    public function presentMany(array|EloquentCollection $logs, ?User $viewer = null): array
    {
        $items = $logs instanceof EloquentCollection ? $logs->all() : array_values($logs);

        if ($items === []) {
            return [];
        }

        $formIds = [];
        $submissionIds = [];
        $userIds = [];
        $roleIds = [];
        $templateIds = [];

        foreach ($items as $log) {
            $id = $log->subject_id;

            if ($id === null) {
                continue;
            }

            if ($log->subject_type === Form::class) {
                $formIds[$id] = true;
            } elseif ($log->subject_type === Submission::class) {
                $submissionIds[$id] = true;
            } elseif ($log->subject_type === User::class) {
                $userIds[$id] = true;
            } elseif ($log->subject_type === Role::class) {
                $roleIds[$id] = true;
            } elseif ($log->subject_type === FormTemplate::class) {
                $templateIds[$id] = true;
            }
        }

        $forms = $formIds === []
            ? collect()
            : Form::query()->whereIn('id', array_keys($formIds))->get(['id', 'slug', 'name'])->keyBy('id');

        $submissions = $submissionIds === []
            ? collect()
            : Submission::withTrashed()
                ->with(['form:id,name'])
                ->whereIn('id', array_keys($submissionIds))
                ->get(['id', 'form_id'])
                ->keyBy('id');

        $users = $userIds === []
            ? collect()
            : User::query()->whereIn('id', array_keys($userIds))->get(['id', 'name'])->keyBy('id');

        $roles = $roleIds === []
            ? collect()
            : Role::query()->whereIn('id', array_keys($roleIds))->get(['id', 'name', 'slug'])->keyBy('id');

        $templates = $templateIds === []
            ? collect()
            : FormTemplate::query()->whereIn('id', array_keys($templateIds))->get(['id', 'name'])->keyBy('id');

        $canManageForms = $viewer?->hasPermission(PermissionCatalog::FORMS_MANAGE) ?? false;
        $canViewSubmissions = $viewer?->hasAnyPermission([
            PermissionCatalog::SUBMISSIONS_VIEW,
            PermissionCatalog::SUBMISSIONS_DELETE,
        ]) ?? false;
        $canManageUsers = $viewer?->hasPermission(PermissionCatalog::USERS_MANAGE) ?? false;
        $canManageRoles = $viewer?->hasPermission(PermissionCatalog::ROLES_MANAGE) ?? false;
        $canManageTemplates = $viewer?->hasPermission(PermissionCatalog::FORMS_TEMPLATES_MANAGE) ?? false;

        $entries = [];

        foreach ($items as $log) {
            $metadata = $this->metadataArray($log);
            $subjectType = $this->subjectTypeForClass($log->subject_type);
            $subjectId = $log->subject_id;
            $subjectLabel = null;
            $subjectUrl = null;

            if ($subjectType === self::SUBJECT_FORM && $subjectId !== null) {
                $form = $forms->get($subjectId);
                $subjectLabel = $form instanceof Form
                    ? $form->name
                    : $this->metadataString($metadata, 'form_name') ?? 'Form #'.$subjectId;
                $subjectUrl = $form instanceof Form && $canManageForms
                    ? '/admin/forms/'.$form->slug.'/builder'
                    : null;
            } elseif ($subjectType === self::SUBJECT_SUBMISSION && $subjectId !== null) {
                $submission = $submissions->get($subjectId);
                $formName = $submission instanceof Submission
                    ? $submission->form->name
                    : 'Form';
                $subjectLabel = $submission instanceof Submission
                    ? 'Submission #'.$submission->id.' — '.$formName
                    : 'Submission #'.$subjectId;
                $subjectUrl = $canViewSubmissions ? '/submissions/'.$subjectId : null;
            } elseif ($subjectType === self::SUBJECT_USER && $subjectId !== null) {
                $user = $users->get($subjectId);
                $subjectLabel = $user instanceof User
                    ? 'Pengguna: '.$user->name
                    : 'Pengguna #'.$subjectId;
                $subjectUrl = $canManageUsers ? '/admin/users' : null;
            } elseif ($subjectType === self::SUBJECT_ROLE && $subjectId !== null) {
                $role = $roles->get($subjectId);
                $roleLabel = $role instanceof Role
                    ? $role->name
                    : ($this->metadataString($metadata, 'role') ?? (string) $subjectId);
                $subjectLabel = 'Role: '.$roleLabel;
                $subjectUrl = $canManageRoles ? '/admin/roles' : null;
            } elseif ($subjectType === self::SUBJECT_TEMPLATE && $subjectId !== null) {
                $template = $templates->get($subjectId);
                $templateName = $template instanceof FormTemplate
                    ? $template->name
                    : ($this->metadataString($metadata, 'name') ?? (string) $subjectId);
                $subjectLabel = 'Template: '.$templateName;
                $subjectUrl = $canManageTemplates ? '/admin/templates' : null;
            }

            $actorName = $log->user?->name;
            $actorId = $log->user?->id;

            if ($actorName === null) {
                $actorName = $log->action === 'submission_submitted'
                    ? 'Pengunjung publik'
                    : 'Sistem';
            }

            $entries[] = [
                'id' => $log->id,
                'action' => $log->action,
                'action_label' => $this->actionLabel($log->action),
                'summary' => $this->summary($log, $metadata),
                'actor' => [
                    'id' => $actorId,
                    'name' => $actorName,
                ],
                'created_at' => Iso8601::utcRequired($log->created_at ?? Carbon::now('UTC')),
                'subject_type' => $subjectType,
                'subject_type_label' => $subjectType !== null ? (self::SUBJECT_LABELS[$subjectType] ?? null) : null,
                'subject_label' => $subjectLabel,
                'subject_url' => $subjectUrl,
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function subjectTypeOptions(): array
    {
        $options = [];

        foreach (self::SUBJECT_LABELS as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function subjectTypeValues(): array
    {
        return array_keys(self::SUBJECT_CLASSES);
    }

    public function subjectClassFor(string $slug): ?string
    {
        return self::SUBJECT_CLASSES[$slug] ?? null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function actionOptions(): array
    {
        $actions = ActivityLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->map(static fn (mixed $action): string => (string) $action)
            ->all();

        $values = array_values(array_unique(array_merge(array_keys(self::ACTION_LABELS), $actions)));
        $options = [];

        foreach ($values as $action) {
            $options[] = [
                'value' => $action,
                'label' => $this->actionLabel($action),
            ];
        }

        usort($options, static fn (array $left, array $right): int => strcmp($left['label'], $right['label']));

        return $options;
    }

    public function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? Str::headline($action);
    }

    public function subjectTypeForClass(?string $subjectType): ?string
    {
        if ($subjectType === null) {
            return null;
        }

        foreach (self::SUBJECT_CLASSES as $slug => $class) {
            if ($subjectType === $class) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function summary(ActivityLog $log, array $metadata): string
    {
        $action = $log->action;

        return match ($action) {
            'form_created' => ($templateId = $this->metadataInt($metadata, 'template_id')) !== null
                ? "Form dibuat dari template #{$templateId}."
                : 'Form dibuat sebagai draft.',
            'form_draft_saved' => $this->draftSavedSummary($metadata),
            'form_category_changed' => $this->categoryChangedSummary($metadata),
            'form_published' => $this->publishedSummary($metadata),
            'form_archived' => 'Form diarsipkan.',
            'form_deleted' => ($name = $this->metadataString($metadata, 'form_name')) !== null
                ? "Form \"{$name}\" dihapus permanen."
                : 'Form draft dihapus permanen.',
            'form_asset_uploaded' => ($assetId = $this->metadataInt($metadata, 'asset_id')) !== null
                ? "Aset gambar #{$assetId} diunggah."
                : 'Aset gambar diunggah.',
            'template_created' => $this->templateCreatedSummary($metadata),
            'template_used' => ($formId = $this->metadataInt($metadata, 'form_id')) !== null
                ? "Template dipakai untuk membuat form #{$formId}."
                : 'Template dipakai untuk membuat form baru.',
            'template_updated' => $this->changedFieldsSummary('Template diperbarui', $this->metadataStringList($metadata, 'changed_fields'), [
                'name' => 'nama',
                'description' => 'deskripsi',
            ]),
            'template_deleted' => ($name = $this->metadataString($metadata, 'name')) !== null
                ? "Template \"{$name}\" dihapus."
                : 'Template dihapus.',
            'submission_submitted' => 'Submission dikirim (revisi 1).',
            'submission_edited' => ($revision = $this->metadataInt($metadata, 'revision_no')) !== null
                ? "Perubahan tersimpan sebagai revisi {$revision}."
                : 'Submission diedit.',
            'submission_recorded' => 'Submission ditandai sudah dicatat.',
            'submission_unrecorded' => 'Submission ditandai belum dicatat.',
            'submission_deleted' => 'Submission dipindahkan ke sampah.',
            'submission_restored' => 'Submission dipulihkan dari sampah.',
            'submission_exported' => $this->exportSummary($metadata),
            'user_created' => $this->userCreatedSummary($metadata),
            'user_updated' => $this->changedFieldsSummary('Data pengguna diperbarui', $this->metadataStringList($metadata, 'changed_fields'), [
                'name' => 'nama',
                'email' => 'email',
                'role' => 'role',
                'is_active' => 'status',
            ]),
            'user_deactivated' => 'Pengguna dinonaktifkan.',
            'user_invitation_sent' => 'Email undangan dikirim.',
            'user_invitation_resent' => 'Email undangan dikirim ulang.',
            'user_invitation_accepted' => 'Undangan diterima dan password dibuat.',
            'user_invitation_cancelled' => 'Undangan yang belum diterima dibatalkan.',
            'user_invitation_email_failed' => 'Email undangan gagal dijadwalkan.',
            'role_created' => ($count = count($this->metadataStringList($metadata, 'permission_keys'))) > 0
                ? "Role dibuat dengan {$count} permission."
                : 'Role dibuat tanpa permission.',
            'role_updated' => $this->changedFieldsSummary('Role diperbarui', $this->metadataStringList($metadata, 'changed_fields'), [
                'name' => 'nama',
                'description' => 'deskripsi',
                'permissions' => 'permission',
            ]),
            'role_deleted' => ($slug = $this->metadataString($metadata, 'role')) !== null
                ? "Role \"{$slug}\" dihapus."
                : 'Role dihapus.',
            'email_queued' => 'Email konfirmasi submission dijadwalkan.',
            'email_failed' => 'Email konfirmasi submission gagal dijadwalkan.',
            'form_sheet_synced' => $this->sheetSyncedSummary($metadata),
            'form_sheet_sync_started' => ($total = $this->metadataInt($metadata, 'sync_total')) !== null
                ? "Sinkronisasi semua submission dimulai ({$total} submission)."
                : 'Sinkronisasi semua submission dimulai.',
            'form_sheet_sync_completed' => $this->sheetSyncCompletedSummary($metadata),
            'form_sheet_sync_failed' => 'Sinkronisasi Google Sheets gagal.',
            'form_gtm_updated' => $this->gtmUpdatedSummary($metadata),
            'form_meta_pixel_updated' => $this->metaPixelUpdatedSummary($metadata),
            'telegram_bot_updated' => $this->telegramBotUpdatedSummary($metadata),
            'telegram_bot_status_updated' => $this->telegramBotStatusSummary($metadata),
            'telegram_bot_deleted' => $this->telegramBotDeletedSummary($metadata),
            'form_telegram_updated' => $this->formTelegramUpdatedSummary($metadata),
            'form_n8n_updated' => $this->formN8nUpdatedSummary($metadata),
            'social_media_updated' => ($count = $this->metadataInt($metadata, 'configured_count')) !== null
                ? "Tautan sosial media diperbarui ({$count} platform aktif)."
                : 'Tautan sosial media diperbarui.',
            'payment_settings_updated' => ($count = $this->metadataInt($metadata, 'accounts_count')) !== null
                ? "Informasi pembayaran diperbarui ({$count} rekening".(($metadata['has_guide'] ?? false) === true ? ', panduan aktif' : '').').'
                : 'Informasi pembayaran diperbarui.',
            'two_factor_enabled' => $this->twoFactorSummary('2FA diaktifkan', $metadata),
            'two_factor_switched' => $this->twoFactorSummary('Metode 2FA diganti ke', $metadata, true),
            'two_factor_disabled' => '2FA dinonaktifkan.',
            'two_factor_recovery_used' => 'Recovery code 2FA digunakan untuk verifikasi.',
            'two_factor_recovery_regenerated' => 'Kode pemulihan 2FA dibuat ulang.',
            'two_factor_reset' => '2FA pengguna direset oleh Admin.',
            'two_factor_email_failed' => 'Email kode verifikasi 2FA gagal dijadwalkan.',
            default => $this->actionLabel($action).'.',
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function draftSavedSummary(array $metadata): string
    {
        $versionNo = $this->metadataInt($metadata, 'version_no');
        $sections = $this->metadataInt($metadata, 'sections_count');
        $fields = $this->metadataInt($metadata, 'fields_count');

        if ($versionNo === null) {
            return 'Draft form disimpan.';
        }

        $parts = [];

        if ($sections !== null) {
            $parts[] = "{$sections} bagian";
        }

        if ($fields !== null) {
            $parts[] = "{$fields} field";
        }

        return 'Draft v'.$versionNo.' disimpan'.($parts !== [] ? ' ('.implode(', ', $parts).').' : '.');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function categoryChangedSummary(array $metadata): string
    {
        $from = $this->metadataString($metadata, 'from_category_name')
            ?? $this->metadataString($metadata, 'from_category_id');
        $to = $this->metadataString($metadata, 'to_category_name')
            ?? $this->metadataString($metadata, 'to_category_id');

        if ($from !== null && $to !== null) {
            return "Kategori diubah dari \"{$from}\" menjadi \"{$to}\".";
        }

        return 'Kategori form diubah.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function publishedSummary(array $metadata): string
    {
        $version = $this->metadataInt($metadata, 'version_no');
        $revision = $this->metadataInt($metadata, 'revision_no');

        if ($version !== null && $revision !== null) {
            return "Dipublikasikan sebagai versi v{$version} (revisi v{$revision}).";
        }

        if ($revision !== null) {
            return "Dipublikasikan sebagai revisi v{$revision}.";
        }

        return 'Form dipublikasikan.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function templateCreatedSummary(array $metadata): string
    {
        $name = $this->metadataString($metadata, 'name');
        $sourceFormId = $this->metadataInt($metadata, 'source_form_id');
        $label = $name !== null ? "Template \"{$name}\"" : 'Template';

        if ($sourceFormId !== null) {
            return "{$label} dibuat dari form #{$sourceFormId}.";
        }

        return "{$label} dibuat.";
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function exportSummary(array $metadata): string
    {
        $formatValue = $this->metadataString($metadata, 'format');
        $format = $formatValue !== null ? strtoupper($formatValue) : 'XLSX';
        $rows = $this->metadataInt($metadata, 'exported_rows');
        $filters = $this->metadataInt($metadata, 'filters_count');

        if ($rows !== null && $filters !== null) {
            return "Submission diekspor ke {$format} ({$rows} baris, {$filters} filter).";
        }

        if ($rows !== null) {
            return "Submission diekspor ke {$format} ({$rows} baris).";
        }

        return "Submission diekspor ke {$format}.";
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function userCreatedSummary(array $metadata): string
    {
        $role = $this->metadataString($metadata, 'role');
        $isActive = $metadata['is_active'] ?? null;

        $summary = $role !== null ? "Pengguna dibuat dengan role {$role}" : 'Pengguna dibuat';

        if ($isActive === false) {
            $summary .= ' (nonaktif)';
        }

        return $summary.'.';
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, string>  $labels
     */
    private function changedFieldsSummary(string $prefix, array $fields, array $labels): string
    {
        $mapped = [];

        foreach ($fields as $field) {
            $mapped[] = $labels[$field] ?? $field;
        }

        if ($mapped === []) {
            return $prefix.'.';
        }

        return $prefix.': '.implode(', ', $mapped).'.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function sheetSyncedSummary(array $metadata): string
    {
        return ($metadata['status'] ?? null) === 'deleted'
            ? 'Baris submission dihapus dari Google Sheets.'
            : 'Submission disinkronkan ke Google Sheets.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function sheetSyncCompletedSummary(array $metadata): string
    {
        $synced = $this->metadataInt($metadata, 'synced_total');
        $stale = $this->metadataInt($metadata, 'deleted_stale_rows');

        if ($synced !== null && $stale !== null) {
            return "Sinkronisasi semua selesai ({$synced} baris, {$stale} baris stale dihapus).";
        }

        if ($synced !== null) {
            return "Sinkronisasi semua selesai ({$synced} baris).";
        }

        return 'Sinkronisasi Google Sheets selesai.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function gtmUpdatedSummary(array $metadata): string
    {
        $enabled = $metadata['gtm_enabled'] ?? null;
        $containerId = $this->metadataString($metadata, 'gtm_container_id');

        if ($enabled === true) {
            return $containerId !== null
                ? "Integrasi Google Tag Manager diaktifkan ({$containerId})."
                : 'Integrasi Google Tag Manager diaktifkan.';
        }

        return 'Integrasi Google Tag Manager dinonaktifkan.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function metaPixelUpdatedSummary(array $metadata): string
    {
        $enabled = $metadata['meta_pixel_enabled'] ?? null;
        $pixelId = $this->metadataString($metadata, 'meta_pixel_id');
        $submitEvent = $this->metadataString($metadata, 'meta_pixel_submit_event');

        if ($enabled === true) {
            if ($pixelId !== null && $submitEvent !== null) {
                return "Integrasi Meta Pixel diaktifkan (ID {$pixelId}, event {$submitEvent}).";
            }

            return $pixelId !== null
                ? "Integrasi Meta Pixel diaktifkan (ID {$pixelId})."
                : 'Integrasi Meta Pixel diaktifkan.';
        }

        return 'Integrasi Meta Pixel dinonaktifkan.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function telegramBotUpdatedSummary(array $metadata): string
    {
        $username = $this->metadataString($metadata, 'bot_username');

        return $username !== null
            ? "Token bot Telegram diperbarui (@{$username})."
            : 'Token bot Telegram diperbarui.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function telegramBotStatusSummary(array $metadata): string
    {
        return ($metadata['active'] ?? false) === true
            ? 'Bot Telegram diaktifkan.'
            : 'Bot Telegram dinonaktifkan.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function telegramBotDeletedSummary(array $metadata): string
    {
        $username = $this->metadataString($metadata, 'bot_username');

        return $username !== null
            ? "Bot Telegram dihapus (@{$username})."
            : 'Bot Telegram dihapus.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function formTelegramUpdatedSummary(array $metadata): string
    {
        $enabled = $metadata['telegram_enabled'] ?? null;

        if ($enabled === true) {
            $count = $this->metadataInt($metadata, 'recipients_count');

            return $count !== null
                ? "Integrasi Telegram diaktifkan ({$count} tujuan)."
                : 'Integrasi Telegram diaktifkan.';
        }

        return 'Integrasi Telegram dinonaktifkan.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function formN8nUpdatedSummary(array $metadata): string
    {
        if (($metadata['secret_rotated'] ?? false) === true) {
            return 'Secret webhook n8n diperbarui.';
        }

        return ($metadata['n8n_enabled'] ?? false) === true
            ? 'Integrasi n8n diaktifkan.'
            : 'Integrasi n8n dinonaktifkan.';
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function twoFactorSummary(string $prefix, array $metadata, bool $suffixOnly = false): string
    {
        $method = $this->metadataString($metadata, 'method');
        $label = match ($method) {
            'totp' => 'Google Authenticator',
            'email' => 'OTP Email',
            default => null,
        };

        if ($label === null) {
            return $prefix.'.';
        }

        return $suffixOnly
            ? "{$prefix} {$label}."
            : "{$prefix} dengan metode {$label}.";
    }

    /**
     * @return array<string, mixed>
     */
    private function metadataArray(ActivityLog $log): array
    {
        $metadata = $log->metadata;

        return is_array($metadata) ? $metadata : [];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function metadataString(array $metadata, string $key): ?string
    {
        $value = $metadata[$key] ?? null;

        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function metadataInt(array $metadata, string $key): ?int
    {
        $value = $metadata[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return list<string>
     */
    private function metadataStringList(array $metadata, string $key): array
    {
        $value = $metadata[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        $list = [];

        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $list[] = $item;
            }
        }

        return $list;
    }
}
