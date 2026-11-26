import { useEffect, useRef, type KeyboardEvent as ReactKeyboardEvent, type ReactNode } from 'react';
import { Icon } from './Toolbar';

export interface ConfirmDialogProps {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    cancelLabel?: string;
    tone?: 'primary' | 'danger' | 'accent';
    onConfirm(): void;
    onCancel(): void;
    children?: ReactNode;
}

const FOCUSABLE = 'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/** Native <dialog> gives us a real modal focus trap and Escape handling. */
export function ConfirmDialog({
    open,
    title,
    description,
    confirmLabel,
    cancelLabel = 'Отмена',
    tone = 'primary',
    onConfirm,
    onCancel,
    children,
}: ConfirmDialogProps) {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const confirmRef = useRef<HTMLButtonElement>(null);
    const restoreFocusRef = useRef<HTMLElement | null>(null);

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) {
            return;
        }
        if (open && !dialog.open) {
            restoreFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            dialog.showModal();
            confirmRef.current?.focus();
        } else if (!open && dialog.open) {
            dialog.close();
            restoreFocusRef.current?.focus();
        }

        return () => {
            if (dialog.open) {
                dialog.close();
            }
            restoreFocusRef.current?.focus();
        };
    }, [open]);

    const keepFocusInside = (event: ReactKeyboardEvent<HTMLDialogElement>): void => {
        if (event.key !== 'Tab') {
            return;
        }
        const dialog = dialogRef.current;
        if (!dialog) {
            return;
        }
        const focusable = Array.from(dialog.querySelectorAll<HTMLElement>(FOCUSABLE));
        if (focusable.length === 0) {
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    return (
        <dialog
            className="ed-modal ed-confirm"
            ref={dialogRef}
            aria-labelledby="ed-confirm-title"
            aria-describedby={description ? 'ed-confirm-description' : undefined}
            onCancel={(event) => {
                event.preventDefault();
                onCancel();
            }}
            onKeyDown={keepFocusInside}
            onClick={(event) => {
                if (event.target === dialogRef.current) {
                    onCancel();
                }
            }}
        >
            <div className="ed-modal__head">
                <h2 id="ed-confirm-title" className="ed-modal__title">
                    {title}
                </h2>
                <button type="button" className="ed-btn ed-btn--icon" aria-label="Закрыть диалог" onClick={onCancel}>
                    <Icon name="close" />
                </button>
            </div>
            <div className="ed-modal__body ed-confirm__body">
                {description ? <p id="ed-confirm-description" className="ed-confirm__description">{description}</p> : null}
                {children}
                <div className="ed-confirm__actions">
                    <button type="button" className="ed-btn" onClick={onCancel}>
                        {cancelLabel}
                    </button>
                    <button
                        type="button"
                        ref={confirmRef}
                        className={`ed-btn ${tone === 'danger' ? 'ed-btn--danger' : tone === 'accent' ? 'ed-btn--accent' : 'ed-btn--primary'}`}
                        onClick={onConfirm}
                    >
                        {confirmLabel}
                    </button>
                </div>
            </div>
        </dialog>
    );
}
