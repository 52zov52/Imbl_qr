import type { Device, SaveState, Toast } from '../types';
import { Icon } from './Toolbar';

export interface StatusBarProps {
    saveState: SaveState;
    toast: Toast | null;
    onDismissToast(): void;
    readOnly: boolean;
    lockMessage: string;
    nodeCount: number;
    device: Device;
    zoom: number;
    lastSavedAt: string | null;
}

const SAVE_LABELS: Record<SaveState, string> = {
    saved: 'Сохранено',
    saving: 'Сохранение…',
    unsaved: 'Несохранённые изменения',
    error: 'Ошибка сохранения',
};

export function StatusBar({ saveState, toast, onDismissToast, readOnly, lockMessage, nodeCount, device, zoom, lastSavedAt }: StatusBarProps) {
    const stateText = SAVE_LABELS[saveState];
    const icon = saveState === 'saved' ? 'check' : saveState === 'error' ? 'alert' : 'save';

    return (
        <footer className="ed-statusbar">
            <span className={`ed-save-badge ed-save--${saveState}`}>
                <Icon name={icon} />
                {stateText}
            </span>
            <span className="ed-statusbar__sep" aria-hidden="true" />
            <span className={`ed-lock-badge${readOnly ? ' is-readonly' : ''}`}>{readOnly ? `Только чтение · ${lockMessage}` : 'Редактирование'}</span>
            <span className="ed-statusbar__spacer" />
            <span className="ed-statusbar__meta">Слоёв: {nodeCount}</span>
            <span className="ed-statusbar__sep" aria-hidden="true" />
            <span className="ed-statusbar__meta">{device} · {zoom}%</span>
            {lastSavedAt ? <span className="ed-statusbar__meta">Последняя запись: {lastSavedAt}</span> : null}
            <span className="ed-statusbar__hint">Ctrl+S — сохранить · Ctrl+Z — отменить · Ctrl+Shift+Z — повторить</span>
            <div className="ed-sr-only" aria-live="polite" aria-atomic="true">
                {stateText}
            </div>
            <div className="ed-toast-slot" aria-live="polite" aria-atomic="true">
                {toast ? (
                    <div className={`ed-toast ed-toast--${toast.kind}`} role={toast.kind === 'error' ? 'alert' : 'status'}>
                        <Icon name={toast.kind === 'error' || toast.kind === 'info' ? 'alert' : 'check'} />
                        <span>{toast.message}</span>
                        <button type="button" aria-label="Скрыть уведомление" onClick={onDismissToast}>
                            <Icon name="close" />
                        </button>
                    </div>
                ) : null}
            </div>
        </footer>
    );
}
