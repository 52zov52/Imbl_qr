import { createRoot } from 'react-dom/client';
import { useCallback, useEffect, useMemo, useReducer, useRef, useState, type ReactNode } from 'react';
// @ts-ignore — Vite resolves CSS side-effect imports; this project has no ambient CSS declaration.
import './editor/styles.css';
import { createApi, errorCode, errorMessage } from './editor/api';
import {
    allNodes,
    canContain,
    createInitialState,
    editorReducer,
    findNode,
    findParent,
    nodeDepth,
    rootNode,
    subtreeHeight,
    validateDocument,
    type CoalesceMeta,
    type NodePatch,
} from './editor/store';
import {
    createNode,
    isValidVariantKey,
    makeId,
    MAX_DEPTH,
    MAX_NODES,
    safeUrl,
    type MediaSelection,
    type MountConfig,
    type NodeType,
    type PageBackground,
    type PageCanvas,
    type PageDocument,
    type PageNode,
    type PageSeo,
    type SaveState,
    type Toast,
} from './editor/types';
import { Canvas } from './editor/components/Canvas';
import { ConfirmDialog } from './editor/components/ConfirmDialog';
import { Inspector } from './editor/components/Inspector';
import { LayersPanel } from './editor/components/LayersPanel';
import { MediaPicker, mediaAccept } from './editor/components/MediaPicker';
import { PreviewBar } from './editor/components/PreviewBar';
import { StatusBar } from './editor/components/StatusBar';
import { Toolbar } from './editor/components/Toolbar';

interface EditorAppProps extends MountConfig {}

type LockStatus = 'pending' | 'active' | 'readonly';

type ConfirmRequest =
    | { type: 'publish' }
    | { type: 'duplicate'; id: string; name: string }
    | { type: 'reset' }
    | { type: 'delete'; id: string; name: string; descendants: number };

type MediaPath =
    | { scope: 'prop'; key: string }
    | { scope: 'propItem'; key: string; index: number; itemKey: string }
    | { scope: 'propItemVariant'; key: string; index: number; variantListKey: 'variants' | 'imageVariants'; widthKey: string }
    | { scope: 'propVariant'; key: 'variants' | 'imageVariants'; variantKey: string }
    | { scope: 'propBackground'; imageKey: string }
    | { scope: 'style'; key: string }
    | { scope: 'background'; key: string }
    | { scope: 'seo'; key: string };

function asRecord(value: unknown): Record<string, unknown> | null {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : null;
}

function parseMediaPath(target: string): MediaPath | null {
    const parts = target.split('.').filter(Boolean);
    if (parts.length < 2) {
        return null;
    }
    const [scope, ...rest] = parts;
    if (scope === 'props') {
        const key = rest[0];
        if (!key) {
            return null;
        }
        if (key === 'background' && rest.length === 2) {
            return { scope: 'propBackground', imageKey: rest[1] };
        }
        if ((key === 'variants' || key === 'imageVariants') && rest.length >= 2) {
            return { scope: 'propVariant', key, variantKey: rest.slice(1).join('.') };
        }
        if (rest.length >= 3 && /^\d+$/.test(rest[1])) {
            if ((rest[2] === 'variants' || rest[2] === 'imageVariants') && rest.length >= 4) {
                return { scope: 'propItemVariant', key, index: Number(rest[1]), variantListKey: rest[2], widthKey: rest.slice(3).join('.') };
            }

            return { scope: 'propItem', key, index: Number(rest[1]), itemKey: rest.slice(2).join('.') };
        }
        if (rest.length === 1) {
            return { scope: 'prop', key };
        }

        return null;
    }
    if (scope === 'styles' && rest.length === 1) {
        return { scope: 'style', key: rest[0] };
    }
    if (scope === 'background' && rest.length === 1) {
        return { scope: 'background', key: rest[0] };
    }
    if (scope === 'seo' && rest.length === 1) {
        return { scope: 'seo', key: rest[0] };
    }

    return null;
}

function numericVariants(selection: MediaSelection): Record<string, string> {
    const result: Record<string, string> = {};
    for (const [key, url] of Object.entries(selection.variants ?? {})) {
        if (isValidVariantKey(key) && safeUrl(url)) {
            result[key] = url;
        }
    }
    if (Object.keys(result).length === 0 && selection.srcset) {
        for (const part of selection.srcset.split(',')) {
            const [url, descriptor, ...extra] = part.trim().split(/\s+/);
            const width = /^(\d+)w$/.exec(descriptor ?? '');
            const dpr = /^(\d+(?:\.\d+)?)x$/i.exec(descriptor ?? '');
            if (url && extra.length === 0 && safeUrl(url)) {
                if (width) {
                    result[width[1]] = url;
                } else if (dpr) {
                    result[`${dpr[1]}x`] = url;
                }
            }
        }
    }

    return result;
}

