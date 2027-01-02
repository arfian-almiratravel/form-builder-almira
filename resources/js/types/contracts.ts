import type { RoleOption, RoleSummary } from './auth';
import type { FileMeta, FormSchema } from './form-schema';

/** Props `GET /forms` — docs/04-contracts.md §5 */
export type FormListItem = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    category: { id: number; name: string };
    published_version_no: number;
    published_revision_no: number;
    submissions_count: number;
    draft: { updated_at: string } | null;
};

export type FormsIndexProps = {
    forms?: FormListItem[];
};

export type GtmEventPayload = {
    event: 'Almira.FormPageView' | 'Almira.FormSubmitted';
    event_id: string;
    form_id: number;
    form_slug: string;
    form_name: string;
    page_url: string;
};

export type FormFillGtm = {
    enabled: boolean;
    container_id: string;
    page_view: GtmEventPayload | null;
    submitted_event: GtmEventPayload | null;
};

export type MetaPixelSubmittedEvent = {
    event: 'Almira.FormSubmitted';
    event_id: string;
    form_id: number;
    form_slug: string;
    form_name: string;
};

export type SocialPlatform =
    | 'instagram'
    | 'tiktok'
    | 'facebook'
    | 'youtube'
    | 'linkedin';

export type SocialLink = {
    platform: SocialPlatform;
    label: string;
    url: string;
};

export type AdminSocialMediaSettings = {
    instagram_url: string | null;
    tiktok_url: string | null;
    facebook_url: string | null;
    youtube_url: string | null;
    linkedin_url: string | null;
    updated_at: string | null;
};

export type AdminSocialMediaSettingsProps = {
    socialMedia: AdminSocialMediaSettings;
};

export type PaymentAccount = {
    bank: string;
    branch: string | null;
    currency: string | null;
    account_number: string;
    account_holder: string;
};

export type PaymentInfo = {
    accounts: PaymentAccount[];
    guide: string | null;
};

export type AdminPaymentSettings = {
    accounts: PaymentAccount[];
    guide: string;
    updated_at: string | null;
};

export type AdminPaymentSettingsProps = {
    paymentInfo: AdminPaymentSettings;
};

export type EmbedSubmittedEvent = MetaPixelSubmittedEvent;

export type FormFillEmbed = {
    submitted_event: EmbedSubmittedEvent | null;
    meta_submit_event: string;
};

export type FormFillMetaPixel = {
    enabled: boolean;
    pixel_id: string;
    submit_event: string;
    page_view: boolean;
    submitted_event: MetaPixelSubmittedEvent | null;
};

/** Props `GET /forms/{form}/fill` - docs/04-contracts.md §5 */
export type FormFillProps = {
    form: { id: number; slug: string; name: string };
    version: { id: number; version_no: number; schema: FormSchema };
    draft: { answers: Record<string, unknown>; updated_at: string } | null;
    files: Record<string, FileMeta>;
    upgradeNotice: string | null;
    submitted: boolean;
    socialLinks: SocialLink[];
    paymentInfo: PaymentInfo;
    gtm: FormFillGtm | null;
    metaPixel: FormFillMetaPixel | null;
    embed: FormFillEmbed | null;
};

/** Props `GET /submissions/{submission}` — docs/04-contracts.md §6 */
export type SubmissionRevisionChange = {
    field_id: string;
    label: string;
    before: string;
    after: string;
};

export type SubmissionRevision = {
    revision_no: number;
    edited_by: { id: number; name: string } | null;
    created_at: string;
    change_reason: string | null;
    changes: SubmissionRevisionChange[];
};

export type SubmissionDetail = {
    id: number;
    form_id: number;
    form_name: string;
    created_by: { id: number | null; name: string };
    submitted_at: string;
    current_revision_no: number;
    last_edited_by: { id: number; name: string } | null;
    last_edited_at: string | null;
    deleted_at: string | null;
    recorded_at: string | null;
    recorded_by: { id: number; name: string } | null;
    submitter_ip: string | null;
    submitter_user_agent: string | null;
    submitter_page_url: string | null;
};

export type SubmissionShowProps = {
    submission: SubmissionDetail;
    schema: FormSchema;
    answers: Record<string, unknown>;
    files: Record<string, FileMeta>;
    regionNames?: Record<string, Record<string, string>>;
    revisions: SubmissionRevision[];
    history?: ActivityHistoryItem[];
};

/** Props `GET /submissions/{submission}/edit` — docs/04-contracts.md §6 */
export type SubmissionEditSummary = {
    id: number;
    form_id: number;
    form_name: string;
    form_version_id: number;
    form_version_no: number;
    current_revision_no: number;
    created_by: { id: number | null; name: string };
    submitted_at: string;
};

