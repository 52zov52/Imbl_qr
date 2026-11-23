import { createRoot } from 'react-dom/client';
import { useCallback, useEffect, useMemo, useReducer, useRef, useState } from 'react';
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
    rootNode,
    type NodePatch,
} from './editor/store';
import {
    createEmptyDocument,
    createNode,
    makeId,
    type MountConfig,
    type NodeType,
    type PageBackground,
    type PageCanvas,
    type PageDocument,
    type PageSeo,
    type SaveState,
    type Toast,
} from './editor/types';
import { Canvas } from './editor/components/Canvas';
import { Inspector } from './editor/components/Inspector';
import { LayersPanel } from './editor/components/LayersPanel';
import { MediaPicker } from './editor/components/MediaPicker';
import { PreviewBar } from './editor/components/PreviewBar';
import { StatusBar } from './editor/components/StatusBar';
import { Toolbar } from './editor/components/Toolbar';

interface EditorAppProps extends MountConfig {
    parseFailed: boolean;
}

type LockStatus = 'pending' | 'active' | 'readonly';

function EditorApp(props: EditorAppProps) {
    const [state, dispatch] = useReducer(editorReducer, props.document, createInitialState);
    const api = useMemo(() => createApi(props.pageId, props.csrf), [props.pageId, props.csrf]);
    const sessionToken = useRef(makeId()).current;
    const [lockStatus, setLockStatus] = useState<LockStatus>('pending');
    const [lockMessage, setLockMessage] = useState('Ожидание блокировки…');
    const [saveState, setSaveState] = useState<SaveState>('saved');
    const [toast, setToast] = useState<Toast | null>(
        props.parseFailed ? { kind: 'error', message: 'Не удалось прочитать JSON документа. Загружен пустой документ.' } : null,
    );
    const [publishing, setPublishing] = useState(false);
    const [publicUrl, setPublicUrl] = useState(props.publicUrl);
    const [lastSavedAt, setLastSavedAt] = useState<string | null>(null);
    const [mediaTarget, setMediaTarget] = useState<string | null>(null);
    const [showLayers, setShowLayers] = useState(true);
    const [showInspector, setShowInspector] = useState(true);
    const savingRef = useRef(false);
    const revisionRef = useRef(state.revision);
    revisionRef.current = state.revision;

    const canEdit = lockStatus === 'active';
    const selected = findNode(state.document, state.selectedId) ?? rootNode(state.document);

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
                setLockMessage(locked ? 'открыто другим пользователем' : 'сервер не выдал блокировку');
                setToast({ kind: 'error', message: locked ? 'Страница уже открыта в другом редакторе. Режим чтения.' : errorMessage(error) });
            });

        return () => {
            cancelled = true;
        };
    }, [api, sessionToken]);

    useEffect(() => {
        if (lockStatus !== 'active') {
            return;
        }
        const timer = window.setInterval(() => {
            void api.heartbeat(sessionToken).catch((error: unknown) => {
                setLockStatus('readonly');
                setLockMessage('сессия истекла');
                setToast({ kind: 'error', message: `Редактирование остановлено: ${errorMessage(error)}` });
            });
        }, 60_000);

        return () => window.clearInterval(timer);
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
        if (window.innerWidth <= 1024) {
            setShowLayers(false);
            setShowInspector(false);
        }
    }, []);

    useEffect(() => {
        // Keep an explicit save error visible until the next successful save.
        if (state.dirty && saveState === 'saved') {
            setSaveState('unsaved');
        }
    }, [state.dirty, saveState]);

    const save = useCallback(
        async (kind: 'auto' | 'manual'): Promise<boolean> => {
            if (!canEdit || savingRef.current) {
                return false;
            }
            savingRef.current = true;
            const revisionAtSave = state.revision;
            setSaveState('saving');
            try {
                const result = await api.saveDocument({
                    document: state.document,
                    kind,
                    session_token: sessionToken,
                    ...(kind === 'manual' ? { label: 'Ручное сохранение' } : {}),
                });
                const unchanged = revisionRef.current === revisionAtSave;
                if (unchanged) {
                    dispatch({ type: 'MARK_SAVED' });
                }
                setLastSavedAt(result.savedAt ?? new Date().toISOString());
                setSaveState(unchanged ? 'saved' : 'unsaved');
                if (kind === 'manual') {
                    setToast({ kind: 'success', message: 'Черновик сохранён, создана новая версия.' });
                }

                return unchanged;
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
        [api, canEdit, sessionToken, state.document, state.revision],
    );

    useEffect(() => {
        if (!state.dirty || !canEdit || saveState === 'saving') {
            return;
        }
        const timer = window.setTimeout(() => {
            void save('auto');
        }, Math.max(1, props.autosaveSeconds) * 1000);

        return () => window.clearTimeout(timer);
    }, [state.dirty, state.revision, canEdit, save, saveState, props.autosaveSeconds]);

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent): void => {
            if (!(event.ctrlKey || event.metaKey)) {
                return;
            }
            const key = event.key.toLowerCase();
            if (key === 's') {
                event.preventDefault();
                void save('manual');
            } else if (key === 'z') {
                event.preventDefault();
                dispatch({ type: event.shiftKey ? 'REDO' : 'UNDO' });
            } else if (key === 'y') {
                event.preventDefault();
                dispatch({ type: 'REDO' });
            }
        };
        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [save]);

    const handlePublish = useCallback(async (): Promise<void> => {
        if (!canEdit || publishing) {
            return;
        }
        if (!window.confirm('Опубликовать текущий черновик? Публичная страница обновится сразу после публикации.')) {
            return;
        }
        setPublishing(true);
        try {
            // Publishing snapshots the saved draft, so flush pending edits first.
            if (state.dirty && !(await save('manual'))) {
                return;
            }
            const result = await api.publish();
            setPublicUrl(result.publicUrl || props.publicUrl);
            setToast({ kind: 'success', message: 'Страница опубликована.' });
        } catch (error) {
            setToast({ kind: 'error', message: errorMessage(error) });
        } finally {
            setPublishing(false);
        }
    }, [api, canEdit, publishing, props.publicUrl, save, state.dirty]);

    const updateNode = (id: string, patch: NodePatch): void => {
        if (canEdit) {
            dispatch({ type: 'UPDATE_NODE', id, patch });
        }
    };
    const deleteNode = (id: string): void => {
        if (canEdit) {
            dispatch({ type: 'DELETE_NODE', id });
        }
    };
    const moveNode = (id: string, parentId: string, index: number): void => {
        if (canEdit) {
            dispatch({ type: 'MOVE_NODE', id, parentId, index });
        }
    };
    const toggleVisible = (id: string): void => {
        if (canEdit) {
            dispatch({ type: 'TOGGLE_VISIBLE', id });
        }
    };
    const toggleLock = (id: string): void => {
        if (canEdit) {
            dispatch({ type: 'TOGGLE_LOCK', id });
        }
    };
    const rename = (id: string, name: string): void => {
        if (canEdit) {
            dispatch({ type: 'RENAME', id, name });
        }
    };

    const addBlock = (type: NodeType): void => {
        if (!canEdit) {
            return;
        }
        const current = findNode(state.document, state.selectedId);
        const parent = findParent(state.document, state.selectedId);
        let targetId = rootNode(state.document).id;
        if (current && canContain(current) && !current.locked) {
            targetId = current.id;
        } else if (parent && canContain(parent) && !parent.locked) {
            targetId = parent.id;
        }
        const created = createNode(type);
        dispatch({ type: 'INSERT_NODE', parentId: targetId, node: created });
        setToast({ kind: 'info', message: `Добавлен блок «${created.name}».` });
    };

    const handleMediaSelect = (url: string): void => {
        if (!mediaTarget) {
            return;
        }
        const [scope, key] = mediaTarget.split('.');
        if (scope === 'background') {
            dispatch({ type: 'SET_BACKGROUND', patch: { [key]: url } as Partial<PageBackground> });
        } else if (scope === 'seo') {
            dispatch({ type: 'SET_SEO', patch: { [key]: url } as Partial<PageSeo> });
        } else if (scope === 'styles') {
            dispatch({ type: 'UPDATE_NODE', id: state.selectedId, patch: { styles: { [key]: url } } });
        } else {
            dispatch({ type: 'UPDATE_NODE', id: state.selectedId, patch: { props: { [key]: url } } });
        }
        setMediaTarget(null);
    };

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
                    canUndo={state.past.length > 0}
                    canRedo={state.future.length > 0}
                    canEdit={canEdit}
                    showLayers={showLayers}
                    showInspector={showInspector}
                    onToggleLayers={() => setShowLayers((value) => !value)}
                    onToggleInspector={() => setShowInspector((value) => !value)}
                    onSetMode={(mode) => {
                        if (canEdit) {
                            dispatch({ type: 'SET_MODE', mode });
                        }
                    }}
                    onAddBlock={addBlock}
                    onUndo={() => {
                        if (canEdit) {
                            dispatch({ type: 'UNDO' });
                        }
                    }}
                    onRedo={() => {
                        if (canEdit) {
                            dispatch({ type: 'REDO' });
                        }
                    }}
                    onSave={() => void save('manual')}
                />
                <PreviewBar
                    publicUrl={publicUrl}
                    previewUrl={props.previewUrl}
                    canEdit={canEdit && saveState !== 'saving'}
                    publishing={publishing}
                    onPublish={() => void handlePublish()}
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
                            onDelete={deleteNode}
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
                        onDelete={deleteNode}
                        onMove={moveNode}
                        onSetDevice={(device) => dispatch({ type: 'SET_DEVICE', device })}
                        onSetZoom={(zoom) => dispatch({ type: 'SET_ZOOM', zoom })}
                        onUpdateCanvas={(patch: Partial<PageCanvas>) => {
                            if (canEdit) {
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
                            onSetBackground={(patch) => {
                                if (canEdit) {
                                    dispatch({ type: 'SET_BACKGROUND', patch });
                                }
                            }}
                            onSetSeo={(patch) => {
                                if (canEdit) {
                                    dispatch({ type: 'SET_SEO', patch });
                                }
                            }}
                            onSetCanvas={(patch) => {
                                if (canEdit) {
                                    dispatch({ type: 'SET_CANVAS', patch });
                                }
                            }}
                            onSetDevice={(device) => dispatch({ type: 'SET_DEVICE', device })}
                            onOpenMedia={(path) => {
                                if (canEdit) {
                                    setMediaTarget(path);
                                }
                            }}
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
                    onClose={() => setMediaTarget(null)}
                    onSelect={handleMediaSelect}
                    onNotice={(message, kind) => setToast({ kind, message })}
                />
            ) : null}
        </div>
    );
}

