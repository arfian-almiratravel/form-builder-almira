import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import { FORM_SELECT_CLASS } from './field-controls';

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

const WEEKDAYS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

type DateValue = {
    year: number;
    month: number;
    day: number;
};

type CalendarCell = {
    iso: string;
    day: number;
    inCurrentMonth: boolean;
};

function daysInMonth(year: number, month: number): number {
    if (!Number.isInteger(month) || month < 1 || month > 12) {
        return 31;
    }

    const safeYear = Number.isInteger(year) && year > 0 ? year : 2000;

    return new Date(Date.UTC(safeYear, month, 0)).getUTCDate();
}

function formatIsoDate(year: number, month: number, day: number): string {
    return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function parseIsoDate(value: string | null | undefined): DateValue | null {
    if (!value || !ISO_DATE_PATTERN.test(value)) {
        return null;
    }

    const year = Number(value.slice(0, 4));
    const month = Number(value.slice(5, 7));
    const day = Number(value.slice(8, 10));

    if (
        !Number.isInteger(year) ||
        !Number.isInteger(month) ||
        !Number.isInteger(day) ||
        year < 1 ||
        month < 1 ||
        month > 12
    ) {
        return null;
    }

    if (day < 1 || day > daysInMonth(year, month)) {
        return null;
    }

    return { year, month, day };
}

function formatDisplayDate(date: DateValue): string {
    return `${date.day} ${MONTHS[date.month - 1]} ${date.year}`;
}

function todayIsoDate(): string {
    const now = new Date();

    return formatIsoDate(now.getFullYear(), now.getMonth() + 1, now.getDate());
}

function buildCalendarCells(year: number, month: number): CalendarCell[] {
    const firstWeekday = new Date(Date.UTC(year, month - 1, 1)).getUTCDay();
    const totalDays = daysInMonth(year, month);
    const previousMonth = month === 1 ? 12 : month - 1;
    const previousYear = month === 1 ? year - 1 : year;
    const nextMonth = month === 12 ? 1 : month + 1;
    const nextYear = month === 12 ? year + 1 : year;
    const previousMonthDays = daysInMonth(previousYear, previousMonth);
    const cells: CalendarCell[] = [];

    for (let index = firstWeekday - 1; index >= 0; index -= 1) {
        const day = previousMonthDays - index;
        cells.push({
            iso: formatIsoDate(previousYear, previousMonth, day),
            day,
            inCurrentMonth: false,
        });
    }

    for (let day = 1; day <= totalDays; day += 1) {
        cells.push({
            iso: formatIsoDate(year, month, day),
            day,
            inCurrentMonth: true,
        });
    }

    const trailingDays = (7 - (cells.length % 7)) % 7;

    for (let day = 1; day <= trailingDays; day += 1) {
        cells.push({
            iso: formatIsoDate(nextYear, nextMonth, day),
            day,
            inCurrentMonth: false,
        });
    }

    return cells;
}

type DatePartsFieldProps = {
    id: string;
    value: string | null;
    onChange: (value: string | null) => void;
    disabled?: boolean;
    placeholder?: string | null;
    describedBy?: string;
    invalid?: boolean;
    required?: boolean;
    labelId?: string;
    minDate?: string | null;
    maxDate?: string | null;
    embedded?: boolean;
};

export function DatePartsField({
    id,
    value,
    onChange,
    disabled = false,
    placeholder,
    describedBy,
    invalid,
    required,
    labelId,
    minDate,
    maxDate,
    embedded = false,
}: DatePartsFieldProps) {
    const wrapperRef = useRef<HTMLDivElement | null>(null);
    const triggerRef = useRef<HTMLButtonElement | null>(null);
    const [open, setOpen] = useState(false);
    const [placement, setPlacement] = useState<'bottom' | 'top'>('bottom');
    const [align, setAlign] = useState<'left' | 'right'>('left');

    const selected = parseIsoDate(value);
    const parsedMin = parseIsoDate(minDate);
    const parsedMax = parseIsoDate(maxDate);
    const minIso = parsedMin
        ? formatIsoDate(parsedMin.year, parsedMin.month, parsedMin.day)
        : null;
    const maxIso = parsedMax
        ? formatIsoDate(parsedMax.year, parsedMax.month, parsedMax.day)
        : null;
    const todayIso = todayIsoDate();

    const referenceView = selected ?? parsedMin ?? parsedMax;
    const defaultYear = referenceView?.year ?? new Date().getFullYear();
    const defaultMonth = referenceView?.month ?? new Date().getMonth() + 1;
    const [view, setView] = useState<{ year: number; month: number }>({
        year: defaultYear,
        month: defaultMonth,
    });

    const minView = parsedMin ?? { year: 1900, month: 1 };
    const maxView = parsedMax ?? { year: 2100, month: 12 };

    const canGoPrevious =
        view.year > minView.year ||
        (view.year === minView.year && view.month > minView.month);
    const canGoNext =
        view.year < maxView.year ||
        (view.year === maxView.year && view.month < maxView.month);

    useEffect(() => {
        if (!open) {
            return;
        }

        const handlePointerDown = (event: PointerEvent): void => {
            if (
                wrapperRef.current &&
                !wrapperRef.current.contains(event.target as Node)
            ) {
                setOpen(false);
            }
        };
        const handleKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setOpen(false);
                triggerRef.current?.focus();
            }
        };

        document.addEventListener('pointerdown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('pointerdown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [open]);

    useEffect(() => {
        if (disabled) {
            setOpen(false);
        }
    }, [disabled]);

    const openPicker = (): void => {
        if (disabled) {
            return;
        }

        if (open) {
            setOpen(false);

            return;
        }

        const base = selected ?? parsedMin ?? parsedMax;
        let nextYear = base?.year ?? new Date().getFullYear();
        let nextMonth = base?.month ?? new Date().getMonth() + 1;

        if (
            nextYear < minView.year ||
            (nextYear === minView.year && nextMonth < minView.month)
        ) {
            nextYear = minView.year;
            nextMonth = minView.month;
        } else if (
            nextYear > maxView.year ||
            (nextYear === maxView.year && nextMonth > maxView.month)
        ) {
            nextYear = maxView.year;
            nextMonth = maxView.month;
        }

        setView({ year: nextYear, month: nextMonth });

        const rect = wrapperRef.current?.getBoundingClientRect();

        if (rect && typeof window !== 'undefined') {
            setPlacement(
                window.innerHeight - rect.bottom < 380 ? 'top' : 'bottom',
            );
            setAlign(window.innerWidth - rect.left < 340 ? 'right' : 'left');
        }

        setOpen(true);
    };

    const moveMonth = (delta: number): void => {
        if (delta < 0 && !canGoPrevious) {
            return;
        }

        if (delta > 0 && !canGoNext) {
            return;
        }

        let year = view.year;
        let month = view.month + delta;

        if (month < 1) {
            month = 12;
            year -= 1;
        } else if (month > 12) {
            month = 1;
            year += 1;
        }

        setView({ year, month });
    };

    const selectDate = (iso: string): void => {
        onChange(iso);
        setOpen(false);
        triggerRef.current?.focus();
    };

    const clearDate = (): void => {
        onChange(null);
        setOpen(false);
        triggerRef.current?.focus();
    };

    const cells = open ? buildCalendarCells(view.year, view.month) : [];
    const todayDisabled =
        todayIso < (minIso ?? '0000-01-01') ||
        todayIso > (maxIso ?? '9999-12-31');

    return (
        <div ref={wrapperRef} className="relative w-full">
            <button
                ref={triggerRef}
                id={id}
                type="button"
                disabled={disabled}
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-controls={`${id}-datepicker-panel`}
                aria-labelledby={labelId}
                aria-describedby={describedBy}
                aria-required={required || undefined}
                aria-invalid={invalid ? true : undefined}
                onClick={openPicker}
                className={cn(
                    FORM_SELECT_CLASS,
                    'flex items-center justify-between gap-2 text-left aria-invalid:border-destructive',
                )}
                style={{
                    borderColor: invalid
                        ? undefined
                        : 'color-mix(in srgb, var(--form-text) 22%, transparent)',
                    color: selected
                        ? 'var(--form-text)'
                        : 'color-mix(in srgb, var(--form-text) 55%, transparent)',
                }}
            >
                <span className="min-w-0 truncate">
                    {selected
                        ? formatDisplayDate(selected)
                        : placeholder || 'Pilih tanggal'}
                </span>
                <CalendarDays
                    className="size-4 shrink-0 opacity-60"
                    aria-hidden="true"
                />
            </button>

            {open && (
                <div
                    id={`${id}-datepicker-panel`}
                    role="dialog"
                    aria-label="Pilih tanggal"
                    className={cn(
                        'z-50 rounded-xl border p-3 shadow-lg',
                        embedded
                            ? 'relative mt-2 w-full max-w-[19rem]'
                            : cn(
                                  'absolute w-[19rem] max-w-[calc(100vw-2rem)]',
                                  placement === 'bottom'
                                      ? 'top-full mt-2'
                                      : 'bottom-full mb-2',
                                  align === 'left' ? 'left-0' : 'right-0',
                              ),
                    )}
                    style={{
                        backgroundColor: 'var(--form-surface)',
                        borderColor:
                            'color-mix(in srgb, var(--form-text) 16%, transparent)',
                        color: 'var(--form-text)',
                    }}
                >
                    <div className="flex items-center justify-between gap-2">
                        <button
                            type="button"
                            aria-label="Bulan sebelumnya"
                            disabled={!canGoPrevious}
                            onClick={() => moveMonth(-1)}
                            className="form-datepicker-nav inline-flex size-8 items-center justify-center rounded-md transition-colors outline-none focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-30"
                        >
                            <ChevronLeft
                                className="size-4"
                                aria-hidden="true"
                            />
                        </button>
                        <p className="text-sm font-semibold" aria-live="polite">
                            {MONTHS[view.month - 1]} {view.year}
                        </p>
                        <button
                            type="button"
                            aria-label="Bulan berikutnya"
                            disabled={!canGoNext}
                            onClick={() => moveMonth(1)}
                            className="form-datepicker-nav inline-flex size-8 items-center justify-center rounded-md transition-colors outline-none focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-30"
                        >
                            <ChevronRight
                                className="size-4"
                                aria-hidden="true"
                            />
                        </button>
                    </div>

                    <div className="mt-3 grid grid-cols-7 text-center text-xs opacity-60">
                        {WEEKDAYS.map((weekday) => (
                            <div
                                key={weekday}
                                className="py-1 font-medium"
                                aria-hidden="true"
                            >
                                {weekday}
                            </div>
                        ))}
                    </div>

                    <div className="mt-1 grid grid-cols-7 gap-1">
                        {cells.map((cell) => {
                            const isSelected = value === cell.iso;
                            const isToday = todayIso === cell.iso;
                            const isDisabled =
                                disabled ||
                                (minIso !== null && cell.iso < minIso) ||
                                (maxIso !== null && cell.iso > maxIso);
                            const cellDate = parseIsoDate(cell.iso);

                            return (
                                <button
                                    key={cell.iso}
                                    type="button"
                                    data-selected={
                                        isSelected ? 'true' : 'false'
                                    }
                                    aria-label={
                                        cellDate
                                            ? formatDisplayDate(cellDate)
                                            : cell.iso
                                    }
                                    aria-pressed={isSelected}
                                    disabled={isDisabled}
                                    onClick={() => selectDate(cell.iso)}
                                    className="form-datepicker-day flex h-9 w-full items-center justify-center rounded-md text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-30"
                                    style={{
                                        backgroundColor: isSelected
                                            ? 'var(--form-primary)'
                                            : 'transparent',
                                        color: isSelected
                                            ? 'var(--form-button-text)'
                                            : cell.inCurrentMonth
                                              ? 'var(--form-text)'
                                              : 'color-mix(in srgb, var(--form-text) 45%, transparent)',
                                        fontWeight:
                                            isSelected || isToday ? 600 : 500,
                                        boxShadow:
                                            isToday && !isSelected
                                                ? 'inset 0 0 0 1px color-mix(in srgb, var(--form-primary) 55%, transparent)'
                                                : undefined,
                                    }}
                                >
                                    {cell.day}
                                </button>
                            );
                        })}
                    </div>

                    <div
                        className="mt-2 flex items-center justify-between gap-2 border-t pt-2"
                        style={{
                            borderColor:
                                'color-mix(in srgb, var(--form-text) 12%, transparent)',
                        }}
                    >
                        <button
                            type="button"
                            disabled={todayDisabled}
                            onClick={() => selectDate(todayIso)}
                            className="rounded-md px-2 py-1 text-xs font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40"
                            style={{ color: 'var(--form-primary)' }}
                        >
                            Hari ini
                        </button>
                        {value !== null && (
                            <button
                                type="button"
                                onClick={clearDate}
                                className="rounded-md px-2 py-1 text-xs font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2"
                                style={{ color: 'var(--form-text)' }}
                            >
                                Hapus tanggal
                            </button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
