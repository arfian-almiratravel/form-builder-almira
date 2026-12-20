import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { formatNumber } from '@/lib/format';

export const FORM_SELECT_CLASS =
    'h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9';

export const FORM_BUTTON_CLASS =
    'inline-flex shrink-0 items-center justify-center rounded-md border border-input bg-card text-base shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-50';

type BaseControlProps = {
    id: string;
    disabled?: boolean;
    placeholder?: string | null;
    describedBy?: string;
    invalid?: boolean;
    required?: boolean;
};

type ValueControlProps = BaseControlProps & {
    value: number | null;
    onChange: (value: number | null) => void;
};

function digitsOnly(raw: string): string {
    return raw.replace(/[^\d-]/g, '');
}

function parseIntegerInput(raw: string): number | null {
    const cleaned = digitsOnly(raw);

    if (cleaned === '' || cleaned === '-' || cleaned === '--') {
        return null;
    }

    const normalized =
        (cleaned.startsWith('-') ? '-' : '') + cleaned.replace(/-/g, '');
    const parsed = Number.parseInt(normalized, 10);

    return Number.isFinite(parsed) ? parsed : null;
}

export function CurrencyField({
    id,
    value,
    onChange,
    disabled,
    placeholder,
    describedBy,
    invalid,
    required,
}: ValueControlProps) {
    const display = value === null ? '' : formatNumber(value);

    return (
        <div className="relative">
            <span
                aria-hidden="true"
                className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm"
                style={{
                    color: 'color-mix(in srgb, var(--form-text) 65%, transparent)',
                }}
            >
                Rp
            </span>
            <Input
                id={id}
                type="text"
                inputMode="numeric"
                className="pl-10"
                value={display}
                placeholder={placeholder ?? '0'}
                disabled={disabled}
                required={required}
                aria-required={required || undefined}
                aria-invalid={invalid ? true : undefined}
                aria-describedby={describedBy}
                onChange={(event) => {
                    const digits = event.target.value.replace(/[^\d]/g, '');

                    if (digits === '') {
                        onChange(null);

                        return;
                    }

                    if (digits.length > 15) {
                        return;
                    }

                    const parsed = Number.parseInt(digits, 10);
                    onChange(Number.isFinite(parsed) ? parsed : null);
                }}
            />
        </div>
    );
}

export function IntegerField({
    id,
    value,
    onChange,
    disabled,
    placeholder,
    describedBy,
    invalid,
    required,
}: ValueControlProps) {
    return (
        <Input
            id={id}
            type="text"
            inputMode="numeric"
            value={value === null ? '' : String(value)}
            placeholder={placeholder ?? undefined}
            disabled={disabled}
            required={required}
            aria-required={required || undefined}
            aria-invalid={invalid ? true : undefined}
            aria-describedby={describedBy}
            onChange={(event) =>
                onChange(parseIntegerInput(event.target.value))
            }
        />
    );
}

type StepperFieldProps = ValueControlProps & {
    min?: number;
    max?: number;
};

export function StepperField({
    id,
    value,
    onChange,
    disabled,
    placeholder,
    describedBy,
    invalid,
    required,
    min = 0,
    max = 9999,
}: StepperFieldProps) {
    const current = value;
    const canDecrease = !disabled && current !== null && current > min;
    const canIncrease =
        !disabled && (current === null ? min <= max : current < max);

    const stepBy = (delta: number): void => {
        if (disabled) {
            return;
        }

        let next: number;

        if (current === null) {
            if (delta < 0) {
                return;
            }

            next = Math.min(Math.max(0, min), max);
        } else {
            next = current + delta;
        }

        if (next < min) {
            next = min;
        }

        if (next > max) {
            next = max;
        }

        if (next !== current) {
            onChange(next);
        }
    };

    return (
        <div className="flex items-center gap-2">
            <button
                type="button"
                aria-label="Kurangi nilai"
                aria-controls={id}
                disabled={!canDecrease}
                onClick={() => stepBy(-1)}
                className={`${FORM_BUTTON_CLASS} size-10`}
            >
                −
            </button>
            <Input
                id={id}
                type="text"
                inputMode="numeric"
                className="text-center"
                value={current === null ? '' : String(current)}
                placeholder={placeholder ?? undefined}
                disabled={disabled}
                required={required}
                aria-required={required || undefined}
                aria-invalid={invalid ? true : undefined}
                aria-describedby={describedBy}
                onChange={(event) =>
                    onChange(parseIntegerInput(event.target.value))
                }
            />
            <button
                type="button"
                aria-label="Tambah nilai"
                aria-controls={id}
                disabled={!canIncrease}
                onClick={() => stepBy(1)}
                className={`${FORM_BUTTON_CLASS} size-10`}
            >
                +
            </button>
        </div>
    );
}

const MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

type DateParts = {
    day: string;
    month: string;
    year: string;
};

function parseIsoParts(value: string | null | undefined): DateParts {
    if (!value || !ISO_DATE_PATTERN.test(value)) {
        return { day: '', month: '', year: '' };
    }

    return {
        year: value.slice(0, 4),
        month: value.slice(5, 7),
        day: value.slice(8, 10),
    };
}

