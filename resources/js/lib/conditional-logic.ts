import type {
    AnswerValue,
    Answers,
    FormField,
    FormSchema,
    LogicOperator,
    VisibleWhen,
    VisibleWhenCondition,
} from '@/types';

/**
 * Evaluator `visibleWhen` sesuai docs/03-form-schema.md §5.
 * Tanpa eval; evaluasi topologis sehingga field tersembunyi dianggap kosong.
 */

export function isValueEmpty(value: unknown): boolean {
    if (value === null || value === undefined) {
        return true;
    }

    if (typeof value === 'string') {
        return value.trim() === '';
    }

    if (Array.isArray(value)) {
        return value.length === 0;
    }

    return false;
}

function isNumericField(field: FormField): boolean {
    return (
        field.type === 'number' ||
        field.type === 'currency' ||
        field.type === 'stepper'
    );
}

function strictEqual(answer: unknown, expected: unknown): boolean {
    const aEmpty = isValueEmpty(answer);
    const bEmpty = isValueEmpty(expected);

    if (aEmpty && bEmpty) {
        return true;
    }

    if (aEmpty || bEmpty) {
        return false;
    }

    if (typeof answer === 'number' && typeof expected === 'number') {
        return answer === expected;
    }

    if (typeof answer === 'string' && typeof expected === 'string') {
        return answer.trim() === expected.trim();
    }

    return false;
}

function compareOrdered(
    answer: unknown,
    expected: unknown,
    operator: 'gt' | 'gte' | 'lt' | 'lte',
): boolean {
    if (isValueEmpty(answer) || isValueEmpty(expected)) {
        return false;
    }

    let left: number | string;
    let right: number | string;

    if (typeof answer === 'number' && typeof expected === 'number') {
        left = answer;
        right = expected;
    } else if (typeof answer === 'string' && typeof expected === 'string') {
        left = answer.trim();
        right = expected.trim();
    } else {
        return false;
    }

    switch (operator) {
        case 'gt':
            return left > right;
        case 'gte':
            return left >= right;
        case 'lt':
            return left < right;
        case 'lte':
            return left <= right;
    }
}

function evaluateCondition(
    condition: VisibleWhenCondition,
    answer: AnswerValue | undefined,
): boolean {
    const operator: LogicOperator = condition.operator;
    const expected = condition.value;

    if (operator === 'empty') {
        return isValueEmpty(answer);
    }

    if (operator === 'not_empty') {
        return !isValueEmpty(answer);
    }

    if (operator === 'eq') {
        return strictEqual(answer, expected);
    }

    if (operator === 'neq') {
        return !strictEqual(answer, expected);
    }

    if (operator === 'in' || operator === 'not_in') {
        if (isValueEmpty(answer)) {
            return operator === 'not_in';
        }

        if (!Array.isArray(expected)) {
            return operator === 'not_in';
        }

        const found = expected.some((item) => strictEqual(answer, item));

        return operator === 'in' ? found : !found;
    }

    return compareOrdered(answer, expected, operator);
}

function evaluateVisibleWhen(
    rule: VisibleWhen,
    answers: Record<string, unknown>,
    fieldMap: Map<string, FormField>,
    hidden: Set<string>,
): boolean {
    if (!Array.isArray(rule.conditions) || rule.conditions.length === 0) {
        return true;
    }

    const check = (condition: VisibleWhenCondition): boolean => {
        const target = fieldMap.get(condition.fieldId);

        if (!target) {
            return false;
        }

        const targetHidden = hidden.has(condition.fieldId);
        const rawValue = targetHidden
            ? null
            : (answers[condition.fieldId] as AnswerValue | undefined);

        return evaluateCondition(condition, rawValue);
    };

    return rule.logic === 'any'
        ? rule.conditions.some(check)
        : rule.conditions.every(check);
}

/**
 * Hitung visibilitas semua field answerable.
 * Field presentasi tidak termasuk (selalu dirender).
 */
