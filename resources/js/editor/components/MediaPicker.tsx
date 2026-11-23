import { useEffect, useRef, useState, type DragEvent as ReactDragEvent } from 'react';
import type { EditorApi } from '../api';
import { errorMessage } from '../api';
import type { MediaAsset } from '../types';
import { safeUrl } from '../types';
import { Icon } from './Toolbar';

export interface MediaPickerProps {
    api: EditorApi;
    onClose(): void;
    onSelect(url: string): void;
    onNotice(message: string, kind: 'success' | 'error'): void;
}

function assetSize(bytes: number | null): string {
    if (bytes === null || !Number.isFinite(bytes)) {
        return '—';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function MediaPicker({ api, onClose, onSelect, onNotice }: MediaPickerProps) {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const searchRef = useRef<HTMLInputElement>(null);
    const restoreFocusRef = useRef<HTMLElement | null>(null);
    const [assets, setAssets] = useState<MediaAsset[]>([]);
    const [query, setQuery] = useState('');
    const [kind, setKind] = useState('all');
    const [loading, setLoading] = useState(true);
    const [uploading, setUploading] = useState(false);
    const [dragActive, setDragActive] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const dialog = dialogRef.current;
        if (dialog && !dialog.open) {
            restoreFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            dialog.showModal();
            searchRef.current?.focus();
        }

        return () => {
            if (dialog?.open) {
                dialog.close();
            }
            restoreFocusRef.current?.focus();
        };
    }, []);

    useEffect(() => {
        let cancelled = false;
        const timer = window.setTimeout(async () => {
            setLoading(true);
            try {
                const response = await api.listMedia({ q: query.trim(), kind });
                if (!cancelled) {
                    setAssets(response.data ?? []);
                    setError(null);
                }
            } catch (caught) {
                if (!cancelled) {
                    setError(errorMessage(caught));
                    setAssets([]);
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [api, query, kind]);

    const upload = async (file: File | undefined): Promise<void> => {
        if (!file) {
            return;
        }
        setUploading(true);
        setError(null);
        try {
            const asset = await api.uploadMedia(file);
            setAssets((current) => [asset, ...current]);
            onNotice(`Файл «${asset.name}» загружен`, 'success');
        } catch (caught) {
            const message = errorMessage(caught);
            setError(message);
            onNotice(message, 'error');
        } finally {
            setUploading(false);
        }
    };

    const handleDrop = (event: ReactDragEvent<HTMLLabelElement>): void => {
        event.preventDefault();
        setDragActive(false);
        void upload(event.dataTransfer.files[0]);
    };

    return (
        <dialog
            className="ed-modal"
            ref={dialogRef}
            aria-labelledby="ed-media-title"
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
        >
            <div className="ed-modal__head">
                <h2 id="ed-media-title" className="ed-modal__title">
                    Медиатека
                </h2>
                <button type="button" className="ed-btn ed-btn--icon" aria-label="Закрыть медиатеку" onClick={onClose}>
                    <Icon name="close" />
                </button>
            </div>
            <div className="ed-modal__filters">
                <div className="ed-field">
                    <label className="ed-field__label" htmlFor="ed-media-search">Поиск</label>
                    <div className="ed-field__control">
                        <input id="ed-media-search" ref={searchRef} type="search" value={query} placeholder="Название файла" onChange={(event) => setQuery(event.target.value)} />
                        <Icon name="search" />
                    </div>
                </div>
                <div className="ed-field">
                    <label className="ed-field__label" htmlFor="ed-media-kind">Тип</label>
                    <select id="ed-media-kind" value={kind} onChange={(event) => setKind(event.target.value)}>
                        <option value="all">Все</option>
                        <option value="image">Изображения</option>
                        <option value="video">Видео</option>
                        <option value="audio">Аудио</option>
                        <option value="document">Документы</option>
                    </select>
                </div>
            </div>
            <div className="ed-modal__body">
                {error ? <p className="ed-error" role="alert">{error}</p> : null}
                <label
                    className={`ed-dropzone${dragActive ? ' is-active' : ''}`}
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDragActive(true);
                    }}
                    onDragLeave={() => setDragActive(false)}
                    onDrop={handleDrop}
                >
                    <input
                        className="ed-dropzone__input"
                        type="file"
                        aria-label="Загрузить файл"
                        disabled={uploading}
                        onChange={(event) => {
                            void upload(event.target.files?.[0]);
                            event.target.value = '';
                        }}
                    />
                    <Icon name="upload" />
                    <span>{uploading ? 'Загрузка…' : 'Перетащите файл сюда или нажмите для выбора'}</span>
                    <small>Изображения до 100 MB, видео до 250 MB</small>
                </label>

                {loading ? <p className="ed-empty" role="status" aria-busy="true">Загрузка списка…</p> : null}
                {!loading && assets.length === 0 && !error ? <p className="ed-empty">Ничего не найдено. Измените запрос или загрузите файл.</p> : null}
                <div className="ed-media-grid">
                    {assets.map((asset) => {
                        const url = safeUrl(asset.url);
                        const thumb = safeUrl(asset.thumbnailUrl) ?? url;
                        const disabled = !url || asset.status === 'failed';

                        return (
                            <button
                                type="button"
                                className="ed-media-card"
                                key={asset.id}
                                disabled={disabled}
                                title={disabled ? 'Файл недоступен' : `Выбрать ${asset.name}`}
                                onClick={() => {
                                    if (url) {
                                        onSelect(url);
                                    }
                                }}
                            >
                                <span className="ed-media-card__thumb">
                                    {thumb ? <img src={thumb} alt="" loading="lazy" /> : <Icon name="upload" />}
                                </span>
                                <span className="ed-media-card__name">{asset.name}</span>
                                <span className="ed-media-card__meta">
                                    {asset.kind} · {asset.status} · {assetSize(asset.sizeBytes)}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>
        </dialog>
    );
}
