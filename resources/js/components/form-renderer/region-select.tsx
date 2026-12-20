import { Check, ChevronDown, Loader2, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { ApiError, apiGet } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { RegionLevel, RegionListResponse, RegionOption } from '@/types';

type RegionSelectProps = {
    id: string;
    level: RegionLevel;
    value: string | null;
    onChange: (value: string | null) => void;
    parentCode?: string | null;
    parentLabel?: string | null;
    placeholder?: string | null;
    disabled?: boolean;
    error?: string | null;
    describedBy?: string;
    labelId?: string;
    required?: boolean;
};

function isAbortError(error: unknown): boolean {
    return (
        typeof error === 'object' &&
        error !== null &&
        'name' in error &&
        (error as { name?: string }).name === 'AbortError'
    );
}

function defaultPlaceholder(level: RegionLevel): string {
    switch (level) {
        case 'province':
            return 'Pilih provinsi';
        case 'regency':
            return 'Pilih kabupaten/kota';
        case 'district':
            return 'Pilih kecamatan';
        case 'village':
            return 'Pilih desa';
    }
}

/**
 * Combobox wilayah dengan pencarian server-side (`GET /regions/{level}`).
 * - provinsi: tanpa parent_code;
 * - level lain: parent_code wajib diambil dari jawaban field induk;
 * - memilih induk baru direset oleh parent (FormRenderer mengosongkan jawaban ini).
 */
export function RegionSelect({
    id,
    level,
    value,
    onChange,
    parentCode,
    parentLabel,
    placeholder,
    disabled = false,
    error,
    describedBy,
    labelId,
    required,
}: RegionSelectProps) {
    const listboxId = useId();
    const wrapperRef = useRef<HTMLDivElement | null>(null);
    const namesRef = useRef<Map<string, string>>(new Map());
    const requestIdRef = useRef(0);

    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [options, setOptions] = useState<RegionOption[]>([]);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [activeIndex, setActiveIndex] = useState(-1);
    const [reloadToken, setReloadToken] = useState(0);

    const needsParent = level !== 'province';
    const hasParent =
        !needsParent ||
        (typeof parentCode === 'string' && parentCode.trim() !== '');
    const isDisabled = disabled || !hasParent;

    const selectedCode = typeof value === 'string' && value !== '' ? value : '';
    const selectedName = selectedCode
        ? (options.find((option) => option.code === selectedCode)?.name ??
          namesRef.current.get(selectedCode) ??
          selectedCode)
        : '';
    const displayLabel = selectedName;

    const parentHintId =
        needsParent && !hasParent ? `${id}-parent-hint` : undefined;
    const combinedDescribedBy =
        [describedBy, parentHintId].filter(Boolean).join(' ') || undefined;

    const close = (): void => {
        setOpen(false);
        setSearch('');
        setActiveIndex(-1);
    };

    // Reset pencarian/opsi saat level atau induk berubah.
    useEffect(() => {
        setOpen(false);
        setSearch('');
        setActiveIndex(-1);
        setOptions([]);
        setLoadError(null);
        setLoading(false);
    }, [level, parentCode]);

    useEffect(() => {
        if (isDisabled || disabled) {
            setOptions([]);
            setLoading(false);
            setLoadError(null);

            return;
        }

        const controller = new AbortController();
        const keyword = search.trim();
        const delay = keyword === '' ? 0 : 250;

        const timer = window.setTimeout(() => {
            const requestId = requestIdRef.current + 1;
            requestIdRef.current = requestId;

            setLoading(true);
            setLoadError(null);

            const params = new URLSearchParams();

            if (needsParent && parentCode) {
                params.set('parent_code', parentCode);
            }

            if (keyword !== '') {
                params.set('search', keyword.slice(0, 100));
            }

            params.set('limit', '100');

            const url = `/regions/${level}?${params.toString()}`;

            void apiGet<RegionListResponse>(url, controller.signal)
                .then((payload) => {
                    if (
                        controller.signal.aborted ||
                        requestId !== requestIdRef.current
                    ) {
                        return;
                    }

                    const list: RegionOption[] = Array.isArray(payload?.data)
                        ? payload.data.filter(
                              (item): item is RegionOption =>
                                  Boolean(item) &&
                                  typeof item.code === 'string' &&
                                  typeof item.name === 'string',
                          )
                        : [];

                    for (const item of list) {
                        namesRef.current.set(item.code, item.name);
                    }

                    setOptions(list);
                    setActiveIndex(-1);
                })
                .catch((caught: unknown) => {
                    if (
                        controller.signal.aborted ||
                        requestId !== requestIdRef.current ||
                        isAbortError(caught)
                    ) {
                        return;
                    }

                    setOptions([]);
                    setLoadError(
                        caught instanceof ApiError
                            ? caught.message
                            : 'Gagal memuat data wilayah. Silakan coba lagi.',
                    );
                })
                .finally(() => {
                    if (
                        !controller.signal.aborted &&
                        requestId === requestIdRef.current
                    ) {
                        setLoading(false);
                    }
                });
        }, delay);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [
        level,
        needsParent,
        parentCode,
        isDisabled,
        disabled,
        search,
        reloadToken,
    ]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const handlePointerDown = (event: PointerEvent): void => {
            if (
                wrapperRef.current &&
                event.target instanceof Node &&
                !wrapperRef.current.contains(event.target)
            ) {
                close();
            }
        };

        document.addEventListener('pointerdown', handlePointerDown);

        return () => {
            document.removeEventListener('pointerdown', handlePointerDown);
        };
    }, [open]);

    const selectOption = (option: RegionOption): void => {
        namesRef.current.set(option.code, option.name);
        onChange(option.code);
        close();
    };

    const moveActive = (delta: number): void => {
        if (options.length === 0) {
            return;
        }

        setActiveIndex((current) => {
            if (current < 0) {
                return delta > 0 ? 0 : options.length - 1;
            }

            const next = current + delta;

            if (next < 0) {
                return options.length - 1;
            }

            if (next >= options.length) {
                return 0;
            }

            return next;
        });
    };

    const handleKeyDown = (
        event: React.KeyboardEvent<HTMLInputElement>,
    ): void => {
        if (isDisabled) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();

            if (!open) {
                setOpen(true);
            } else {
                moveActive(1);
            }

            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();

            if (!open) {
                setOpen(true);
            } else {
                moveActive(-1);
            }

            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();

            if (!open) {
                setOpen(true);

                return;
            }

            if (activeIndex >= 0 && options[activeIndex]) {
                selectOption(options[activeIndex]);
            }

            return;
        }

        if (event.key === 'Escape') {
            if (open) {
                event.preventDefault();
                close();
            }

            return;
        }

        if (event.key === 'Tab') {
            close();
        }
    };

    const activeOptionId =
        open && activeIndex >= 0 && options[activeIndex]
            ? `${listboxId}-opt-${activeIndex}`
            : undefined;

    return (
        <div
            ref={wrapperRef}
            className="relative"
            onBlur={(event) => {
                const nextTarget = event.relatedTarget as Node | null;

                if (!event.currentTarget.contains(nextTarget)) {
                    close();
                }
            }}
        >
            <div className="relative">
                <Input
                    id={id}
                    type="text"
                    role="combobox"
                    autoComplete="off"
                    aria-expanded={open}
                    aria-controls={listboxId}
                    aria-autocomplete="list"
                    aria-haspopup="listbox"
                    aria-activedescendant={activeOptionId}
                    aria-required={required || undefined}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={combinedDescribedBy}
                    disabled={isDisabled}
                    value={open ? search : displayLabel}
                    placeholder={
                        selectedName !== ''
                            ? selectedName
                            : (placeholder ?? defaultPlaceholder(level))
                    }
                    onFocus={() => {
                        if (!isDisabled) {
                            setOpen(true);
                        }
                    }}
                    onClick={() => {
                        if (!isDisabled) {
                            setOpen(true);
                        }
                    }}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setOpen(true);
                        setActiveIndex(-1);
                    }}
                    onKeyDown={handleKeyDown}
                    className={cn(
                        'pr-16',
                        !open && selectedCode === '' && 'text-muted-foreground',
                    )}
                />
                <div className="absolute inset-y-0 right-1 flex items-center gap-1">
                    {selectedCode !== '' && !isDisabled && (
                        <button
                            type="button"
                            aria-label="Kosongkan pilihan wilayah"
                            onMouseDown={(event) => event.preventDefault()}
                            onClick={() => {
                                onChange(null);
                                close();
                            }}
                            className="flex size-7 items-center justify-center rounded-sm text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1"
                        >
                            <X className="size-3.5" aria-hidden="true" />
                        </button>
                    )}
                    <button
                        type="button"
                        tabIndex={-1}
                        aria-hidden="true"
                        disabled={isDisabled}
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={() => {
                            if (!isDisabled) {
                                if (open) {
                                    close();
                                } else {
                                    setOpen(true);
                                }
                            }
                        }}
                        className="flex size-7 items-center justify-center text-muted-foreground"
                    >
                        <ChevronDown className="size-4" aria-hidden="true" />
                    </button>
                </div>
            </div>

            {open && !isDisabled && (
                <div
                    id={listboxId}
                    role="listbox"
                    aria-labelledby={labelId}
                    className="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-border bg-card p-1 text-sm text-foreground shadow-md"
                >
                    {loading ? (
                        <div
                            role="status"
                            aria-live="polite"
                            className="flex items-center gap-2 px-2 py-3 text-muted-foreground"
                        >
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            Memuat wilayah...
                        </div>
                    ) : loadError ? (
                        <div
                            role="alert"
                            className="space-y-2 px-2 py-3 text-destructive"
                        >
                            <p>{loadError}</p>
                            <button
                                type="button"
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() =>
                                    setReloadToken((current) => current + 1)
                                }
                                className="rounded-md border border-border px-2 py-1 text-xs font-medium text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1"
                            >
                                Coba lagi
                            </button>
                        </div>
                    ) : options.length === 0 ? (
                        <p className="px-2 py-3 text-muted-foreground">
                            Wilayah tidak ditemukan.
                        </p>
                    ) : (
                        options.map((option, index) => {
                            const isSelected = option.code === selectedCode;
                            const isActive = index === activeIndex;

                            return (
                                <button
                                    key={option.code}
                                    id={`${listboxId}-opt-${index}`}
                                    type="button"
                                    role="option"
                                    aria-selected={isSelected}
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onMouseEnter={() => setActiveIndex(index)}
                                    onClick={() => selectOption(option)}
                                    className={cn(
                                        'flex w-full items-center justify-between gap-2 rounded-sm px-2 py-2 text-left outline-none',
                                        isActive &&
                                            'bg-accent text-accent-foreground',
                                        isSelected && 'font-medium',
                                    )}
                                >
                                    <span className="min-w-0 flex-1 truncate">
                                        {option.name}
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1.5">
                                        <span className="text-xs text-muted-foreground">
                                            {option.code}
                                        </span>
                                        {isSelected && (
                                            <Check
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </span>
                                </button>
                            );
                        })
                    )}
                </div>
            )}

            {parentHintId && (
                <p
                    id={parentHintId}
                    className="mt-1 text-xs"
                    style={{
                        color: 'color-mix(in srgb, var(--form-text) 65%, transparent)',
                    }}
                >
                    Pilih {parentLabel ?? 'wilayah induk'} terlebih dahulu.
                </p>
            )}
        </div>
    );
}