export type SubmissionEditProps = {
    submission: SubmissionEditSummary;
    schema: FormSchema;
    answers: Record<string, unknown>;
    files: Record<string, FileMeta>;
    paymentInfo: PaymentInfo;
    base_revision_no: number;
};

/** Props `GET /admin/forms` — docs/04-contracts.md §4 */
export type FormCategoryOption = {
    id: number;
    name: string;
    is_active: boolean;
};

export type FormCategoryListItem = {
    id: number;
    name: string;
    sort_order: number;
    is_active: boolean;
    forms_count: number;
};

export type AdminCategoriesIndexProps = {
    categories?: FormCategoryListItem[];
};

export type AdminFormListItem = {
    id: number;
    slug: string;
    name: string;
    category: { id: number; name: string };
    status: 'draft' | 'published' | 'archived';
    published_version_no: number | null;
    published_revision_no: number | null;
    submissions_count: number;
    can_delete: boolean;
    updated_at: string;
};

export type AdminFormsIndexProps = {
    forms?: AdminFormListItem[];
    categories?: FormCategoryOption[];
    templates?: FormTemplateOption[];
};

export type FormTemplateOption = {
    id: number;
    name: string;
};

export type FormTemplateListItem = {
    id: number;
    name: string;
    description: string | null;
    sections_count: number;
    fields_count: number;
    updated_at: string;
};

export type AdminTemplatesIndexProps = {
    templates?: FormTemplateListItem[];
    categories?: FormCategoryOption[];
};

export type AdminFormGoogleSheetIntegration = {
    id: number;
    name: string;
    auth_type: 'service_account' | 'oauth';
    google_account_id: number | null;
    google_account_email: string | null;
    spreadsheet_id: string;
    spreadsheet_url: string;
    sheet_name: string;
    is_active: boolean;
    export_existing: boolean;
    app_columns_count: number;
    last_synced_at: string | null;
    sync_status: 'idle' | 'queued' | 'running' | 'completed' | 'failed';
    sync_total: number;
    sync_processed: number;
    sync_started_at: string | null;
    sync_finished_at: string | null;
    last_error: string | null;
    last_error_at: string | null;
    updated_at: string;
};

export type AdminFormGoogleAccount = {
    id: number;
    email: string;
    name: string | null;
    owner_name: string;
    needs_reconnect: boolean;
    can_disconnect: boolean;
    connected_at: string | null;
};

export type AdminFormGoogleSheetSyncLog = {
    id: number;
    submission_id: number;
    respondent: string;
    submitted_at: string | null;
    is_deleted: boolean;
    status: 'pending' | 'delivered' | 'failed' | 'deleted';
    attempts: number;
    last_error: string | null;
    last_attempt_at: string | null;
    delivered_at: string | null;
    updated_at: string;
};

export type AdminFormMetaPixelProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
    };
    metaPixel: {
        enabled: boolean;
        pixel_id: string | null;
        submit_event: string;
    };
};

export type TelegramRecipient = {
    chat_id: string;
    title: string | null;
    type: string | null;
};

export type TelegramDiscoveredChat = TelegramRecipient & {
    username?: string | null;
};

export type TelegramBotSummary = {
    configured: boolean;
    active: boolean;
    username: string | null;
    name: string | null;
};

export type TelegramNotificationLogItem = {
    id: number;
    submission_id: number;
    chat_id: string;
    chat_title: string | null;
    status: 'pending' | 'sent' | 'failed' | 'cancelled';
    attempts: number;
    error_message: string | null;
    sent_at: string | null;
    created_at: string | null;
};

export type TelegramTestResult = {
    chat_id: string;
    title: string | null;
    ok: boolean;
    error: string | null;
};

export type AdminTelegramBotProps = {
    telegramBot: {
        token_configured: boolean;
        active: boolean;
        token_hint: string | null;
        bot_username: string | null;
        bot_name: string | null;
        updated_at: string | null;
    };
};

export type AdminFormTelegramProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
    };
    telegram: {
        enabled: boolean;
        recipients: TelegramRecipient[];
        bot: TelegramBotSummary;
    };
    logs: TelegramNotificationLogItem[];
};

export type N8nDeliveryItem = {
    id: number;
    submission_id: number | null;
    event: string;
    event_id: string;
    status: 'pending' | 'sent' | 'failed' | 'cancelled';
    attempts: number;
    response_status: number | null;
    error_message: string | null;
    sent_at: string | null;
    created_at: string | null;
};

