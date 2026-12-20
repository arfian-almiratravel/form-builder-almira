import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    LOGIC_OPERATOR_LABELS,
    isNumericTarget,
    operatorsForField,
} from '@/lib/conditional-logic';
import { fieldDisplayLabel, isAnswerableField } from '@/lib/schema-utils';
import type {
    FormField,
    FormSchema,
    LogicOperator,
    VisibleWhen,
    VisibleWhenCondition,
} from '@/types';
import { InspectorSection } from '@/components/builder/inspector-ui';

const NONE_FIELD = '__none__';

type Props = {
    field: FormField;
    schema: FormSchema;
    disabled: boolean;
    onChange: (patch: Partial<FormField>) => void;
};

function defaultConditionValue(
    operator: LogicOperator,
    target: FormField | undefined,
): VisibleWhenCondition['value'] {
    if (operator === 'empty' || operator === 'not_empty') {
        return undefined;
    }

    if (operator === 'in' || operator === 'not_in') {
        return [];
    }

    if (isNumericTarget(target) || target?.type === 'date_parts') {
        return undefined;
    }

    return '';
}

function stripUndefined(condition: VisibleWhenCondition): VisibleWhenCondition {
    if (condition.value === undefined) {
        return {
            fieldId: condition.fieldId,
            operator: condition.operator,
        };
    }

    return condition;
}