function acceptForPath(target: string | null, page: PageDocument, selectedId: string): string {
    if (!target) {
        return '*/*';
    }
    const path = parseMediaPath(target);
    if (!path) {
        return '*/*';
    }
    const node = findNode(page, selectedId);
    if (path.scope === 'prop' || path.scope === 'propItem' || path.scope === 'propItemVariant' || path.scope === 'propVariant' || path.scope === 'propBackground') {
        if (path.scope === 'propBackground' || path.scope === 'propItemVariant') {
            return mediaAccept('image');
        }
        if (path.scope === 'propVariant') {
            return node?.type === 'video' ? mediaAccept('video') : mediaAccept('image');
        }
        if (path.scope === 'prop') {
            if (path.key === 'poster' || path.key === 'imageUrl' || path.key === 'imageVariants' || path.key === 'variants' || path.key === 'background') {
                return mediaAccept('image');
            }
            if (path.key === 'src' && node) {
                if (node.type === 'video') {
                    return mediaAccept('video');
                }
                if (node.type === 'audio') {
                    return mediaAccept('audio');
                }
                if (node.type === 'document') {
                    return mediaAccept('document');
                }
                if (node.type === 'image' || node.type === 'gallery' || node.type === 'slider') {
                    return mediaAccept('image');
                }
            }
        }
        if (path.scope === 'propItem' && path.itemKey === 'src') {
            if (path.key === 'files') {
                return mediaAccept('document');
            }

            return mediaAccept('image');
        }

        return '*/*';
    }
    if (path.scope === 'style' || path.scope === 'background' || path.scope === 'seo') {
        return mediaAccept('image');
    }

    return '*/*';
}

function subtreeSize(node: PageNode): number {
    return 1 + node.children.reduce((total, child) => total + subtreeSize(child), 0);
}

function insertionError(document: PageDocument, parentId: string, node: PageNode): string | null {
    const parent = findNode(document, parentId);
    if (!parent || !canContain(parent) || parent.locked) {
        return 'Выбранный блок не принимает вложенные блоки.';
    }
    if (allNodes(document).length >= MAX_NODES) {
        return `Достигнут лимит в ${MAX_NODES} блоков. Удалите блоки перед добавлением новых.`;
    }
    if (nodeDepth(document, parentId) + subtreeHeight(node) > MAX_DEPTH) {
        return `Нельзя добавить блок глубже ${MAX_DEPTH} уровней.`;
    }

    return null;
}

function cloneNodeWithNewIds(node: PageNode): PageNode {
    return {
        ...node,
        id: makeId(),
        name: `${node.name} (копия)`,
        locked: false,
        visible: true,
        props: { ...node.props },
        styles: { ...node.styles },
        responsive: {
            desktop: { ...node.responsive.desktop },
            tablet: { ...node.responsive.tablet },
            mobile: { ...node.responsive.mobile },
        },
        children: node.children.map(cloneNodeWithNewIds),
    };
}

function isEditableTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
        return true;
    }

    return target.isContentEditable || target.closest('[role="textbox"]') !== null;
}

function formatDate(value: string | null): string {
    if (!value) {
        return 'нет данных';
    }
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString('ru-RU');
}

function BootError({ message }: { message: string }) {
    return (
        <div className="ed-boot-error" role="alert">
            <div className="ed-boot-error__card">
                <h1>Редактор недоступен</h1>
                <p>{message}</p>
                <p className="ed-boot-error__hint">Данные документа не были изменены. Обратитесь к администратору и обновите страницу.</p>
            </div>
        </div>
    );
}