function daysInMonth(year: number, month: number): number {
    if (!Number.isInteger(month) || month < 1 || month > 12) {
        return 31;
    }

    const safeYear = Number.isInteger(year) && year > 0 ? year : 2000;

    return new Date(Date.UTC(safeYear, month, 0)).getUTCDate();
}

function buildIsoFromParts(parts: DateParts): string | null {
    if (parts.day === '' || parts.month === '' || parts.year === '') {
        return null;
    }

    const year = Number(parts.year);
    const month = Number(parts.month);
    const day = Number(parts.day);

    if (
        !Number.isInteger(year) ||
        !Number.isInteger(month) ||
        !Number.isInteger(day)
    ) {
        return null;
    }

    if (day < 1 || day > daysInMonth(year, month)) {
        return null;
    }

    const date = new Date(Date.UTC(year, month - 1, day));

    if (
        date.getUTCFullYear() !== year ||
        date.getUTCMonth() !== month - 1 ||
        date.getUTCDate() !== day
    ) {
        return null;
    }

    return `${String(year).padStart(4, '0')}-${parts.month}-${parts.day}`;
}

type DatePartsFieldProps = BaseControlProps & {
    value: string | null;
    onChange: (value: string | null) => void;
    labelId?: string;
    minDate?: string | null;
    maxDate?: string | null;
};

export function DatePartsField({
    id,
    value,
    onChange,
    disabled,
    describedBy,
    invalid,
    required,
    labelId,
    minDate,
    maxDate,
}: DatePartsFieldProps) {
    const lastEmittedRef = useRef<string | null>(value ?? null);
    const [parts, setParts] = useState<DateParts>(() => parseIsoParts(value));

    useEffect(() => {
        const incoming = value ?? null;

        if (incoming !== lastEmittedRef.current) {
            lastEmittedRef.current = incoming;
            setParts(parseIsoParts(incoming));
        }
    }, [value]);

    const updateParts = (next: DateParts): void => {
        let { day } = next;

        if (day !== '') {
            const maxDay = daysInMonth(
                Number(next.year) || 2000,
                Number(next.month) || 1,
            );

            if (Number(day) > maxDay) {
                day = String(maxDay).padStart(2, '0');
            }
        }

        const normalized: DateParts = { ...next, day };
        setParts(normalized);

        const iso = buildIsoFromParts(normalized);
        lastEmittedRef.current = iso;
        onChange(iso);
    };

    const currentYear = new Date().getFullYear();
    let startYear = 1900;
    let endYear = currentYear + 5;

    if (minDate && ISO_DATE_PATTERN.test(minDate)) {
        const parsed = Number(minDate.slice(0, 4));

        if (Number.isFinite(parsed)) {
            startYear = parsed;
        }
    }

    if (maxDate && ISO_DATE_PATTERN.test(maxDate)) {
        const parsed = Number(maxDate.slice(0, 4));

        if (Number.isFinite(parsed)) {
            endYear = parsed;
        }
    }

    if (endYear < startYear) {
        endYear = startYear;
    }

    const years: number[] = [];

    for (let year = startYear; year <= endYear; year += 1) {
        years.push(year);
    }

    const maxDay = daysInMonth(
        Number(parts.year) || 2000,
        Number(parts.month) || 1,
    );

    return (
        <div
            id={id}
            role="group"
            aria-labelledby={labelId}
            aria-describedby={describedBy}
            aria-required={required || undefined}
            aria-invalid={invalid ? true : undefined}
            className="grid grid-cols-3 gap-2"
        >
            <select
                aria-label="Hari"
                disabled={disabled}
                value={parts.day}
                aria-invalid={invalid ? true : undefined}
                onChange={(event) =>
                    updateParts({ ...parts, day: event.target.value })
                }
                className={FORM_SELECT_CLASS}
            >
                <option value="">Hari</option>
                {Array.from({ length: maxDay }, (_, index) => index + 1).map(
                    (day) => (
                        <option key={day} value={String(day).padStart(2, '0')}>
                            {day}
                        </option>
                    ),
                )}
            </select>
            <select
                aria-label="Bulan"
                disabled={disabled}
                value={parts.month}
                aria-invalid={invalid ? true : undefined}
                onChange={(event) =>
                    updateParts({ ...parts, month: event.target.value })
                }
                className={FORM_SELECT_CLASS}
            >
                <option value="">Bulan</option>
                {MONTHS.map((month, index) => (
                    <option
                        key={month}
                        value={String(index + 1).padStart(2, '0')}
                    >
                        {month}
                    </option>
                ))}
            </select>
            <select
                aria-label="Tahun"
                disabled={disabled}
                value={parts.year}
                aria-invalid={invalid ? true : undefined}
                onChange={(event) =>
                    updateParts({ ...parts, year: event.target.value })
                }
                className={FORM_SELECT_CLASS}
            >
                <option value="">Tahun</option>
                {years.map((year) => (
                    <option key={year} value={String(year)}>
                        {year}
                    </option>
                ))}
            </select>
        </div>
    );
}