function readMount(): { config: EditorAppProps } | { error: string } {
    const element = document.getElementById('qr-editor');
    if (!element) {
        return { error: 'mount-missing' };
    }
    const dataElement = document.getElementById('qr-editor-data');
    let documentData: PageDocument = createEmptyDocument();
    let parseFailed = false;
    try {
        const parsed: unknown = JSON.parse(dataElement?.textContent ?? '');
        if (parsed !== null && typeof parsed === 'object' && Array.isArray((parsed as PageDocument).nodes)) {
            documentData = parsed as PageDocument;
        } else {
            parseFailed = true;
        }
    } catch {
        parseFailed = true;
    }
    const autosaveRaw = Number(element.dataset.autosaveSeconds ?? 8);

    return {
        config: {
            element,
            pageId: element.dataset.pageId ?? '',
            publicUrl: element.dataset.publicUrl ?? '',
            previewUrl: element.dataset.previewUrl ?? '',
            csrf: element.dataset.csrf ?? '',
            autosaveSeconds: Number.isFinite(autosaveRaw) && autosaveRaw > 0 ? autosaveRaw : 8,
            document: documentData,
            parseFailed,
        },
    };
}

function boot(): void {
    const mount = readMount();
    if ('error' in mount) {
        return;
    }
    createRoot(mount.config.element).render(<EditorApp {...mount.config} />);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
    boot();
}