export type AdminFormN8nProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
    };
    n8n: {
        enabled: boolean;
        webhook_url: string | null;
        webhook_configured: boolean;
        secret_configured: boolean;
        secret_hint: string | null;
        secret_once: string | null;
    };
    deliveries: N8nDeliveryItem[];
};

export type AdminFormGoogleTagManagerProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
    };
    gtm: {
        enabled: boolean;
        container_id: string | null;
    };
};

export type AdminFormGoogleSheetProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
    };
    integrations: AdminFormGoogleSheetIntegration[];
    selectedConnectionId: number | null;
    logs: AdminFormGoogleSheetSyncLog[];
    googleAccounts: AdminFormGoogleAccount[];
    credentialsConfigured: boolean;
    oauthConfigured: boolean;
    pickerConfigured: boolean;
};

/** Props `GET /submissions` — docs/04-contracts.md §6 */
export type SubmissionFilters = {
    form_id: number | null;
    created_by: number | null;
    date_from: string | null;
    date_to: string | null;
    trashed: 'only' | 'with' | null;
};

export type SubmissionRow = {
    id: number;
    form_id: number;
    form_slug: string;
    form_name: string;
    form_version_no: number;
    created_by: { id: number | null; name: string };
    submitted_at: string;
    current_revision_no: number;
    last_edited_at: string | null;
    last_edited_by: { id: number; name: string } | null;
    is_deleted: boolean;
    deleted_at: string | null;
    is_recorded: boolean;
};

export type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type PaginationLinks = {
    prev: string | null;
    next: string | null;
};

export type SubmissionListPayload = {
    data: SubmissionRow[];
    meta: PaginationMeta;
    links: PaginationLinks;
};

export type SelectOption = {
    id: number;
    name: string;
};

export type SubmissionFormChartPoint = {
    form_id: number;
    form_name: string;
    total: number;
};

export type SubmissionFormChartPeriod = {
    date_from: string | null;
    date_to: string | null;
    is_default: boolean;
};

export type SubmissionFormChartData = {
    period: SubmissionFormChartPeriod;
    data: SubmissionFormChartPoint[];
    total: number;
};

export type SubmissionsIndexProps = {
    filters: SubmissionFilters;
    formOptions: SelectOption[];
    userOptions: SelectOption[];
    chart?: SubmissionFormChartData;
    submissions: SubmissionListPayload;
};

/** Props `GET /forms/{form}/submissions` — per-form responses page */
export type FormResponseFilters = {
    created_by: number | null;
    date_from: string | null;
    date_to: string | null;
    trashed: 'only' | 'with' | null;
};

export type FormResponseColumn = {
    key: string;
    label: string;
};

export type FormResponseRow = {
    id: number;
    created_by: { id: number | null; name: string };
    submitted_at: string;
    current_revision_no: number;
    last_edited_at: string | null;
    last_edited_by: { id: number; name: string } | null;
    is_deleted: boolean;
    deleted_at: string | null;
    is_recorded: boolean;
    values: Record<string, string>;
};

export type FormSubmissionsIndexProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
        published_version_no: number | null;
        category: { id: number; name: string };
    };
    filters: FormResponseFilters;
    userOptions: SelectOption[];
    columns: FormResponseColumn[];
    submissions: {
        data: FormResponseRow[];
        meta: PaginationMeta;
        links: PaginationLinks;
    };
};

/** Props `GET /admin/users` — docs/04-contracts.md §7 */
export type UserInvitationStatus =
    | 'active'
    | 'invited'
    | 'expired'
    | 'not_invited';

export type AdminUserListItem = {
    id: number;
    name: string;
    email: string;
    role: RoleSummary;
    is_active: boolean;
    invitation_status: UserInvitationStatus;
    invitation_expires_at: string | null;
    can_resend_invitation: boolean;
    two_factor_enabled: boolean;
    two_factor_method: TwoFactorMethod | null;
    two_factor_required: boolean;
    created_at: string;
};

export type AdminUsersIndexProps = {
    users: AdminUserListItem[];
    roles: RoleOption[];
};

export type TwoFactorMethod = 'totp' | 'email';

export type TwoFactorPendingTotp = {
    secret: string;
    otpauth_url: string;
    qr_svg: string;
};

export type TwoFactorState = {
    enabled: boolean;
    method: TwoFactorMethod | null;
    method_label: string | null;
    confirmed_at: string | null;
    required: boolean;
    pending_method: TwoFactorMethod | null;
    pending_label: string | null;
    pending_totp: TwoFactorPendingTotp | null;
    recovery_codes_remaining: number;
    masked_email: string;
    resend_after_seconds: number;
};

export type AdminRoleItem = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_system: boolean;
    users_count: number;
    permissions: string[];
    updated_at: string;
};

