import { useCallback, useEffect, useMemo, useRef, useState, type DragEvent as ReactDragEvent, type KeyboardEvent as ReactKeyboardEvent } from 'react';
import type { EditorApi } from '../api';
import { errorCode, errorMessage } from '../api';
import type { MediaAsset, MediaPagination, MediaSelection } from '../types';
import { isValidVariantKey, safeUrl } from '../types';
import { Icon } from './Toolbar';

export interface MediaPickerProps {
    api: EditorApi;
    canEdit: boolean;
    accept?: string;
    imageMaxBytes: number;
    videoMaxBytes: number;
    onClose(): void;
    onSelect(selection: MediaSelection): void;
    onNotice(message: string, kind: 'success' | 'error' | 'info'): void;
}

/** Mirrors App\Services\MediaService::MIME_KINDS so the picker never offers uploads the server rejects. */
export function mediaAccept(kind: string): string {
    if (kind === 'image') {
        return 'image/jpeg,image/png,image/webp,image/gif,image/svg+xml';
    }
    if (kind === 'video') {
        return 'video/mp4,video/webm';
    }
    if (kind === 'audio') {
        return 'audio/mpeg,audio/wav,audio/x-wav,audio/ogg,audio/mp4,audio/x-m4a';
    }
    if (kind === 'document') {
        return 'application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/zip,text/plain';
    }

    return '*/*';
}

function kindFromAccept(accept: string): string {
    if (accept.startsWith('image/')) {
        return 'image';
    }
    if (accept.startsWith('video/')) {
        return 'video';
    }
    if (accept.startsWith('audio/')) {
        return 'audio';
    }
    if (accept.startsWith('application/pdf') || accept.startsWith('application/vnd.openxmlformats') || accept.startsWith('application/zip') || accept.startsWith('text/plain')) {
        return 'document';
    }

    return 'all';
}

function fileMatchesAccept(file: File, accept: string): boolean {
    if (!accept || accept === '*/*') {
        return true;
    }
    const patterns = accept.split(',').map((part) => part.trim().toLowerCase()).filter(Boolean);

    return patterns.some((pattern) => {
        if (pattern.startsWith('.')) {
            return file.name.toLowerCase().endsWith(pattern);
        }
        if (pattern.endsWith('/*')) {
            return file.type.toLowerCase().startsWith(pattern.slice(0, -1));
        }

        return file.type.toLowerCase() === pattern;
    });
}

function parseSrcset(srcset: string | undefined): Record<string, string> {
    if (!srcset) {
        return {};
    }
    const result: Record<string, string> = {};
    for (const part of srcset.split(',')) {
        const [url, descriptor, ...rest] = part.trim().split(/\s+/);
        if (!url || !descriptor || rest.length > 0) {
            continue;
        }
        const width = /^(\d+)w$/.exec(descriptor);
        if (width) {
            result[width[1]] = url;
            continue;
        }
        const dpr = /^(\d+(?:\.\d+)?)x$/i.exec(descriptor);
        if (dpr) {
            result[`${dpr[1]}x`] = url;
        }
    }

    return result;
}

function srcsetDescriptor(key: string): string {
    return key.toLowerCase().endsWith('x') ? key : `${key}w`;
}

function toSelection(asset: MediaAsset): MediaSelection | null {
    const url = safeUrl(asset.url);
    if (!url) {
        return null;
    }
    const sourceVariants = asset.variants ?? parseSrcset(asset.srcset);
    const variants: Record<string, string> = {};
    for (const [key, value] of Object.entries(sourceVariants)) {
        const safeVariant = safeUrl(value);
        if (safeVariant && isValidVariantKey(key)) {
            variants[key] = safeVariant;
        }
    }
    const srcset = asset.srcset ?? Object.entries(variants).map(([key, value]) => `${value} ${srcsetDescriptor(key)}`).join(', ');

    return {
        url,
        name: asset.name,
        kind: asset.kind,
        poster: safeUrl(asset.posterUrl),
        width: typeof asset.width === 'number' && Number.isFinite(asset.width) ? asset.width : null,
        height: typeof asset.height === 'number' && Number.isFinite(asset.height) ? asset.height : null,
        variants,
        srcset,
        mimeType: typeof asset.mimeType === 'string' ? asset.mimeType : null,
    };
}

