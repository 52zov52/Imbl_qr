import { useEffect, useMemo, useRef, useState, type DragEvent as ReactDragEvent, type KeyboardEvent as ReactKeyboardEvent, type ReactNode } from 'react';
import type { PageDocument, PageNode } from '../types';
import { canContain, findNode, findParent, isDescendant, nodeTypeLabel, rootNode } from '../store';
import { Icon } from './Toolbar';

export interface LayersPanelProps {
    document: PageDocument;
    selectedId: string;
    canEdit: boolean;
    onSelect(id: string): void;
    onToggleVisible(id: string): void;
    onToggleLock(id: string): void;
    onRename(id: string, name: string): void;
    onDelete(id: string): void;
    onMove(id: string, parentId: string, index: number): void;
}

interface FlatRow {
    node: PageNode;
    parentId: string | null;
    depth: number;
}

type DropPosition = 'inside' | 'before' | 'after';

export function LayersPanel({
    document,
    selectedId,
    canEdit,
    onSelect,
    onToggleVisible,
    onToggleLock,
    onRename,
    onDelete,
    onMove,
}: LayersPanelProps) {
    const root = rootNode(document);
    const [expanded, setExpanded] = useState<Record<string, boolean>>(() => ({ [root.id]: true }));
    const [focusedId, setFocusedId] = useState(selectedId);
    const [renamingId, setRenamingId] = useState<string | null>(null);
    const [renameValue, setRenameValue] = useState('');
    const [draggingId, setDraggingId] = useState<string | null>(null);
    const [dropTarget, setDropTarget] = useState<{ id: string; position: DropPosition } | null>(null);
    const rowRefs = useRef<Record<string, HTMLDivElement | null>>({});

    useEffect(() => {
        setExpanded({ [root.id]: true });
    }, [root.id]);

    const flat = useMemo(() => {
        const rows: FlatRow[] = [];
        const walk = (nodes: PageNode[], parentId: string | null, depth: number): void => {
            for (const node of nodes) {
                rows.push({ node, parentId, depth });
                if (node.children.length > 0 && expanded[node.id]) {
                    walk(node.children, node.id, depth + 1);
                }
            }
        };
        walk(document.nodes, null, 0);

        return rows;
    }, [document, expanded]);

    useEffect(() => {
        setFocusedId(selectedId);
    }, [selectedId]);

    const focusRow = (id: string): void => {
        setFocusedId(id);
        rowRefs.current[id]?.focus();
    };

    const beginRename = (node: PageNode): void => {
        if (!canEdit || node.locked || node.id === root.id) {
            return;
        }
        setRenamingId(node.id);
        setRenameValue(node.name);
    };

    const commitRename = (): void => {
        if (renamingId && renameValue.trim() !== '') {
            onRename(renamingId, renameValue.trim());
        }
        setRenamingId(null);
    };

    const moveByKeyboard = (node: PageNode, parentId: string | null, direction: -1 | 1): void => {
        if (!canEdit || node.locked || !parentId) {
            return;
        }
        const parent = findNode(document, parentId);
        if (!parent) {
            return;
        }
        const index = parent.children.findIndex((child) => child.id === node.id);
        const nextIndex = Math.max(0, Math.min(parent.children.length - 1, index + direction));
        if (nextIndex !== index) {
            onMove(node.id, parentId, nextIndex);
        }
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>, row: FlatRow): void => {
        const { node, parentId } = row;
        if (event.target !== event.currentTarget) {
            if (event.key === 'Escape' && renamingId === node.id) {
                setRenamingId(null);
            }

            return;
        }

        if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            moveByKeyboard(node, parentId, event.key === 'ArrowUp' ? -1 : 1);

            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const current = flat.findIndex((item) => item.node.id === node.id);
            const next = flat[current + (event.key === 'ArrowDown' ? 1 : -1)];
            if (next) {
                focusRow(next.node.id);
            }

            return;
        }
        if (event.key === 'ArrowRight') {
            event.preventDefault();
            if (node.children.length > 0 && !expanded[node.id]) {
                setExpanded((current) => ({ ...current, [node.id]: true }));
            } else if (node.children.length > 0) {
                focusRow(node.children[0].id);
            }

            return;
        }
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            if (node.children.length > 0 && expanded[node.id]) {
                setExpanded((current) => ({ ...current, [node.id]: false }));
            } else if (parentId) {
                focusRow(parentId);
            }

            return;
        }
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onSelect(node.id);

            return;
        }
        if (event.key === 'F2') {
            event.preventDefault();
            beginRename(node);

            return;
        }
        if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            const parent = row.parentId === null ? null : findNode(document, row.parentId);
            if (canEdit && !node.locked && node.id !== root.id && parent && !parent.locked) {
                onDelete(node.id);
            }
        }
    };

    const positionForDrop = (event: ReactDragEvent<HTMLDivElement>, node: PageNode): DropPosition => {
        const rect = event.currentTarget.getBoundingClientRect();
        const relativeY = rect.height === 0 ? 0.5 : (event.clientY - rect.top) / rect.height;
        if (!canContain(node) || node.locked) {
            return relativeY < 0.5 ? 'before' : 'after';
        }

        return relativeY < 0.3 ? 'before' : relativeY > 0.7 ? 'after' : 'inside';
    };

    const handleDragStart = (event: ReactDragEvent<HTMLDivElement>, node: PageNode): void => {
        event.stopPropagation();
        if (!canEdit || node.locked || node.id === root.id) {
            event.preventDefault();

            return;
        }
        event.dataTransfer.setData('text/plain', node.id);
        event.dataTransfer.effectAllowed = 'move';
        setDraggingId(node.id);
    };

    const handleDragOver = (event: ReactDragEvent<HTMLDivElement>, node: PageNode): void => {
        const parent = findParent(document, node.id);
        if (!draggingId || draggingId === node.id || isDescendant(document, draggingId, node.id) || parent?.locked) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        event.dataTransfer.dropEffect = 'move';
        setDropTarget({ id: node.id, position: positionForDrop(event, node) });
    };

    const handleDrop = (event: ReactDragEvent<HTMLDivElement>, node: PageNode, parentId: string | null): void => {
        event.preventDefault();
        event.stopPropagation();
        const draggedId = event.dataTransfer.getData('text/plain') || draggingId;
        const target = { id: node.id, position: positionForDrop(event, node) };
        setDraggingId(null);
        setDropTarget(null);
        if (!draggedId || draggedId === node.id || isDescendant(document, draggedId, node.id)) {
            return;
        }
        if (target.position === 'inside') {
            onMove(draggedId, node.id, node.children.length);

            return;
        }
        const parent = parentId ? findNode(document, parentId) : root;
        if (!parent) {
            return;
        }
        const targetIndex = parent.children.findIndex((child) => child.id === node.id);
        const draggedIndex = parent.children.findIndex((child) => child.id === draggedId);
        let index = targetIndex + (target.position === 'after' ? 1 : 0);
        if (draggedIndex !== -1 && draggedIndex < index) {
            index -= 1;
        }
        onMove(draggedId, parent.id, index);
    };

    const renderRow = (row: FlatRow): ReactNode => {
        const { node, parentId, depth } = row;
        const isRoot = node.id === root.id;
        const isRenaming = renamingId === node.id;
        const isDropTarget = dropTarget?.id === node.id;
        const childrenVisible = node.children.length > 0 && expanded[node.id];
        const parent = parentId === null ? null : findNode(document, parentId);
        const readOnlyReason = canEdit ? null : 'режим чтения';
        const visibilityAction = node.visible ? 'Скрыть' : 'Показать';
        const visibilityReason = readOnlyReason
            ?? (isRoot ? 'корневой слой нельзя скрыть' : node.locked ? 'сначала разблокируйте слой' : null);
        const visibilityTitle = visibilityReason === null
            ? visibilityAction
            : `${visibilityAction} недоступно: ${visibilityReason}`;
        const visibilityAriaLabel = visibilityReason === null
            ? `${visibilityAction} ${node.name}`
            : `${visibilityAction} ${node.name} недоступно: ${visibilityReason}`;
        const lockAction = node.locked ? 'Разблокировать' : 'Заблокировать';
        const lockReason = readOnlyReason ?? (isRoot ? 'корневой слой нельзя заблокировать' : null);
        const lockTitle = lockReason === null ? lockAction : `${lockAction} недоступно: ${lockReason}`;
        const deleteReason = readOnlyReason
            ?? (isRoot ? 'корневой слой нельзя удалить'
                : node.locked ? 'слой заблокирован'
                    : parent?.locked ? 'родительский слой заблокирован' : null);
        const deleteTitle = deleteReason === null ? 'Удалить' : `Удалить недоступно: ${deleteReason}`;

        return (
            <li role="none" key={node.id}>
                <div
                    ref={(element) => {
                        rowRefs.current[node.id] = element;
                    }}
                    role="treeitem"
                    aria-level={depth + 1}
                    aria-selected={selectedId === node.id}
                    aria-expanded={node.children.length > 0 ? Boolean(expanded[node.id]) : undefined}
                    tabIndex={focusedId === node.id ? 0 : -1}
                    className={[
                        'ed-tree__row',
                        selectedId === node.id ? 'is-selected' : '',
                        node.visible ? '' : 'is-hidden',
                        node.locked ? 'is-locked' : '',
                        isDropTarget ? `is-drop-${dropTarget.position}` : '',
                    ]
                        .filter(Boolean)
                        .join(' ')}
                    style={{ paddingLeft: `${6 + depth * 14}px` }}
                    draggable={canEdit && !node.locked && !isRoot}
                    onFocus={() => setFocusedId(node.id)}
                    onClick={() => onSelect(node.id)}
                    onKeyDown={(event) => handleKeyDown(event, row)}
                    onDragStart={(event) => handleDragStart(event, node)}
                    onDragOver={(event) => handleDragOver(event, node)}
                    onDragLeave={(event) => {
                        event.stopPropagation();
                        setDropTarget((current) => (current?.id === node.id ? null : current));
                    }}
                    onDrop={(event) => handleDrop(event, node, parentId)}
                    onDragEnd={(event) => {
                        event.stopPropagation();
                        setDraggingId(null);
                        setDropTarget(null);
                    }}
                >
                    <button
                        type="button"
                        className="ed-tree__twisty"
                        aria-label={expanded[node.id] ? `Свернуть ${node.name}` : `Развернуть ${node.name}`}
                        disabled={node.children.length === 0}
                        onClick={(event) => {
                            event.stopPropagation();
                            setExpanded((current) => ({ ...current, [node.id]: !current[node.id] }));
                        }}
                    >
                        {node.children.length > 0 ? <Icon name="chevron" /> : <span aria-hidden="true">·</span>}
                    </button>
                    <span className="ed-tree__kind" title={nodeTypeLabel(node.type)} aria-hidden="true">
                        {nodeTypeLabel(node.type).slice(0, 2).toUpperCase()}
                    </span>
                    {isRenaming ? (
                        <input
                            className="ed-tree__rename"
                            value={renameValue}
                            autoFocus
                            draggable={false}
                            aria-label="Новое имя слоя"
                            onChange={(event) => setRenameValue(event.target.value)}
                            onClick={(event) => event.stopPropagation()}
                            onPointerDown={(event) => event.stopPropagation()}
                            onBlur={commitRename}
                            onKeyDown={(event) => {
                                event.stopPropagation();
                                if (event.key === 'Enter') {
                                    commitRename();
                                } else if (event.key === 'Escape') {
                                    setRenamingId(null);
                                }
                            }}
                        />
                    ) : (
                        <span className="ed-tree__name" onDoubleClick={(event) => { event.stopPropagation(); beginRename(node); }}>
                            {node.name}
                        </span>
                    )}
                    <span className="ed-tree__actions">
                        <button
                            type="button"
                            className="ed-tree__action"
                            aria-label={visibilityAriaLabel}
                            title={visibilityTitle}
                            disabled={visibilityReason !== null}
                            onClick={(event) => {
                                event.stopPropagation();
                                onToggleVisible(node.id);
                            }}
                        >
                            <Icon name={node.visible ? 'eye' : 'eye-off'} />
                        </button>
                        <button
                            type="button"
                            className="ed-tree__action"
                            aria-label={lockReason === null ? `${lockAction} ${node.name}` : `${lockAction} ${node.name} недоступно: ${lockReason}`}
                            title={lockTitle}
                            disabled={lockReason !== null}
                            onClick={(event) => {
                                event.stopPropagation();
                                onToggleLock(node.id);
                            }}
                        >
                            <Icon name={node.locked ? 'lock' : 'unlock'} />
                        </button>
                        <button
                            type="button"
                            className="ed-tree__action ed-tree__action--danger"
                            aria-label={deleteReason === null ? `Удалить ${node.name}` : `Удалить ${node.name} недоступно: ${deleteReason}`}
                            title={deleteTitle}
                            disabled={deleteReason !== null}
                            onClick={(event) => {
                                event.stopPropagation();
                                onDelete(node.id);
                            }}
                        >
                            <Icon name="trash" />
                        </button>
                    </span>
                </div>
                {childrenVisible ? (
                    <ul role="group" className="ed-tree__group">
                        {node.children.map((child) => renderRow({ node: child, parentId: node.id, depth: depth + 1 }))}
                    </ul>
                ) : null}
            </li>
        );
    };

    return (
        <section className="ed-panel-section" aria-labelledby="ed-layers-heading">
            <div className="ed-panel-head">
                <h2 id="ed-layers-heading" className="ed-panel-head__title">
                    Слои
                </h2>
                <span className="ed-panel-head__count">{flat.length - 1}</span>
            </div>
            <div className="ed-panel-body">
                <ul role="tree" aria-label="Слои страницы" className="ed-tree">
                    {flat.filter((row) => row.parentId === null).map(renderRow)}
                </ul>
            </div>
            <p className="ed-panel-foot">F2 — имя · Alt+↑/↓ — порядок · перетаскивание — в другую группу</p>
        </section>
    );
}