export type PermissionDefinition = {
    key: string;
    group: string;
    label: string;
    description: string;
};

export type AdminRolesIndexProps = {
    roles: AdminRoleItem[];
    permissions: PermissionDefinition[];
};

export type ActivityHistoryActor = {
    id: number | null;
    name: string;
};

export type ActivityHistoryItem = {
    id: number;
    action: string;
    action_label: string;
    summary: string;
    actor: ActivityHistoryActor;
    created_at: string;
    subject_type: string | null;
    subject_type_label: string | null;
    subject_label: string | null;
    subject_url: string | null;
};

export type ActivityHistoryFilters = {
    user_id: number | null;
    action: string | null;
    subject_type: string | null;
    date_from: string | null;
    date_to: string | null;
};

export type ActivityHistoryOption = {
    value: string;
    label: string;
};

export type AdminHistoryIndexProps = {
    filters: ActivityHistoryFilters;
    userOptions: SelectOption[];
    actionOptions: ActivityHistoryOption[];
    subjectTypeOptions: ActivityHistoryOption[];
    activities: {
        data: ActivityHistoryItem[];
        meta: PaginationMeta;
        links: PaginationLinks;
    };
};

export type SubmissionImportStatus =
    | 'uploaded'
    | 'queued'
    | 'processing'
    | 'completed'
    | 'completed_with_errors'
    | 'failed';

export type SubmissionImportSourceMode = 'columns' | 'pairs';

export type SubmissionImportSourceColumn = {
    key: string;
    label: string;
    kind: 'column' | 'metadata' | 'pair';
};

export type SubmissionImportFormSummary = {
    id: number;
    name: string;
    slug: string;
    status: string;
};

export type SubmissionImportVersionSummary = {
    id: number;
    version_no: number;
    revision_no: number;
};

export type SubmissionImportRow = {
    id: number;
    form: SubmissionImportFormSummary;
    form_version: SubmissionImportVersionSummary | null;
    original_name: string;
    file_size: number;
    file_extension: string;
    source_mode: SubmissionImportSourceMode;
    status: SubmissionImportStatus;
    total_rows: number;
    processed_rows: number;
    imported_rows: number;
    skipped_rows: number;
    failed_rows: number;
    error_message: string | null;
    created_by: { id: number; name: string } | null;
    created_at: string;
    started_at: string | null;
    finished_at: string | null;
};

export type SubmissionImportFormOption = {
    id: number;
    name: string;
    slug: string;
    published_version_no: number;
    published_revision_no: number;
};

export type SubmissionImportsIndexProps = {
    formOptions: SubmissionImportFormOption[];
    imports: {
        data: SubmissionImportRow[];
        meta: PaginationMeta;
        links: PaginationLinks;
    };
};

export type SubmissionImportTargetField = {
    id: string;
    label: string;
    type: string;
};

export type SubmissionImportPreviewRow = {
    row_number: number;
    values: Record<string, string>;
};

export type SubmissionImportMappingProps = {
    import: SubmissionImportRow;
    targetVersion: SubmissionImportVersionSummary;
    sourceKeys: SubmissionImportSourceColumn[];
    targetFields: SubmissionImportTargetField[];
    mapping: Record<string, string>;
    previewRows: SubmissionImportPreviewRow[];
};

export type SubmissionImportMappingRow = {
    source_key: string;
    source_label: string;
    source_kind: string;
    target: string;
    target_label: string;
};

export type SubmissionImportErrorItem = {
    field: string;
    message: string;
};

export type SubmissionImportFailedRow = {
    id: number;
    row_number: number;
    errors: SubmissionImportErrorItem[];
};

export type SubmissionImportsShowProps = {
    import: SubmissionImportRow;
    mappingRows: SubmissionImportMappingRow[];
    failedRows: {
        data: SubmissionImportFailedRow[];
        meta: PaginationMeta;
        links: PaginationLinks;
    };
};

export type FormImportWizardProposedField = {
    source_key: string;
    source_label: string;
    source_kind: string;
    default_label: string;
    suggested_type: string;
    preview_value: string;
};

export type FormImportWizardExcludedColumn = {
    source_key: string;
    source_label: string;
    target_label: string;
};

export type FormImportWizardData = {
    token: string;
    original_name: string;
    source_mode: SubmissionImportSourceMode;
    total_rows: number;
    default_name: string;
    proposed_fields: FormImportWizardProposedField[];
    excluded_columns: FormImportWizardExcludedColumn[];
    preview_rows: SubmissionImportPreviewRow[];
};

export type FormImportWizardProps = {
    wizard: FormImportWizardData | null;
    categories: FormCategoryOption[];
    default_category_id: number | null;
    allowed_field_types: string[];
};
