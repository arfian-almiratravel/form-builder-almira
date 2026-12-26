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