function EditorApp(props: EditorAppProps) {
    const [state, dispatch] = useReducer(editorReducer, props.document, createInitialState);
    const api = useMemo(() => createApi(props.pageId, props.csrf), [props.pageId, props.csrf]);
    const sessionToken = useRef(makeId()).current;
    const [lockStatus, setLockStatus] = useState<LockStatus>('pending');
    const [lockMessage, setLockMessage] = useState('Ожидание блокировки…');
    const [saveState, setSaveState] = useState<SaveState>('saved');
    const [toast, setToast] = useState<Toast | null>(null);
    const [publishing, setPublishing] = useState(false);
    const [publicUrl, setPublicUrl] = useState(props.publicUrl);
    const [publishedAt, setPublishedAt] = useState<string | null>(props.publishedAt);
    const [versionNumber, setVersionNumber] = useState<number | null>(props.versionNumber);
    const [lastSavedAt, setLastSavedAt] = useState<string | null>(null);
    const [mediaTarget, setMediaTarget] = useState<string | null>(null);
    const [mediaAcceptValue, setMediaAcceptValue] = useState('*/*');
    const [showLayers, setShowLayers] = useState(true);
    const [showInspector, setShowInspector] = useState(true);
    const [confirm, setConfirm] = useState<ConfirmRequest | null>(null);
    const savingRef = useRef(false);
    const publishingRef = useRef(false);
    const saveBlockedRef = useRef(false);
    const stateRef = useRef(state);
    stateRef.current = state;

    const canEdit = lockStatus === 'active';
    const canEditRef = useRef(canEdit);
    canEditRef.current = canEdit;
    const canUndoRef = useRef(state.past.length > 0);
    canUndoRef.current = state.past.length > 0;
    const canRedoRef = useRef(state.future.length > 0);
    canRedoRef.current = state.future.length > 0;
    const root = rootNode(state.document);
    const selectedNode = findNode(state.document, state.selectedId);
    const selected = selectedNode ?? root;
    const selectedParent = selectedNode === null ? null : findParent(state.document, selectedNode.id);
    const canDuplicate = canEdit
        && selectedNode !== null
        && selectedNode.id !== root.id
        && !selectedNode.locked
        && selectedParent !== null
        && !selectedParent.locked;
    const canSave = canEdit && !publishing;

    useEffect(() => {
        let cancelled = false;
        void api
            .acquireLock(sessionToken)
            .then(() => {
                if (!cancelled) {
                    setLockStatus('active');
                    setLockMessage('');
                }
            })
            .catch((error: unknown) => {
                if (cancelled) {
                    return;
                }
                const locked = errorCode(error) === 'LOCKED';
                setLockStatus('readonly');
                setLockMessage(locked ? 'открыто в другой сессии' : 'сервер не выдал блокировку');
                setToast({ kind: 'error', message: locked ? 'Страница уже открыта в другой сессии редактора. Режим чтения.' : errorMessage(error) });
            });

        return () => {
            cancelled = true;
        };
    }, [api, sessionToken]);

    useEffect(() => {
        if (lockStatus !== 'active') {
            return;
        }
        let cancelled = false;
        const beat = async (): Promise<void> => {
            let lastError: unknown = null;
            for (let attempt = 0; attempt < 3; attempt += 1) {
                if (cancelled) {
                    return;
                }
                try {
                    await api.heartbeat(sessionToken);

                    return;
                } catch (error) {
                    lastError = error;
                    if (attempt < 2) {
                        await new Promise<void>((resolve) => window.setTimeout(resolve, 1500));
                    }
                }
            }
            if (cancelled) {
                return;
            }
            setLockStatus('readonly');
            setLockMessage('сессия истекла');
            setSaveState('error');
            setToast({ kind: 'error', message: `Редактирование остановлено после трёх попыток: ${errorMessage(lastError)}` });
        };
        const timer = window.setInterval(() => {
            void beat();
        }, 60_000);

        return () => {
            cancelled = true;
            window.clearInterval(timer);
        };
    }, [api, lockStatus, sessionToken]);

    useEffect(() => {
        const release = (): void => api.releaseLockOnUnload(sessionToken);
        window.addEventListener('pagehide', release);
        window.addEventListener('beforeunload', release);

        return () => {
            window.removeEventListener('pagehide', release);
            window.removeEventListener('beforeunload', release);
            release();
        };
    }, [api, sessionToken]);

    useEffect(() => {
        if (!state.dirty) {
            return;
        }
        const warn = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [state.dirty]);

    useEffect(() => {
        if (window.innerWidth <= 1024) {
            setShowLayers(false);
            setShowInspector(false);
        }
    }, []);

    useEffect(() => {
        if (state.dirty && saveState === 'saved') {
            setSaveState('unsaved');
        }
    }, [state.dirty, saveState]);

    useEffect(() => {
        if (!toast) {
            return;
        }
        const timer = window.setTimeout(() => setToast(null), 5000);

        return () => window.clearTimeout(timer);
    }, [toast]);

    useEffect(() => {
        if (!state.error) {
            return;
        }
        setToast({ kind: 'error', message: state.error });
        dispatch({ type: 'DISMISS_ERROR' });
    }, [state.error]);

    useEffect(() => {
        if (saveBlockedRef.current && validateDocument(state.document) === null) {
            saveBlockedRef.current = false;
        }
    }, [state.document]);

    const save = useCallback(
        async (kind: 'auto' | 'manual', options: { fromPublish?: boolean } = {}): Promise<boolean> => {
            if (!canEditRef.current) {
                return false;
            }
            if (savingRef.current) {
                if (kind === 'manual' && !options.fromPublish) {
                    setToast({ kind: 'info', message: 'Сохранение уже выполняется.' });
                }

                return false;
            }
            if (publishingRef.current && options.fromPublish !== true) {
                return false;
            }
            const current = stateRef.current;
            const validationError = validateDocument(current.document);
            if (validationError) {
                saveBlockedRef.current = true;
                setSaveState('error');
                setToast({ kind: 'error', message: validationError });

                return false;
            }
            savingRef.current = true;
            const revisionAtSave = current.revision;
            setSaveState('saving');
            try {
                const result = await api.saveDocument({
                    document: current.document,
                    kind,
                    session_token: sessionToken,
                    ...(kind === 'manual' ? { label: 'Ручное сохранение' } : {}),
                });
                if (result.saved !== true) {
                    throw new Error('Сервер не подтвердил сохранение черновика.');
                }
                let updatedAt: string | null = result.savedAt ?? null;
                let reloadFailed = false;
                try {
                    const fresh = await api.getDocument();
                    updatedAt = result.savedAt ?? fresh.updatedAt;
                    // The reducer ignores the sync if newer local edits appeared while
                    // the requests were in flight, so unsaved work is never discarded.
                    dispatch({ type: 'SYNC_DOCUMENT', document: fresh.document, expectedRevision: revisionAtSave });
                } catch (reloadError) {
                    reloadFailed = true;
                    setToast({ kind: 'error', message: `Черновик сохранён, но не удалось обновить документ с сервера: ${errorMessage(reloadError)}` });
                }
                setLastSavedAt(updatedAt);
                if (result.versionNumber !== undefined) {
                    setVersionNumber(result.versionNumber);
                }
                if (reloadFailed) {
                    setSaveState('error');

                    return false;
                }
                const hasNewerEdits = stateRef.current.revision !== revisionAtSave;
                saveBlockedRef.current = false;
                setSaveState(hasNewerEdits ? 'unsaved' : 'saved');
                if (kind === 'manual' && !hasNewerEdits) {
                    setToast((activeToast) => activeToast ?? { kind: 'success', message: 'Черновик сохранён, создана новая версия.' });
                }

                return true;
            } catch (error) {
                const code = errorCode(error);
                if (code === 'LOCKED' || code === 'LOCK_LOST') {
                    setLockStatus('readonly');
                    setLockMessage('блокировка утеряна');
                }
                setSaveState('error');
                setToast({ kind: 'error', message: errorMessage(error) });

                return false;
            } finally {
                savingRef.current = false;
            }
        },
        [api, sessionToken],
    );

    useEffect(() => {
        if (!state.dirty || !canEdit || savingRef.current || publishingRef.current || saveBlockedRef.current) {
            return;
        }
        const timer = window.setTimeout(() => {
            void save('auto');
        }, Math.max(1, props.autosaveSeconds) * 1000);

        return () => window.clearTimeout(timer);
    }, [state.dirty, state.revision, canEdit, save, saveState, publishing, props.autosaveSeconds]);

    const waitForSaveIdle = useCallback(async (): Promise<boolean> => {
        const started = Date.now();
        while (savingRef.current) {
            if (Date.now() - started >= 10_000) {
                return false;
            }
            await new Promise<void>((resolve) => window.setTimeout(resolve, 80));
        }

        return true;
    }, []);

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent): void => {
            if (event.defaultPrevented || !canEditRef.current || publishingRef.current || confirm !== null || mediaTarget !== null
                || document.querySelector('dialog[open]') !== null
                || !(event.ctrlKey || event.metaKey) || event.altKey || isEditableTarget(event.target)) {
                return;
            }
            const key = event.key.toLowerCase();
            if (key === 's') {
                if (savingRef.current) {
                    return;
                }
                event.preventDefault();
                void save('manual');
            } else if (key === 'z') {
                if (event.shiftKey ? !canRedoRef.current : !canUndoRef.current) {
                    return;
                }
                event.preventDefault();
                dispatch({ type: event.shiftKey ? 'REDO' : 'UNDO' });
            } else if (key === 'y') {
                if (!canRedoRef.current) {
                    return;
                }
                event.preventDefault();
                dispatch({ type: 'REDO' });
            }
        };
        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [save, confirm, mediaTarget]);

    const updateNode = (id: string, patch: NodePatch): void => {
        if (canEditRef.current) {
            saveBlockedRef.current = false;
            dispatch({ type: 'UPDATE_NODE', id, patch });
        }
    };
    const requestDelete = (id: string): void => {
        if (!canEditRef.current) {
            return;
        }
        const node = findNode(stateRef.current.document, id);
        const parent = findParent(stateRef.current.document, id);
        if (!node || node.locked || !parent || parent.locked || id === rootNode(stateRef.current.document).id) {
            return;
        }
        setConfirm({ type: 'delete', id, name: node.name, descendants: subtreeSize(node) - 1 });
    };
    const moveNode = (id: string, parentId: string, index: number): void => {
        if (canEditRef.current) {
            dispatch({ type: 'MOVE_NODE', id, parentId, index });
        }
    };
    const toggleVisible = (id: string): void => {
        if (canEditRef.current) {
            dispatch({ type: 'TOGGLE_VISIBLE', id });
        }
    };
    const toggleLock = (id: string): void => {
        if (canEditRef.current) {
            dispatch({ type: 'TOGGLE_LOCK', id });
        }
    };
    const rename = (id: string, name: string, coalesce?: CoalesceMeta): void => {
        if (canEditRef.current && name.trim() !== '') {
            dispatch({ type: 'RENAME', id, name, ...coalesce });
        }
    };

    const addBlock = (type: NodeType): void => {
        if (!canEditRef.current) {
            return;
        }
        const currentState = stateRef.current;
        const current = findNode(currentState.document, currentState.selectedId);
        const parent = findParent(currentState.document, currentState.selectedId);
        let targetId = rootNode(currentState.document).id;
        if (current && canContain(current) && !current.locked) {
            targetId = current.id;
        } else if (parent && canContain(parent) && !parent.locked) {
            targetId = parent.id;
        }
        const created = createNode(type);
        const problem = insertionError(currentState.document, targetId, created);
        if (problem !== null) {
            setToast({ kind: 'error', message: problem });

            return;
        }
        dispatch({ type: 'INSERT_NODE', parentId: targetId, node: created });
        setToast({ kind: 'info', message: `Добавлен блок «${created.name}».` });
    };

    const openMedia = (path: string): void => {
        if (!canEditRef.current) {
            return;
        }
        setMediaTarget(path);
        setMediaAcceptValue(acceptForPath(path, stateRef.current.document, stateRef.current.selectedId));
    };

    const applyMediaSelection = (selection: MediaSelection): void => {
        const path = mediaTarget ? parseMediaPath(mediaTarget) : null;
        if (!path || !canEditRef.current) {
            return;
        }
        const currentState = stateRef.current;
        const node = findNode(currentState.document, currentState.selectedId);
        if (!node || node.locked) {
            return;
        }
        const variants = numericVariants(selection);
        const propsPatch: Record<string, unknown> = {};

        if (path.scope === 'prop') {
            if (path.key === 'src' && node.type === 'image') {
                propsPatch.src = selection.url;
                propsPatch.imageUrl = selection.url;
                propsPatch.width = selection.width ?? null;
                propsPatch.height = selection.height ?? null;
                propsPatch.variants = variants;
                propsPatch.imageVariants = variants;
                if (typeof node.props.alt !== 'string' || node.props.alt === '') {
                    propsPatch.alt = selection.name ?? '';
                }
            } else if (path.key === 'src' && node.type === 'video') {
                propsPatch.src = selection.url;
                propsPatch.provider = 'local';
                propsPatch.poster = selection.poster ?? null;
                propsPatch.mimeType = selection.mimeType ?? '';
                propsPatch.variants = selection.variants ?? {};
                propsPatch.title = typeof node.props.title === 'string' && node.props.title !== '' ? node.props.title : selection.name ?? 'Видео';
            } else if (path.key === 'src' && node.type === 'document') {
                propsPatch.src = selection.url;
                if (typeof node.props.label !== 'string' || node.props.label === '') {
                    propsPatch.label = selection.name ?? 'Скачать документ';
                }
            } else {
                propsPatch[path.key] = selection.url;
            }
            dispatch({ type: 'UPDATE_NODE', id: node.id, patch: { props: propsPatch } });
        } else if (path.scope === 'propItem') {
            const listValue = node.props[path.key];
            const list = Array.isArray(listValue) ? [...listValue] : [];
            const currentItem = asRecord(list[path.index]) ?? {};
            const item: Record<string, unknown> = { ...currentItem };
            if (path.itemKey === 'variants' || path.itemKey === 'imageVariants') {
                item[path.itemKey] = variants;
            } else if (path.itemKey === 'src' || path.itemKey === 'imageUrl' || path.itemKey === 'poster') {
                item[path.itemKey] = selection.url;
                if (path.itemKey !== 'poster') {
                    if (typeof item.alt !== 'string' || item.alt === '') {
                        item.alt = selection.name ?? '';
                    }
                    if (selection.width !== null && selection.width !== undefined) {
                        item.width = selection.width;
                    }
                    if (selection.height !== null && selection.height !== undefined) {
                        item.height = selection.height;
                    }
                    if (Object.keys(variants).length > 0) {
                        item.variants = variants;
                    }
                    if (selection.poster) {
                        item.poster = selection.poster;
                    }
                    if (selection.mimeType) {
                        item.mimeType = selection.mimeType;
                    }
                }
            } else {
                item[path.itemKey] = selection.url;
            }
            list[path.index] = item;
            dispatch({ type: 'UPDATE_NODE', id: node.id, patch: { props: { [path.key]: list } } });
        } else if (path.scope === 'propItemVariant') {
            const listValue = node.props[path.key];
            const list = Array.isArray(listValue) ? [...listValue] : [];
            const item = asRecord(list[path.index]) ?? {};
            const source = asRecord(item[path.variantListKey]) ?? {};
            source[path.widthKey] = selection.url;
            item[path.variantListKey] = source;
            list[path.index] = item;
            dispatch({ type: 'UPDATE_NODE', id: node.id, patch: { props: { [path.key]: list } } });
        } else if (path.scope === 'propVariant') {
            const source = asRecord(node.props[path.key]) ?? {};
            source[path.variantKey] = selection.url;
            dispatch({ type: 'UPDATE_NODE', id: node.id, patch: { props: { [path.key]: source } } });
        } else if (path.scope === 'propBackground') {
            const source = asRecord(node.props.background) ?? { type: 'color', color: '#7A2020' };
            source[path.imageKey] = selection.url;
            if (path.imageKey === 'imageUrl') {
                source.type = 'image';
            }
            dispatch({ type: 'UPDATE_NODE', id: node.id, patch: { props: { background: source } } });
        } else if (path.scope === 'style') {
            dispatch({ type: 'UPDATE_NODE', id: node.id, patch: { styles: { [path.key]: selection.url } } });
        } else if (path.scope === 'background') {
            dispatch({ type: 'SET_BACKGROUND', patch: { [path.key]: selection.url } as Partial<PageBackground> });
        } else if (path.scope === 'seo') {
            dispatch({ type: 'SET_SEO', patch: { [path.key]: selection.url } as Partial<PageSeo> });
        }
        setToast({ kind: 'success', message: `Выбрано: ${selection.name ?? 'медиафайл'}.` });
        setMediaTarget(null);
    };

    const performDelete = (id: string): void => {
        if (canEditRef.current) {
            dispatch({ type: 'DELETE_NODE', id });
            setToast({ kind: 'info', message: 'Блок и его содержимое удалены.' });
        }
    };

    const performDuplicate = (id: string): void => {
        const currentState = stateRef.current;
        const node = findNode(currentState.document, id);
        const parent = findParent(currentState.document, id);
        if (!node || !parent || node.id === rootNode(currentState.document).id || node.locked || parent.locked || !canEditRef.current) {
            return;
        }
        const clone = cloneNodeWithNewIds(node);
        const index = parent.children.findIndex((child) => child.id === id) + 1;
        const problem = insertionError(currentState.document, parent.id, clone);
        if (problem !== null) {
            setToast({ kind: 'error', message: problem });

            return;
        }
        dispatch({ type: 'INSERT_NODE', parentId: parent.id, index, node: clone });
        setToast({ kind: 'success', message: `Создана копия блока «${node.name}».` });
    };

    const performReset = async (): Promise<void> => {
        if (!canEditRef.current) {
            return;
        }
        if (savingRef.current || publishingRef.current || !(await waitForSaveIdle())) {
            setToast({ kind: 'error', message: 'Дождитесь завершения сохранения перед сбросом черновика.' });

            return;
        }
        const revisionAtReset = stateRef.current.revision;
        try {
            const fresh = await api.getDocument();
            if (stateRef.current.revision !== revisionAtReset) {
                setToast({ kind: 'error', message: 'Документ изменился во время сброса, повторите действие.' });

                return;
            }
            dispatch({ type: 'LOAD_DOCUMENT', document: fresh.document });
            setLastSavedAt(fresh.updatedAt);
            if (fresh.versionNumber !== undefined) {
                setVersionNumber(fresh.versionNumber);
            }
            setSaveState('saved');
            saveBlockedRef.current = false;
            setToast({ kind: 'success', message: 'Черновик сброшен к сохранённой версии.' });
        } catch (error) {
            setToast({ kind: 'error', message: `Не удалось сбросить черновик: ${errorMessage(error)}` });
        }
    };

    const performPublish = async (): Promise<void> => {
        if (!canEditRef.current || publishingRef.current) {
            return;
        }
        const revisionAtPublish = stateRef.current.revision;
        publishingRef.current = true;
        setPublishing(true);
        setToast(null);
        try {
            if (!(await waitForSaveIdle())) {
                throw new Error('Сохранение ещё выполняется, публикация отменена.');
            }
            if (!canEditRef.current) {
                throw new Error('Блокировка редактирования утеряна. Публикация отменена.');
            }
            if (stateRef.current.dirty && !(await save('manual', { fromPublish: true }))) {
                throw new Error('Не удалось сохранить черновик перед публикацией.');
            }
            if (!(await waitForSaveIdle())) {
                throw new Error('Сохранение ещё выполняется, публикация отменена.');
            }
            if (stateRef.current.dirty || stateRef.current.revision !== revisionAtPublish) {
                throw new Error('Документ изменился во время сохранения, повторите публикацию.');
            }
            const result = await api.publish(sessionToken);
            setPublicUrl(result.publicUrl || props.publicUrl);
            setPublishedAt(result.publishedAt);
            if (result.versionNumber !== undefined) {
                setVersionNumber(result.versionNumber);
            }
            setToast({ kind: 'success', message: 'Страница опубликована.' });
        } catch (error) {
            const code = errorCode(error);
            if (code === 'LOCKED' || code === 'LOCK_LOST') {
                setLockStatus('readonly');
                setLockMessage(code === 'LOCKED' ? 'открыто в другой сессии' : 'блокировка утеряна');
            }
            setToast({ kind: 'error', message: errorMessage(error) });
        } finally {
            publishingRef.current = false;
            setPublishing(false);
        }
    };

    const handleConfirm = (): void => {
        const request = confirm;
        setConfirm(null);
        if (!request) {
            return;
        }
        if (request.type === 'publish') {
            void performPublish();
        } else if (request.type === 'duplicate') {
            performDuplicate(request.id);
        } else if (request.type === 'delete') {
            performDelete(request.id);
        } else {
            void performReset();
        }
    };

    const confirmDescription = ((): string => {
        if (!confirm) {
            return '';
        }
        if (confirm.type === 'publish') {
            return 'Публикация заменит текущую публичную версию сохранённым черновиком.';
        }
        if (confirm.type === 'delete') {
            return `Удалить «${confirm.name}»${confirm.descendants > 0 ? ` и ещё ${confirm.descendants} вложенных блоков` : ''}? Действие можно отменить через Ctrl+Z.`;
        }
        if (confirm.type === 'duplicate') {
            return `Создать копию блока «${confirm.name}» вместе с вложенными блоками? Новый блок появится сразу после оригинала.`;
        }

        return 'Сбросить все несохранённые правки и загрузить последнюю сохранённую версию документа?';
    })();

    const renderConfirm = (): ReactNode => {
        if (!confirm || confirm.type !== 'publish') {
            return null;
        }
        const nodeCount = Math.max(0, allNodes(state.document).length - 1);
        const htmlCount = allNodes(state.document).filter((node) => typeof node.props.html === 'string' && node.props.html !== '').length;

        return (
            <div className="ed-confirm__summary">
                <div className="ed-confirm__summary-col">
                    <h3>Черновик</h3>
                    <dl>
                        <dt>Версия</dt>
                        <dd>{versionNumber === null ? 'не сохранена' : `#${versionNumber}`}</dd>
                        <dt>Блоков</dt>
                        <dd>{nodeCount}</dd>
                        <dt>HTML-блоков</dt>
                        <dd>{htmlCount}</dd>
                        <dt>Последняя запись</dt>
                        <dd>{formatDate(lastSavedAt)}</dd>
                    </dl>
                </div>
                <div className="ed-confirm__summary-col">
                    <h3>Публичная версия</h3>
                    <dl>
                        <dt>Опубликована</dt>
                        <dd>{formatDate(publishedAt)}</dd>
                        <dt>Адрес</dt>
                        <dd>{publicUrl !== '' ? publicUrl : 'не задан'}</dd>
                    </dl>
                    <p className="ed-field__hint">После подтверждения все посетители увидят черновик.</p>
                </div>
            </div>
        );
    };

    const confirmLabels: Record<ConfirmRequest['type'], { title: string; confirm: string; tone: 'primary' | 'danger' | 'accent' }> = {
        publish: { title: 'Опубликовать страницу', confirm: 'Опубликовать', tone: 'accent' },
        duplicate: { title: 'Дублировать блок', confirm: 'Дублировать', tone: 'primary' },
        reset: { title: 'Сбросить черновик', confirm: 'Сбросить', tone: 'danger' },
        delete: { title: 'Удалить блок', confirm: 'Удалить', tone: 'danger' },
    };
    const activeConfirm = confirm ? confirmLabels[confirm.type] : null;
    const appClasses = ['ed-app', showLayers ? '' : 'ed-app--no-layers', showInspector ? '' : 'ed-app--no-inspector', canEdit ? '' : 'ed-app--readonly']
        .filter(Boolean)
        .join(' ');

    return (
        <div className={appClasses} lang="ru">
            <a className="ed-skip-link" href="#ed-canvas-main">
                Перейти к холсту
            </a>
            <header className="ed-header">
                <Toolbar
                    title={state.document.title}
                    mode={state.document.mode}
                    saveState={saveState}
                    canUndo={canUndoRef.current}
                    canRedo={canRedoRef.current}
                    canEdit={canEdit}
                    canDuplicate={canDuplicate}
                    canSave={canSave}
                    canReset={canEdit}
                    showLayers={showLayers}
                    showInspector={showInspector}
                    onToggleLayers={() => setShowLayers((value) => !value)}
                    onToggleInspector={() => setShowInspector((value) => !value)}
                    onSetMode={(mode) => {
                        if (canEditRef.current) {
                            dispatch({ type: 'SET_MODE', mode });
                        }
                    }}
                    onAddBlock={addBlock}
                    onUndo={() => {
                        if (canEditRef.current) {
                            dispatch({ type: 'UNDO' });
                        }
                    }}
                    onRedo={() => {
                        if (canEditRef.current) {
                            dispatch({ type: 'REDO' });
                        }
                    }}
                    onDuplicate={() => {
                        if (canDuplicate && selectedNode) {
                            setConfirm({ type: 'duplicate', id: selectedNode.id, name: selectedNode.name });
                        }
                    }}
                    onResetDraft={() => {
                        if (canEditRef.current) {
                            setConfirm({ type: 'reset' });
                        }
                    }}
                    onSave={() => void save('manual')}
                />
                <PreviewBar
                    publicUrl={publicUrl}
                    previewUrl={props.previewUrl}
                    canEdit={canEdit && saveState !== 'saving'}
                    publishing={publishing}
                    onPublish={() => {
                        if (canEditRef.current) {
                            setConfirm({ type: 'publish' });
                        }
                    }}
                    onNotice={(message, kind) => setToast({ kind, message })}
                />
            </header>

            <main className="ed-main" id="ed-canvas-main" tabIndex={-1}>
                {showLayers ? (
                    <aside className="ed-panel ed-panel--left" aria-label="Слои страницы">
                        <LayersPanel
                            document={state.document}
                            selectedId={state.selectedId}
                            canEdit={canEdit}
                            onSelect={(id) => dispatch({ type: 'SELECT', id })}
                            onToggleVisible={toggleVisible}
                            onToggleLock={toggleLock}
                            onRename={rename}
                            onDelete={requestDelete}
                            onMove={moveNode}
                        />
                    </aside>
                ) : null}
                <div className="ed-workspace">
                    <Canvas
                        document={state.document}
                        selectedId={state.selectedId}
                        device={state.device}
                        zoom={state.zoom}
                        canEdit={canEdit}
                        onSelect={(id) => dispatch({ type: 'SELECT', id })}
                        onUpdateNode={updateNode}
                        onDelete={requestDelete}
                        onMove={moveNode}
                        onSetDevice={(device) => dispatch({ type: 'SET_DEVICE', device })}
                        onSetZoom={(zoom) => dispatch({ type: 'SET_ZOOM', zoom })}
                        onUpdateCanvas={(patch: Partial<PageCanvas>) => {
                            if (canEditRef.current) {
                                dispatch({ type: 'SET_CANVAS', patch });
                            }
                        }}
                    />
                </div>
                {showInspector ? (
                    <aside className="ed-panel ed-panel--right" aria-label="Инспектор">
                        <Inspector
                            document={state.document}
                            node={selected}
                            device={state.device}
                            canEdit={canEdit}
                            onUpdateNode={updateNode}
                            onRename={rename}
                            onToggleVisible={toggleVisible}
                            onToggleLock={toggleLock}
                            onSetBackground={(patch, coalesce) => {
                                if (canEditRef.current) {
                                    dispatch({ type: 'SET_BACKGROUND', patch, ...coalesce });
                                }
                            }}
                            onSetSeo={(patch, coalesce) => {
                                if (canEditRef.current) {
                                    dispatch({ type: 'SET_SEO', patch, ...coalesce });
                                }
                            }}
                            onSetCanvas={(patch, coalesce) => {
                                if (canEditRef.current) {
                                    dispatch({ type: 'SET_CANVAS', patch, ...coalesce });
                                }
                            }}
                            onSetDevice={(device) => dispatch({ type: 'SET_DEVICE', device })}
                            onOpenMedia={openMedia}
                        />
                    </aside>
                ) : null}
            </main>

            <StatusBar
                saveState={saveState}
                toast={toast}
                onDismissToast={() => setToast(null)}
                readOnly={!canEdit}
                lockMessage={lockMessage}
                nodeCount={Math.max(0, allNodes(state.document).length - 1)}
                device={state.device}
                zoom={state.zoom}
                lastSavedAt={lastSavedAt}
            />

            {mediaTarget ? (
                <MediaPicker
                    api={api}
                    canEdit={canEdit}
                    accept={mediaAcceptValue}
                    imageMaxBytes={props.mediaLimits.imageBytes}
                    videoMaxBytes={props.mediaLimits.videoBytes}
                    onClose={() => setMediaTarget(null)}
                    onSelect={applyMediaSelection}
                    onNotice={(message, kind) => setToast({ kind, message })}
                />
            ) : null}

            {confirm && activeConfirm ? (
                <ConfirmDialog
                    open
                    title={activeConfirm.title}
                    description={confirmDescription}
                    confirmLabel={activeConfirm.confirm}
                    tone={activeConfirm.tone}
                    onConfirm={handleConfirm}
                    onCancel={() => setConfirm(null)}
                >
                    {renderConfirm()}
                </ConfirmDialog>
            ) : null}
        </div>
    );
}