function mediaStatusLabel(status: string): string {
    if (status === 'ready') {
        return 'готов';
    }
    if (status === 'failed') {
        return 'ошибка обработки';
    }
    if (status === 'processing') {
        return 'в очереди обработки';
    }

    return status;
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

function formatLimit(bytes: number): string {
    return `${Math.round(bytes / (1024 * 1024))} MB`;
}

function maxBytesForFile(file: File, imageMaxBytes: number, videoMaxBytes: number): number | null {
    if (file.type.startsWith('video/') || /\.(mp4|webm)$/i.test(file.name)) {
        return videoMaxBytes;
    }
    if (file.type.startsWith('image/')) {
        return imageMaxBytes;
    }

    return null;
}

const FOCUSABLE = 'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function MediaPicker({ api, canEdit, accept = '*/*', imageMaxBytes, videoMaxBytes, onClose, onSelect, onNotice }: MediaPickerProps) {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const searchRef = useRef<HTMLInputElement>(null);
    const restoreFocusRef = useRef<HTMLElement | null>(null);
    const [assets, setAssets] = useState<MediaAsset[]>([]);
    const [query, setQuery] = useState('');
    const initialKind = useMemo(() => kindFromAccept(accept), [accept]);
    const acceptsKind = (assetKind: string): boolean => initialKind === 'all' || assetKind === initialKind;
    const [kind, setKind] = useState(initialKind);
    const [page, setPage] = useState(1);
    const [pagination, setPagination] = useState<MediaPagination | null>(null);
    const [loading, setLoading] = useState(true);
    const [loadingMore, setLoadingMore] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [uploadProgress, setUploadProgress] = useState<number | null>(null);
    const [dragActive, setDragActive] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [uploadedIds, setUploadedIds] = useState<Set<string>>(() => new Set());
    const requestRef = useRef(0);
    const uploadRef = useRef(0);
    const abortRef = useRef<AbortController | null>(null);
    const localAssetsRef = useRef<Map<string, MediaAsset>>(new Map());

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
        setKind(initialKind);
    }, [initialKind]);

    useEffect(() => {
        if (!canEdit) {
            onClose();
        }
    }, [canEdit, onClose]);

    const load = useCallback(
        async (targetPage: number, append: boolean): Promise<void> => {
            const requestId = requestRef.current + 1;
            requestRef.current = requestId;
            if (targetPage === 1 && !append) {
                setLoading(true);
            } else {
                setLoadingMore(true);
            }
            try {
                const response = await api.listMedia({ q: query.trim(), kind, page: targetPage });
                if (requestId !== requestRef.current) {
                    return;
                }
                const ready = (response.data ?? []).filter((asset) => asset.status === 'ready');
                setAssets((current) => {
                    if (!append) {
                        const readyIds = new Set(ready.map((asset) => String(asset.id)));
                        for (const id of readyIds) {
                            localAssetsRef.current.delete(id);
                        }
                        const pending = Array.from(localAssetsRef.current.values()).filter(
                            (asset) => asset.status !== 'ready' && !readyIds.has(String(asset.id)),
                        );

                        return [...pending, ...ready];
                    }
                    const seen = new Set(current.map((asset) => String(asset.id)));

                    return [...current, ...ready.filter((asset) => !seen.has(String(asset.id)))];
                });
                setPagination(response.pagination ?? null);
                setError(null);
            } catch (caught) {
                if (requestId !== requestRef.current) {
                    return;
                }
                setError(errorMessage(caught));
                if (!append) {
                    setAssets([]);
                    setPagination(null);
                }
            } finally {
                if (requestId === requestRef.current) {
                    setLoading(false);
                    setLoadingMore(false);
                }
            }
        },
        [api, kind, query],
    );

    useEffect(() => {
        setPage(1);
        void load(1, false);
    }, [load]);

    const upload = async (file: File | undefined): Promise<void> => {
        if (!file || !canEdit || uploading) {
            return;
        }
        if (!fileMatchesAccept(file, accept)) {
            const message = `Тип файла не подходит для этого поля. Разрешено: ${accept}.`;
            setError(message);
            onNotice(message, 'error');

            return;
        }
        const maxBytes = maxBytesForFile(file, imageMaxBytes, videoMaxBytes);
        if (maxBytes !== null && file.size > maxBytes) {
            const message = `Файл «${file.name}» слишком большой. Максимум: ${formatLimit(maxBytes)}.`;
            setError(message);
            onNotice(message, 'error');

            return;
        }

        const uploadId = uploadRef.current + 1;
        const controller = new AbortController();
        uploadRef.current = uploadId;
        abortRef.current = controller;
        setUploading(true);
        setUploadProgress(0);
        setError(null);
        requestRef.current += 1;
        setLoading(false);
        setLoadingMore(false);
        try {
            const asset = await api.uploadMedia(file, {
                onProgress: (percent) => {
                    if (uploadId === uploadRef.current) {
                        setUploadProgress(percent);
                    }
                },
                signal: controller.signal,
            });
            if (uploadId !== uploadRef.current) {
                return;
            }
            const assetId = String(asset.id);
            localAssetsRef.current.set(assetId, asset);
            setAssets((current) => [asset, ...current.filter((item) => String(item.id) !== assetId)]);
            setUploadedIds((current) => new Set(current).add(assetId));
            onNotice(
                asset.status === 'ready'
                    ? `Файл «${asset.name}» загружен`
                    : `Файл «${asset.name}» загружен. Обработка видео выполняется очередью; статус появится здесь после завершения.`,
                asset.status === 'ready' ? 'success' : 'info',
            );
        } catch (caught) {
            if (uploadId !== uploadRef.current) {
                return;
            }
            const message = errorMessage(caught);
            const aborted = errorCode(caught) === 'UPLOAD_ABORTED';
            setError(aborted ? null : message);
            onNotice(message, aborted ? 'info' : 'error');
        } finally {
            if (uploadId === uploadRef.current) {
                setUploading(false);
                setUploadProgress(null);
                abortRef.current = null;
            }
        }
    };

    const handleDrop = (event: ReactDragEvent<HTMLLabelElement>): void => {
        event.preventDefault();
        setDragActive(false);
        void upload(event.dataTransfer.files[0]);
    };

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

    const visibleAssets = useMemo(
        () => assets.filter((asset) => {
            if (kind !== 'all' && asset.kind !== kind) {
                return false;
            }
            if (asset.status === 'ready') {
                return true;
            }

            return uploadedIds.has(String(asset.id)) && (initialKind === 'all' || asset.kind === initialKind);
        }),
        [assets, kind, initialKind, uploadedIds],
    );
    const canLoadMore = pagination !== null && page < pagination.lastPage && !loadingMore;

    return (
        <dialog
            className="ed-modal ed-media-modal"
            ref={dialogRef}
            aria-labelledby="ed-media-title"
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
            onKeyDown={keepFocusInside}
            onClick={(event) => {
                if (event.target === dialogRef.current) {
                    onClose();
                }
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
                        <input id="ed-media-search" ref={searchRef} type="search" value={query} placeholder="Название файла" disabled={!canEdit} onChange={(event) => setQuery(event.target.value)} />
                        <Icon name="search" />
                    </div>
                </div>
                <div className="ed-field">
                    <label className="ed-field__label" htmlFor="ed-media-kind">Тип</label>
                    <select id="ed-media-kind" value={kind} disabled={!canEdit} onChange={(event) => setKind(event.target.value)}>
                        {(['all', 'image', 'video', 'audio', 'document'] as const)
                            .filter((value) => initialKind === 'all' || value === initialKind)
                            .map((value) => (
                                <option key={value} value={value}>
                                    {value === 'all' ? 'Все' : value === 'image' ? 'Изображения' : value === 'video' ? 'Видео' : value === 'audio' ? 'Аудио' : 'Документы'}
                                </option>
                            ))}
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
                        accept={accept}
                        aria-label="Загрузить файл"
                        disabled={uploading || !canEdit}
                        onChange={(event) => {
                            void upload(event.target.files?.[0]);
                            event.target.value = '';
                        }}
                    />
                    <Icon name="upload" />
                    <span>{uploading ? 'Загрузка…' : 'Перетащите файл сюда или нажмите для выбора'}</span>
                    <small>Изображения до {formatLimit(imageMaxBytes)}, видео до {formatLimit(videoMaxBytes)} · {accept === '*/*' ? 'все поддерживаемые форматы' : accept}</small>
                </label>
                {uploading ? (
                    <div className="ed-upload-progress" role="status" aria-live="polite">
                        <progress id="ed-media-upload-progress" max={100} value={uploadProgress ?? 0} aria-label="Прогресс загрузки файла" />
                        <span>{uploadProgress === null ? 'Загрузка…' : `Загрузка… ${uploadProgress}%`}</span>
                        <button type="button" className="ed-btn ed-btn--tiny" onClick={() => abortRef.current?.abort()}>Отменить загрузку</button>
                    </div>
                ) : null}

                {loading ? <p className="ed-empty" role="status" aria-busy="true">Загрузка списка…</p> : null}
                {!loading && visibleAssets.length === 0 && !error ? <p className="ed-empty">Ничего не найдено. Измените запрос или загрузите файл.</p> : null}
                <div className="ed-media-grid">
                    {visibleAssets.map((asset) => {
                        const url = safeUrl(asset.url);
                        const thumb = safeUrl(asset.thumbnailUrl) ?? url;
                        const disabled = !url || !canEdit || asset.status !== 'ready' || !acceptsKind(asset.kind);

                        return (
                            <button
                                type="button"
                                className={`ed-media-card${asset.kind === 'video' ? ' is-video' : ''}`}
                                key={asset.id}
                                disabled={disabled}
                                title={asset.status !== 'ready' ? 'Файл ещё обрабатывается' : disabled ? 'Файл недоступен для этого поля' : `Выбрать ${asset.name}`}
                                onClick={() => {
                                    const selection = toSelection(asset);
                                    if (selection && canEdit && acceptsKind(asset.kind)) {
                                        onSelect(selection);
                                    }
                                }}
                            >
                                <span className="ed-media-card__thumb">
                                    {thumb ? <img src={thumb} alt="" loading="lazy" /> : <Icon name="upload" />}
                                    {asset.kind === 'video' ? <span className="ed-media-card__play" aria-hidden="true"><Icon name="play" /></span> : null}
                                </span>
                                <span className="ed-media-card__name">{asset.name}</span>
                                <span className="ed-media-card__meta">
                                    {asset.kind} · {mediaStatusLabel(asset.status)} · {assetSize(asset.sizeBytes)}
                                </span>
                            </button>
                        );
                    })}
                </div>
                {canLoadMore ? (
                    <div className="ed-media-more">
                        <button
                            type="button"
                            className="ed-btn"
                            disabled={!canEdit}
                            onClick={() => {
                                const next = page + 1;
                                setPage(next);
                                void load(next, true);
                            }}
                        >
                            Загрузить ещё · {visibleAssets.length} из {pagination?.total ?? 0}
                        </button>
                    </div>
                ) : null}
                <div className="ed-media-more">
                    <button
                        type="button"
                        className="ed-btn ed-btn--tiny"
                        disabled={!canEdit || loading || loadingMore || uploading}
                        onClick={() => {
                            setPage(1);
                            void load(1, false);
                        }}
                    >
                        Обновить список
                    </button>
                </div>
                {loadingMore ? <p className="ed-field__hint" role="status" aria-busy="true">Загрузка следующей страницы…</p> : null}
            </div>
        </dialog>
    );
}
