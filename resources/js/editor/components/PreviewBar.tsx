import { safeUrl } from '../types';
import { Icon } from './Toolbar';

export interface PreviewBarProps {
    publicUrl: string;
    previewUrl: string;
    canEdit: boolean;
    publishing: boolean;
    onPublish(): void;
    onNotice(message: string, kind: 'success' | 'error'): void;
}

export function PreviewBar({ publicUrl, previewUrl, canEdit, publishing, onPublish, onNotice }: PreviewBarProps) {
    const copy = async (): Promise<void> => {
        try {
            await navigator.clipboard.writeText(publicUrl);
            onNotice('Публичная ссылка скопирована', 'success');
        } catch {
            onNotice('Не удалось скопировать ссылку. Выделите её вручную.', 'error');
        }
    };

    const openPreview = (): void => {
        if (!safeUrl(previewUrl)) {
            onNotice('Некорректный адрес предпросмотра.', 'error');

            return;
        }
        window.open(previewUrl, '_blank', 'noopener,noreferrer');
    };

    return (
        <div className="ed-previewbar" role="group" aria-label="Публикация и предпросмотр">
            <div className="ed-previewbar__url">
                <label htmlFor="ed-public-url">Публичная ссылка</label>
                <div className="ed-previewbar__url-row">
                    <input id="ed-public-url" value={publicUrl} readOnly aria-label="Публичная ссылка" />
                    <button type="button" className="ed-btn ed-btn--icon" aria-label="Копировать публичную ссылку" title="Копировать" onClick={() => void copy()}>
                        <Icon name="copy" />
                    </button>
                </div>
            </div>
            <button type="button" className="ed-btn" onClick={openPreview}>
                <Icon name="external" />
                Предпросмотр
            </button>
            <button type="button" className="ed-btn ed-btn--accent" disabled={!canEdit || publishing} onClick={onPublish}>
                <Icon name="upload" />
                {publishing ? 'Публикация…' : 'Опубликовать'}
            </button>
        </div>
    );
}