export function computeVisibility(
    schema: FormSchema,
    answers: Answers = {},
): Record<string, boolean> {
    const fields: FormField[] = [];
    const fieldMap = new Map<string, FormField>();

    for (const section of schema.sections ?? []) {
        for (const field of section.fields ?? []) {
            fields.push(field);
            fieldMap.set(field.id, field);
        }
    }

    const answerable = fields.filter(
        (field) =>
            field.type !== 'heading' &&
            field.type !== 'paragraph' &&
            field.type !== 'image' &&
            field.type !== 'payment_info',
    );

    // dependency: ref -> dependent field
    const dependents = new Map<string, Set<string>>();
    const indegree = new Map<string, number>();
    const deps = new Map<string, Set<string>>();

    for (const field of answerable) {
        indegree.set(field.id, 0);
        deps.set(field.id, new Set());
    }

    for (const field of answerable) {
        const rule = field.visibleWhen;

        if (!rule || !Array.isArray(rule.conditions)) {
            continue;
        }

        const refs = deps.get(field.id) ?? new Set<string>();

        for (const condition of rule.conditions) {
            if (
                condition.fieldId &&
                condition.fieldId !== field.id &&
                fieldMap.has(condition.fieldId) &&
                condition.fieldId !== field.id
            ) {
                const targetField = fieldMap.get(condition.fieldId);

                if (
                    targetField &&
                    targetField.type !== 'heading' &&
                    targetField.type !== 'paragraph' &&
                    targetField.type !== 'image' &&
                    targetField.type !== 'payment_info'
                ) {
                    refs.add(condition.fieldId);
                }
            }
        }

        deps.set(field.id, refs);
        indegree.set(field.id, refs.size);

        for (const ref of refs) {
            const set = dependents.get(ref) ?? new Set<string>();
            set.add(field.id);
            dependents.set(ref, set);
        }
    }

    const queue: string[] = [];

    for (const field of answerable) {
        if ((indegree.get(field.id) ?? 0) === 0) {
            queue.push(field.id);
        }
    }

    const visibility: Record<string, boolean> = {};
    const hidden = new Set<string>();

    const evaluateField = (fieldId: string): void => {
        const field = fieldMap.get(fieldId);

        if (!field) {
            return;
        }

        const rule = field.visibleWhen;
        const visible =
            !rule ||
            !Array.isArray(rule.conditions) ||
            rule.conditions.length === 0
                ? true
                : evaluateVisibleWhen(rule, answers, fieldMap, hidden);

        visibility[fieldId] = visible;

        if (!visible) {
            hidden.add(fieldId);
        }
    };

    while (queue.length > 0) {
        const fieldId = queue.shift() as string;
        evaluateField(fieldId);

        for (const dependent of dependents.get(fieldId) ?? []) {
            const next = (indegree.get(dependent) ?? 0) - 1;
            indegree.set(dependent, next);

            if (next <= 0) {
                queue.push(dependent);
            }
        }
    }

    // Siklus (schema belum valid) tidak boleh membuat renderer macet:
    // evaluasi sisa field dengan urutan schema dan anggap terlihat.
    for (const field of answerable) {
        if (!(field.id in visibility)) {
            evaluateField(field.id);
        }
    }

    return visibility;
}

/** Cari siklus dependency visibleWhen; dipakai validasi builder (informasi UI). */
export function findVisibilityCycleFieldIds(schema: FormSchema): string[] {
    const fields: FormField[] = [];
    const fieldMap = new Map<string, FormField>();

    for (const section of schema.sections ?? []) {
        for (const field of section.fields ?? []) {
            if (
                field.type === 'heading' ||
                field.type === 'paragraph' ||
                field.type === 'image' ||
                field.type === 'payment_info'
            ) {
                continue;
            }

            fields.push(field);
            fieldMap.set(field.id, field);
        }
    }

    const deps = new Map<string, Set<string>>();
    const dependents = new Map<string, Set<string>>();
    const indegree = new Map<string, number>();

    for (const field of fields) {
        indegree.set(field.id, 0);
        deps.set(field.id, new Set());
    }

    for (const field of fields) {
        const refs = deps.get(field.id) ?? new Set<string>();

        for (const condition of field.visibleWhen?.conditions ?? []) {
            if (
                condition.fieldId &&
                condition.fieldId !== field.id &&
                fieldMap.has(condition.fieldId)
            ) {
                refs.add(condition.fieldId);
            }
        }

        deps.set(field.id, refs);
        indegree.set(field.id, refs.size);

        for (const ref of refs) {
            const set = dependents.get(ref) ?? new Set<string>();
            set.add(field.id);
            dependents.set(ref, set);
        }
    }

    const queue: string[] = [];

    for (const field of fields) {
        if ((indegree.get(field.id) ?? 0) === 0) {
            queue.push(field.id);
        }
    }

    const processed = new Set<string>();

    while (queue.length > 0) {
        const id = queue.shift() as string;
        processed.add(id);

        for (const dependent of dependents.get(id) ?? []) {
            const next = (indegree.get(dependent) ?? 0) - 1;
            indegree.set(dependent, next);

            if (next <= 0) {
                queue.push(dependent);
            }
        }
    }

    return fields
        .filter((field) => !processed.has(field.id))
        .map((field) => field.id);
}

/**
 * Nilai yang dikirim ke evaluator: hanya field terlihat dan tidak kosong
 * (dipakai untuk memeriksa kondisi; renderer tetap memakai computeVisibility).
 */
export function visibleFieldIds(visibility: Record<string, boolean>): string[] {
    return Object.entries(visibility)
        .filter(([, visible]) => visible)
        .map(([id]) => id);
}

/** Apakah operator valid untuk tipe field target (docs §5). */
export function operatorsForField(
    field: FormField | undefined,
): LogicOperator[] {
    if (!field) {
        return ['eq', 'neq', 'in', 'not_in', 'empty', 'not_empty'];
    }

    if (field.type === 'file_upload') {
        return ['empty', 'not_empty'];
    }

    if (
        field.type === 'number' ||
        field.type === 'currency' ||
        field.type === 'stepper' ||
        field.type === 'date_parts'
    ) {
        return [
            'eq',
            'neq',
            'in',
            'not_in',
            'gt',
            'gte',
            'lt',
            'lte',
            'empty',
            'not_empty',
        ];
    }

    return ['eq', 'neq', 'in', 'not_in', 'empty', 'not_empty'];
}

export const LOGIC_OPERATOR_LABELS: Record<LogicOperator, string> = {
    eq: 'sama dengan',
    neq: 'tidak sama dengan',
    in: 'salah satu dari',
    not_in: 'bukan salah satu dari',
    gt: 'lebih besar dari',
    gte: 'lebih besar atau sama dengan',
    lt: 'lebih kecil dari',
    lte: 'lebih kecil atau sama dengan',
    empty: 'kosong',
    not_empty: 'tidak kosong',
};

export function isNumericTarget(field: FormField | undefined): boolean {
    return field ? isNumericField(field) : false;
}