/** A broken JSON payload must never become an autosavable empty document. */
function isPageDocument(value: unknown): value is PageDocument {
    if (value === null || typeof value !== 'object') {
        return false;
    }
    const candidate = value as Partial<PageDocument>;

    return typeof candidate.version === 'number'
        && (candidate.mode === 'sections' || candidate.mode === 'canvas')
        && Array.isArray(candidate.nodes)
        && candidate.nodes.length > 0
        && candidate.nodes.every((node) => node !== null && typeof node === 'object' && typeof node.id === 'string');
}

function mediaLimitBytes(raw: string | undefined, fallbackKb: number): number {
    const kilobytes = Number(raw ?? fallbackKb);

    return (Number.isFinite(kilobytes) && kilobytes > 0 ? kilobytes : fallbackKb) * 1024;
}

function readMount(): { config: EditorAppProps } | { error: string } {
    const element = document.getElementById('qr-editor');
    if (!element) {
        return { error: 'Не найден контейнер редактора (#qr-editor).' };
    }
    if (!element.dataset.pageId) {
        return { error: 'Не указан идентификатор страницы.' };
    }
    const dataElement = document.getElementById('qr-editor-data');
    let documentData: PageDocument;
    try {
        const parsed: unknown = JSON.parse(dataElement?.textContent ?? '');
        if (!isPageDocument(parsed)) {
            return { error: 'Не удалось прочитать JSON документа. Редактор открыт в режиме чтения.' };
        }
        documentData = parsed;
    } catch {
        return { error: 'Не удалось прочитать JSON документа. Редактор открыт в режиме чтения.' };
    }
    const autosaveRaw = Number(element.dataset.autosaveSeconds ?? 8);
    const versionRaw = Number(element.dataset.versionNumber ?? '');
    const publishedAt = element.dataset.publishedAt ?? '';

    return {
        config: {
            element,
            pageId: element.dataset.pageId,
            publicUrl: element.dataset.publicUrl ?? '',
            previewUrl: element.dataset.previewUrl ?? '',
            csrf: element.dataset.csrf ?? '',
            autosaveSeconds: Number.isFinite(autosaveRaw) && autosaveRaw > 0 ? autosaveRaw : 8,
            mediaLimits: {
                imageBytes: mediaLimitBytes(element.dataset.imageMaxKb, 102400),
                videoBytes: mediaLimitBytes(element.dataset.videoMaxKb, 614400),
            },
            versionNumber: Number.isFinite(versionRaw) && versionRaw > 0 ? versionRaw : null,
            publishedAt: publishedAt === '' ? null : publishedAt,
            document: documentData,
        },
    };
}

function boot(): void {
    const mount = readMount();
    if ('error' in mount) {
        const target = document.getElementById('qr-editor');
        if (target) {
            createRoot(target).render(<BootError message={mount.error} />);
        }

        return;
    }
    createRoot(mount.config.element).render(<EditorApp {...mount.config} />);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
    boot();
}