export function VisibleWhenEditor({
    field,
    schema,
    disabled,
    onChange,
}: Props) {
    const targets: FormField[] = [];

    for (const section of schema.sections ?? []) {
        for (const item of section.fields ?? []) {
            if (isAnswerableField(item) && item.id !== field.id) {
                targets.push(item);
            }
        }
    }

    const targetById = new Map(targets.map((item) => [item.id, item]));

    const rule: VisibleWhen | null =
        field.visibleWhen && typeof field.visibleWhen === 'object'
            ? field.visibleWhen
            : null;

    const enabled = rule !== null;
    const conditions = rule?.conditions ?? [];

    const updateRule = (next: VisibleWhen): void => {
        onChange({ visibleWhen: next });
    };

    const updateCondition = (
        index: number,
        nextCondition: VisibleWhenCondition,
    ): void => {
        if (!rule) return;

        const nextConditions = [...conditions];
        nextConditions[index] = stripUndefined(nextCondition);
        updateRule({ ...rule, conditions: nextConditions });
    };

    const handleToggle = (checked: boolean): void => {
        if (checked) {
            const firstTarget = targets[0];
            const operator: LogicOperator = firstTarget
                ? operatorsForField(firstTarget)[0]
                : 'eq';

            updateRule({
                logic: 'all',
                conditions: [
                    {
                        fieldId: '',
                        operator,
                        value: defaultConditionValue(operator, undefined),
                    },
                ],
            });
        } else {
            onChange({ visibleWhen: null });
        }
    };

    const addCondition = (): void => {
        if (!rule || conditions.length >= 10) return;

        updateRule({
            ...rule,
            conditions: [
                ...conditions,
                { fieldId: '', operator: 'eq', value: '' },
            ],
        });
    };

    const removeCondition = (index: number): void => {
        if (!rule) return;

        const nextConditions = conditions.filter((_, i) => i !== index);
        updateRule({
            ...rule,
            conditions: nextConditions,
        });
    };

    return (
        <InspectorSection
            title="Logika tampil (visibleWhen)"
            description="Field hanya ditampilkan dan divalidasi bila kondisi terpenuhi."
        >
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={enabled}
                    disabled={disabled}
                    onCheckedChange={(checked) =>
                        handleToggle(checked === true)
                    }
                    aria-label="Aktifkan kondisi tampil"
                />
                <span>Tampilkan hanya jika kondisi terpenuhi</span>
            </label>

            {enabled && rule && (
                <div className="space-y-3">
                    <div className="space-y-1.5">
                        <Label
                            htmlFor="visible-when-logic"
                            className="text-xs font-medium"
                        >
                            Logika gabungan
                        </Label>
                        <Select
                            value={rule.logic === 'any' ? 'any' : 'all'}
                            onValueChange={(value) =>
                                updateRule({
                                    ...rule,
                                    logic: value === 'any' ? 'any' : 'all',
                                })
                            }
                            disabled={disabled}
                        >
                            <SelectTrigger
                                id="visible-when-logic"
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua kondisi (AND)
                                </SelectItem>
                                <SelectItem value="any">
                                    Salah satu kondisi (OR)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="space-y-2">
                        {conditions.length === 0 && (
                            <p
                                className="text-xs text-destructive"
                                role="alert"
                            >
                                Minimal satu kondisi diperlukan.
                            </p>
                        )}

                        {conditions.map((condition, index) => {
                            const target = targetById.get(condition.fieldId);
                            const operatorOptions = operatorsForField(target);
                            const showInvalidOperator =
                                !operatorOptions.includes(condition.operator);
                            const activeOperator = condition.operator;
                            const mustOmitValue =
                                activeOperator === 'empty' ||
                                activeOperator === 'not_empty';
                            const valueInputId = `visible-when-${index}-value`;

                            const operand =
                                condition.value === undefined ||
                                condition.value === null
                                    ? activeOperator === 'in' ||
                                      activeOperator === 'not_in'
                                        ? ''
                                        : ''
                                    : activeOperator === 'in' ||
                                        activeOperator === 'not_in'
                                      ? Array.isArray(condition.value)
                                          ? condition.value.join(', ')
                                          : String(condition.value)
                                      : String(condition.value);

                            return (
                                <div
                                    key={`condition-${index}`}
                                    className="space-y-2 rounded-lg border border-border bg-muted/30 p-2.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-xs font-medium text-muted-foreground">
                                            Kondisi #{index + 1}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-7 text-muted-foreground hover:text-destructive"
                                            aria-label={`Hapus kondisi #${index + 1}`}
                                            disabled={
                                                disabled ||
                                                conditions.length <= 1
                                            }
                                            onClick={() =>
                                                removeCondition(index)
                                            }
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    </div>

                                    <div className="space-y-1">
                                        <Label
                                            htmlFor={`visible-when-${index}-field`}
                                            className="text-xs"
                                        >
                                            Field target
                                        </Label>
                                        <Select
                                            value={
                                                condition.fieldId || NONE_FIELD
                                            }
                                            onValueChange={(value) => {
                                                const nextFieldId =
                                                    value === NONE_FIELD
                                                        ? ''
                                                        : value;
                                                const nextTarget =
                                                    targetById.get(nextFieldId);
                                                const allowed =
                                                    operatorsForField(
                                                        nextTarget,
                                                    );
                                                const nextOperator =
                                                    allowed.includes(
                                                        condition.operator,
                                                    )
                                                        ? condition.operator
                                                        : allowed[0];

                                                updateCondition(index, {
                                                    fieldId: nextFieldId,
                                                    operator: nextOperator,
                                                    value: defaultConditionValue(
                                                        nextOperator,
                                                        nextTarget,
                                                    ),
                                                });
                                            }}
                                            disabled={disabled}
                                        >
                                            <SelectTrigger
                                                id={`visible-when-${index}-field`}
                                                className="w-full"
                                            >
                                                <SelectValue placeholder="Pilih field target" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE_FIELD}>
                                                    Pilih field target…
                                                </SelectItem>
                                                {targets.map((item) => (
                                                    <SelectItem
                                                        key={item.id}
                                                        value={item.id}
                                                    >
                                                        {fieldDisplayLabel(
                                                            item,
                                                        )}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1">
                                        <Label
                                            htmlFor={`visible-when-${index}-operator`}
                                            className="text-xs"
                                        >
                                            Operator
                                        </Label>
                                        <Select
                                            value={activeOperator}
                                            onValueChange={(value) => {
                                                const operator =
                                                    value as LogicOperator;

                                                updateCondition(index, {
                                                    fieldId: condition.fieldId,
                                                    operator,
                                                    value: defaultConditionValue(
                                                        operator,
                                                        target,
                                                    ),
                                                });
                                            }}
                                            disabled={disabled}
                                        >
                                            <SelectTrigger
                                                id={`visible-when-${index}-operator`}
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {showInvalidOperator && (
                                                    <SelectItem
                                                        value={
                                                            condition.operator
                                                        }
                                                        disabled
                                                    >
                                                        {LOGIC_OPERATOR_LABELS[
                                                            condition.operator
                                                        ] ??
                                                            condition.operator}{' '}
                                                        (tidak didukung)
                                                    </SelectItem>
                                                )}
                                                {operatorOptions.map(
                                                    (operator) => (
                                                        <SelectItem
                                                            key={operator}
                                                            value={operator}
                                                        >
                                                            {
                                                                LOGIC_OPERATOR_LABELS[
                                                                    operator
                                                                ]
                                                            }
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {!mustOmitValue && (
                                        <div className="space-y-1">
                                            <Label
                                                htmlFor={valueInputId}
                                                className="text-xs"
                                            >
                                                Nilai pembanding
                                            </Label>

                                            {(activeOperator === 'in' ||
                                                activeOperator ===
                                                    'not_in') && (
                                                <Input
                                                    id={valueInputId}
                                                    value={operand}
                                                    disabled={disabled}
                                                    placeholder="pisahkan dengan koma, mis. ya, mungkin"
                                                    onChange={(event) => {
                                                        const tokens =
                                                            event.target.value
                                                                .split(',')
                                                                .map((token) =>
                                                                    token.trim(),
                                                                )
                                                                .filter(
                                                                    (token) =>
                                                                        token !==
                                                                        '',
                                                                );

                                                        const value =
                                                            isNumericTarget(
                                                                target,
                                                            )
                                                                ? tokens.map(
                                                                      (
                                                                          token,
                                                                      ) => {
                                                                          const parsed =
                                                                              Number(
                                                                                  token,
                                                                              );
                                                                          return Number.isFinite(
                                                                              parsed,
                                                                          )
                                                                              ? parsed
                                                                              : token;
                                                                      },
                                                                  )
                                                                : tokens;

                                                        updateCondition(index, {
                                                            fieldId:
                                                                condition.fieldId,
                                                            operator:
                                                                activeOperator,
                                                            value,
                                                        });
                                                    }}
                                                />
                                            )}

                                            {activeOperator !== 'in' &&
                                                activeOperator !== 'not_in' &&
                                                isNumericTarget(target) && (
                                                    <Input
                                                        id={valueInputId}
                                                        type="number"
                                                        step="any"
                                                        value={operand}
                                                        disabled={disabled}
                                                        onChange={(event) => {
                                                            const raw =
                                                                event.target
                                                                    .value;

                                                            updateCondition(
                                                                index,
                                                                {
                                                                    fieldId:
                                                                        condition.fieldId,
                                                                    operator:
                                                                        activeOperator,
                                                                    value:
                                                                        raw ===
                                                                        ''
                                                                            ? undefined
                                                                            : Number.isFinite(
                                                                                    Number(
                                                                                        raw,
                                                                                    ),
                                                                                )
                                                                              ? Number(
                                                                                    raw,
                                                                                )
                                                                              : raw,
                                                                },
                                                            );
                                                        }}
                                                    />
                                                )}

                                            {activeOperator !== 'in' &&
                                                activeOperator !== 'not_in' &&
                                                target?.type ===
                                                    'date_parts' && (
                                                    <Input
                                                        id={valueInputId}
                                                        type="date"
                                                        value={operand}
                                                        disabled={disabled}
                                                        onChange={(event) =>
                                                            updateCondition(
                                                                index,
                                                                {
                                                                    fieldId:
                                                                        condition.fieldId,
                                                                    operator:
                                                                        activeOperator,
                                                                    value:
                                                                        event
                                                                            .target
                                                                            .value ===
                                                                        ''
                                                                            ? undefined
                                                                            : event
                                                                                  .target
                                                                                  .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                )}

                                            {activeOperator !== 'in' &&
                                                activeOperator !== 'not_in' &&
                                                !isNumericTarget(target) &&
                                                target?.type !==
                                                    'date_parts' && (
                                                    <Input
                                                        id={valueInputId}
                                                        value={operand}
                                                        disabled={disabled}
                                                        onChange={(event) =>
                                                            updateCondition(
                                                                index,
                                                                {
                                                                    fieldId:
                                                                        condition.fieldId,
                                                                    operator:
                                                                        activeOperator,
                                                                    value: event
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                )}

                                            {activeOperator === 'in' ||
                                            activeOperator === 'not_in' ? (
                                                <p className="text-[11px] text-muted-foreground">
                                                    Maksimal 20 nilai,
                                                    dipisahkan koma.
                                                </p>
                                            ) : null}
                                        </div>
                                    )}

                                    {mustOmitValue && (
                                        <p className="text-[11px] text-muted-foreground">
                                            Operator ini tidak memerlukan nilai
                                            pembanding.
                                        </p>
                                    )}
                                </div>
                            );
                        })}

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="w-full"
                            disabled={disabled || conditions.length >= 10}
                            onClick={addCondition}
                        >
                            <Plus aria-hidden="true" />
                            Tambah kondisi
                        </Button>
                    </div>
                </div>
            )}
        </InspectorSection>
    );
}
