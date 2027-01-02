/** Tipe schema form sesuai docs/03-form-schema.md dan kontrak builder docs/04-contracts.md §4. */

import type {
    ActivityHistoryItem,
    FormCategoryOption,
    PaymentInfo,
} from './contracts';

export type FieldType =
    | 'text'
    | 'textarea'
    | 'email'
    | 'phone'
    | 'number'
    | 'currency'
    | 'stepper'
    | 'date_parts'
    | 'select'
    | 'radio'
    | 'region_select'
    | 'file_upload'
    | 'heading'
    | 'paragraph'
    | 'image'
    | 'payment_info';

export type AnswerableFieldType =
    | 'text'
    | 'textarea'
    | 'email'
    | 'phone'
    | 'number'
    | 'currency'
    | 'stepper'
    | 'date_parts'
    | 'select'
    | 'radio'
    | 'region_select'
    | 'file_upload';

export type PresentationFieldType =
    | 'heading'
    | 'paragraph'
    | 'image'
    | 'payment_info';

export type RegionLevel = 'province' | 'regency' | 'district' | 'village';

export type LogicOperator =
    | 'eq'
    | 'neq'
    | 'in'
    | 'not_in'
    | 'gt'
    | 'gte'
    | 'lt'
    | 'lte'
    | 'empty'
    | 'not_empty';

export type FieldOption = {
    value: string;
    label: string;
};

export type VisibleWhenCondition = {
    fieldId: string;
    operator: LogicOperator;
    value?: string | number | Array<string | number> | null;
};

export type VisibleWhen = {
    logic: 'all' | 'any';
    conditions: VisibleWhenCondition[];
};

export type FieldValidation = {
    minLength?: number;
    maxLength?: number;
    min?: number;
    max?: number;
    minDate?: string | null;
    maxDate?: string | null;
};

export type RadioLayout = {
    optionColumns?: 1 | 2 | 3;
};

export type DefaultValue = string | number | null;

/**
 * Bentuk field di schema. Properti answerable dan presentasi digabung agar
 * mudah diedit di builder; gunakan type guard `isAnswerableField` /
 * `isPresentationField` sebelum mengakses properti khusus.
 */
export type FormField = {
    id: string;
    type: FieldType;
    width: number;

    // Field answerable
    key?: string;
    label?: string;
    placeholder?: string | null;
    helpText?: string | null;
    required?: boolean;
    visibleWhen?: VisibleWhen | null;
    defaultValue?: DefaultValue;
    validation?: FieldValidation | null;
    options?: FieldOption[];
    layout?: RadioLayout | null;
    level?: RegionLevel;
    dependsOn?: string | null;
    multiple?: boolean;
    maxFiles?: number;
    accept?: string[];

    // Blok presentasi
    text?: string;
    assetId?: number | null;
    alt?: string | null;
    caption?: string | null;
};

export type FormSection = {
    id: string;
    title: string;
    description?: string | null;
    fields: FormField[];
};

export type FormTheme = {
    primaryColor: string;
    buttonTextColor: string;
    backgroundColor: string;
    surfaceColor: string;
    textColor: string;
};

export type FormSettings = {
    submitLabel?: string;
    successMessage?: string;
    submitRedirectEnabled?: boolean;
    submitRedirectUrl?: string | null;
    header?: {
        assetId?: number | null;
        title?: string;
        subtitle?: string | null;
    };
    theme?: FormTheme;
    footer?: {
        text?: string | null;
        backgroundColor?: string;
    };
};

export type FormSchema = {
    schemaVersion: 1;
    sections: FormSection[];
    settings: FormSettings;
};

export type FormStatus = 'draft' | 'published' | 'archived';

export type FormAsset = {
    id: number;
    url: string;
    name: string;
    mime_type: string;
    size_bytes: number;
};

export type FileMeta = {
    id: number;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    preview_url: string;
    download_url: string;
};

export type RegionOption = {
    code: string;
    name: string;
};

export type RegionListResponse = {
    data: RegionOption[];
};

export type UploadFileResponse = {
    data: {
        file: FileMeta;
    };
};

export type AnswerValue = string | number | string[] | null;
export type Answers = Record<string, AnswerValue>;

/** Props `GET /admin/forms/{form}/builder` — docs/04-contracts.md §4 */
export type AdminFormBuilderProps = {
    form: {
        id: number;
        slug: string;
        name: string;
        description: string | null;
        status: FormStatus;
        current_version_id: number | null;
        published_version_no: number | null;
        published_revision_no: number | null;
        category: { id: number; name: string };
    };
    version: {
        id: number;
        version_no: number;
        status: 'draft';
        schema: FormSchema;
        updated_at: string;
    };
    assets: FormAsset[];
    categories: FormCategoryOption[];
    history?: ActivityHistoryItem[];
};

/** Respons `PUT /admin/forms/{form}/category` */
export type UpdateFormCategoryResponse = {
    data: {
        form: {
            id: number;
            category: { id: number; name: string };
        };
    };
};

/** Props `GET /admin/forms/{form}/preview` — docs/04-contracts.md §4 */
export type AdminFormPreviewProps = {
    form: { id: number; slug: string; name: string };
    version: {
        id: number;
        version_no: number;
        status: 'draft';
        schema: FormSchema;
    };
    assets: FormAsset[];
    paymentInfo: PaymentInfo;
    preview: true;
};

/** Respons `PUT /admin/forms/{form}/builder` */
export type SaveBuilderResponse = {
    data: {
        version: {
            id: number;
            version_no: number;
            status: 'draft';
            schema: FormSchema;
            updated_at: string;
        };
    };
};

/** Respons `POST /admin/forms/{form}/publish` */
export type PublishFormResponse = {
    data: {
        form: {
            id: number;
            slug: string;
            name: string;
            status: FormStatus;
            current_version_id: number | null;
            published_version_no: number | null;
            published_revision_no: number | null;
        };
        published_version: {
            id: number;
            version_no: number;
            revision_no: number;
            published_at: string;
        };
        working_draft: {
            id: number;
            version_no: number;
        };
    };
};

/** Respons `POST /admin/forms/{form}/assets` */
export type UploadFormAssetResponse = {
    data: {
        asset: FormAsset;
    };
};
