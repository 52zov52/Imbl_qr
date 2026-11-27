import { useEffect, useId, useRef, useState, type ChangeEvent as ReactChangeEvent, type KeyboardEvent as ReactKeyboardEvent } from 'react';

export interface NumberFieldProps {
    label?: string;
    value: number | undefined;
    onCommit(value: number | undefined): void;
    min?: number;
    max?: number;
    step?: number;
    disabled?: boolean;
    /** Convenience alias used by Inspector fields. */
    canEdit?: boolean;
    hint?: string;
    compact?: boolean;
    ariaLabel?: string;
}

function format(value: number | undefined): string {
    return value === undefined ? '' : String(value);
}

function parse(raw: string): number | null {
    if (raw.trim() === '') {
        return null;
    }
    const parsed = Number(raw);

    return Number.isFinite(parsed) ? parsed : null;
}

/**
 * Keeps the raw text while the administrator types, but applies valid values
 * immediately. Intermediate states such as "-" or "1." never become NaN, and
 * blur/Enter only normalizes and clamps the draft.
 */
export function NumberField({
    label,
    value,
    onCommit,
    min,
    max,
    step,
    disabled = false,
    canEdit = true,
    hint,
    compact = false,
    ariaLabel,
}: NumberFieldProps) {
    const generatedId = useId();
    const [draft, setDraft] = useState(() => format(value));
    const [focused, setFocused] = useState(false);
    const cancelledRef = useRef(false);
    const focusValueRef = useRef(value);
    const id = generatedId;
    const lower = min ?? -Number.MAX_SAFE_INTEGER;
    const upper = max ?? Number.MAX_SAFE_INTEGER;

    useEffect(() => {
        if (!focused) {
            setDraft(format(value));
        }
    }, [value, focused]);

    const commit = (): void => {
        if (cancelledRef.current) {
            cancelledRef.current = false;

            return;
        }
        const raw = draft.trim();
        if (raw === '') {
            setDraft(format(value));
            if (value !== undefined) {
                onCommit(undefined);
            }

            return;
        }
        const parsed = parse(raw);
        if (parsed === null) {
            setDraft(format(value));

            return;
        }
        const next = Math.max(lower, Math.min(upper, parsed));
        setDraft(format(next));
        if (next !== value) {
            onCommit(next);
        }
    };

    const handleChange = (event: ReactChangeEvent<HTMLInputElement>): void => {
        const raw = event.target.value;
        setDraft(raw);
        const parsed = parse(raw);
        if (parsed !== null && parsed >= lower && parsed <= upper && parsed !== value) {
            onCommit(parsed);
        }
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLInputElement>): void => {
        event.stopPropagation();
        if (event.key === 'Enter') {
            event.preventDefault();
            event.currentTarget.blur();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            cancelledRef.current = true;
            const original = focusValueRef.current;
            setDraft(format(original));
            if (original !== value) {
                onCommit(original);
            }
            event.currentTarget.blur();
        }
    };

    const input = (
        <input
            id={label ? id : undefined}
            type="number"
            inputMode="decimal"
            min={min}
            max={max}
            step={step}
            value={draft}
            disabled={disabled || !canEdit}
            aria-label={ariaLabel ?? label}
            onChange={handleChange}
            onFocus={() => {
                setFocused(true);
                focusValueRef.current = value;
            }}
            onBlur={() => {
                setFocused(false);
                commit();
            }}
            onKeyDown={handleKeyDown}
        />
    );

    return (
        <div className={`ed-field${compact ? ' ed-field--compact' : ''}`}>
            {label ? (
                <label className="ed-field__label" htmlFor={id}>
                    {label}
                </label>
            ) : null}
            <div className="ed-field__control">{input}</div>
            {hint ? <p className="ed-field__hint">{hint}</p> : null}
        </div>
    );
}
