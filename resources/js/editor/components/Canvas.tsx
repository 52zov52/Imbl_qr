import { useRef, useState, type CSSProperties, type DragEvent as ReactDragEvent, type KeyboardEvent as ReactKeyboardEvent, type PointerEvent as ReactPointerEvent } from 'react';
import type { Device, PageBackground, PageCanvas, PageDocument, PageNode } from '../types';
import { DEVICE_LABELS, numberValue, safeColor, safeUrl } from '../types';
import { applySnap, canContain, deviceWidth, findNode, geometryFor, isDescendant, isStackedDevice, nodeTypeLabel, rootNode, type Geometry, type NodePatch } from '../store';
import { Icon } from './Toolbar';
import { NodePreview, type PreviewRenderState } from './NodePreview';

const END_DROP_ID = '__end__';

export interface CanvasProps {
    document: PageDocument;
    selectedId: string;
    device: Device;
    zoom: number;
    canEdit: boolean;
    onSelect(id: string): void;
    onUpdateNode(id: string, patch: NodePatch): void;
    onDelete(id: string): void;
    onMove(id: string, parentId: string, index: number): void;
    onSetDevice(device: Device): void;
    onSetZoom(zoom: number): void;
    onUpdateCanvas(patch: Partial<PageCanvas>): void;
}

function pageBackgroundStyle(background: PageBackground): CSSProperties {
    if (background.type === 'gradient' || background.type === 'pattern') {
        return {
            backgroundImage: `linear-gradient(${numberValue(background.angle, 135)}deg, ${safeColor(background.gradientFrom, '#7A2020')}, ${safeColor(background.gradientTo, '#3A1C18')})`,
        };
    }
    if (background.type === 'image') {
        return {};
    }

    return { backgroundColor: safeColor(background.color, '#FAF3E7') };
}

/** Mirrors the image/overlay markup in views/public/page.blade.php. */
function PageBackgroundLayers({ background }: { background: PageBackground }) {
    if (background.type !== 'image') {
        return null;
    }
    const url = safeUrl(background.imageUrl);
    if (url === null) {
        return null;
    }
    const overlayOpacity = Math.max(0, Math.min(1, numberValue(background.overlayOpacity, 0.15)));
    const blur = Math.max(0, Math.min(40, numberValue(background.blur, 0)));

    return (
        <>
            <img className="ed-page-bg" src={url} alt="" aria-hidden="true" decoding="async" />
            {overlayOpacity > 0 ? (
                <span
                    className="ed-page-bg-overlay"
                    style={{
                        backgroundColor: safeColor(background.overlayColor, '#3A1C18'),
                        opacity: overlayOpacity,
                        ...(blur > 0 ? { backdropFilter: `blur(${Math.round(blur)}px)` } : {}),
                    }}
                />
            ) : null}
        </>
    );
}

function CanvasBar({
    document,
    device,
    zoom,
    canEdit,
    onSetDevice,
    onSetZoom,
    onUpdateCanvas,
}: Pick<CanvasProps, 'document' | 'device' | 'zoom' | 'canEdit' | 'onSetDevice' | 'onSetZoom' | 'onUpdateCanvas'>) {
    const stacked = isStackedDevice(device);

    return (
        <div className="ed-canvas-bar" role="toolbar" aria-label="Настройки холста">
            <div className="ed-seg-group" role="group" aria-label="Устройство">
                {(['desktop', 'tablet', 'mobile'] as Device[]).map((value) => (
                    <button type="button" key={value} className="ed-seg" aria-pressed={device === value} disabled={!canEdit} onClick={() => onSetDevice(value)} title={DEVICE_LABELS[value]}>
                        {DEVICE_LABELS[value]}
                    </button>
                ))}
            </div>
            <label className="ed-field-inline">
                <span>Масштаб</span>
                <select value={zoom} disabled={!canEdit || stacked} title={stacked ? 'Масштаб доступен только на Desktop' : undefined} onChange={(event) => onSetZoom(Number(event.target.value))} aria-label="Масштаб холста">
                    {[50, 75, 100, 125].map((value) => (
                        <option key={value} value={value}>
                            {value}%
                        </option>
                    ))}
                </select>
            </label>
            <label className="ed-check-inline">
                <input
                    type="checkbox"
                    checked={document.canvas.snapToGrid}
                    disabled={!canEdit}
                    onChange={(event) => onUpdateCanvas({ snapToGrid: event.target.checked })}
                />
                Привязка к сетке
            </label>
            <label className="ed-field-inline">
                <span>Сетка</span>
                <input
                    type="number"
                    min={4}
                    max={128}
                    value={document.canvas.gridSize}
                    disabled={!canEdit}
                    onChange={(event) => onUpdateCanvas({ gridSize: Math.max(4, Math.min(128, Number(event.target.value) || 16)) })}
                    aria-label="Размер сетки"
                />
            </label>
        </div>
    );
}

interface CanvasNodeProps {
    node: PageNode;
    parentId: string;
    index: number;
    document: PageDocument;
    device: Device;
    zoom: number;
    selectedId: string;
    canEdit: boolean;
    stacked: boolean;
    imageState: PreviewRenderState;
    onSelect(id: string): void;
    onUpdateNode(id: string, patch: NodePatch): void;
    onDelete(id: string): void;
    onMove(id: string, parentId: string, index: number): void;
}

function CanvasNode({ node, parentId, index, document, device, zoom, selectedId, canEdit, stacked, imageState, onSelect, onUpdateNode, onDelete, onMove }: CanvasNodeProps) {
    const geometry = geometryFor(node, device, index);
    const [preview, setPreview] = useState<Geometry | null>(null);
    const previewRef = useRef<Geometry | null>(null);
    const dragRef = useRef<{ mode: 'move' | 'resize'; handle: string; startX: number; startY: number; origin: Geometry } | null>(null);
    const active = preview ?? geometry;
    const factor = zoom / 100;
    const isRoot = node.id === rootNode(document).id;
    const isHiddenHere = Boolean(node.responsive[device]?.hidden);
    const isSelected = selectedId === node.id;

    const persist = (next: Geometry): void => {
        onUpdateNode(node.id, {
            responsive: {
                [device]: {
                    x: Math.round(next.x),
                    y: Math.round(next.y),
                    w: Math.round(next.w),
                    h: Math.round(next.h),
                },
            },
        });
    };

    const editText = (id: string, key: string, value: string): void => {
        if (!canEdit) {
            return;
        }
        const textKeys = key === 'content' || key === 'text' || key === 'title';
        onUpdateNode(id, {
            props: {
                [key]: value === '' ? undefined : value,
                ...(textKeys ? { html: undefined } : {}),
            },
            coalesceKey: `inline:${key}`,
            coalesceAt: Date.now(),
        });
    };

    const startDrag = (event: ReactPointerEvent<HTMLElement>, mode: 'move' | 'resize', handle: string): void => {
        if (!canEdit || node.locked || stacked) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        event.currentTarget.setPointerCapture(event.pointerId);
        dragRef.current = { mode, handle, startX: event.clientX, startY: event.clientY, origin: geometry };
        previewRef.current = geometry;
        setPreview(geometry);
        onSelect(node.id);
    };

    const resizeGeometry = (origin: Geometry, handle: string, dx: number, dy: number): Geometry => {
        const snap = document.canvas.snapToGrid;
        const grid = document.canvas.gridSize;
        const snapValue = (value: number): number => applySnap(value, grid, snap);
        const next: Geometry = { ...origin };

        if (handle.includes('w')) {
            const right = origin.x + origin.w;
            const left = Math.min(snapValue(origin.x + dx), right - 40);
            next.x = left;
            next.w = right - left;
        }
        if (handle.includes('e')) {
            next.w = Math.max(40, snapValue(origin.w + dx));
        }
        if (handle.includes('n')) {
            const bottom = origin.y + origin.h;
            const top = Math.min(snapValue(origin.y + dy), bottom - 32);
            next.y = top;
            next.h = bottom - top;
        }
        if (handle.includes('s')) {
            next.h = Math.max(32, snapValue(origin.h + dy));
        }

        return next;
    };

    const handleDragMove = (event: ReactPointerEvent<HTMLElement>): void => {
        const drag = dragRef.current;
        if (!drag) {
            return;
        }
        const dx = (event.clientX - drag.startX) / factor;
        const dy = (event.clientY - drag.startY) / factor;
        const next: Geometry = drag.mode === 'move'
            ? {
                ...drag.origin,
                x: applySnap(drag.origin.x + dx, document.canvas.gridSize, document.canvas.snapToGrid),
                y: applySnap(drag.origin.y + dy, document.canvas.gridSize, document.canvas.snapToGrid),
            }
            : resizeGeometry(drag.origin, drag.handle, dx, dy);

        previewRef.current = next;
        setPreview(next);
    };

    const endDrag = (): void => {
        const drag = dragRef.current;
        if (!drag) {
            return;
        }
        dragRef.current = null;
        const next = previewRef.current;
        setPreview(null);
        previewRef.current = null;
        if (next && (next.x !== drag.origin.x || next.y !== drag.origin.y || next.w !== drag.origin.w || next.h !== drag.origin.h)) {
            persist(next);
        }
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>): void => {
        if (event.target !== event.currentTarget) {
            return;
        }
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onSelect(node.id);

            return;
        }
        if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            const siblings = findNode(document, parentId)?.children ?? [];
            const current = siblings.findIndex((child) => child.id === node.id);
            const target = current + (event.key === 'ArrowUp' ? -1 : 1);
            if (canEdit && !node.locked && target >= 0 && target < siblings.length) {
                onMove(node.id, parentId, target);
            }

            return;
        }
        if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            if (canEdit && !node.locked && !isRoot) {
                onDelete(node.id);
            }

            return;
        }
        const arrows = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'];
        if (!arrows.includes(event.key) || !canEdit || node.locked || stacked) {
            return;
        }
        event.preventDefault();
        const step = document.canvas.snapToGrid ? document.canvas.gridSize : 8;
        const delta = event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? -step : step;
        const next: Geometry = { ...geometry };
        if (event.shiftKey) {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                next.w = Math.max(40, geometry.w + delta);
            } else {
                next.h = Math.max(32, geometry.h + delta);
            }
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            next.x = geometry.x + delta;
        } else {
            next.y = geometry.y + delta;
        }
        persist(next);
    };

    const handleResizeKeyDown = (event: ReactKeyboardEvent<HTMLButtonElement>, handle: string): void => {
        const arrows = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'];
        if (!arrows.includes(event.key) || !canEdit || node.locked || stacked) {
            return;
        }
        event.preventDefault();
        const step = (document.canvas.snapToGrid ? document.canvas.gridSize : 8) * (event.shiftKey ? 4 : 1);
        const dx = event.key === 'ArrowLeft' ? -step : event.key === 'ArrowRight' ? step : 0;
        const dy = event.key === 'ArrowUp' ? -step : event.key === 'ArrowDown' ? step : 0;
        persist(resizeGeometry(geometry, handle, dx, dy));
    };

    const handleClasses = ['nw', 'ne', 'sw', 'se'];

    return (
        <div
            className={[
                'ed-canvas-node',
                stacked ? 'is-stacked' : '',
                isSelected ? 'is-selected' : '',
                node.visible ? '' : 'is-hidden',
                isHiddenHere ? 'is-hidden-here' : '',
                node.locked ? 'is-locked' : '',
                canContain(node) ? 'is-container' : '',
            ]
                .filter(Boolean)
                .join(' ')}
            style={stacked
                ? { minHeight: 0 }
                : { left: active.x, top: active.y, width: active.w, height: active.h }}
            data-node-type={node.type}
        >
            <div
                className="ed-canvas-node__surface"
                role="group"
                tabIndex={0}
                aria-label={`${node.name} — ${nodeTypeLabel(node.type)}${node.locked ? ', заблокирован' : ''}. ${stacked ? 'Потоковая раскладка' : 'Стрелки — переместить, Shift+стрелки — изменить размер'}, Alt+стрелки — порядок.`}
                onClick={() => onSelect(node.id)}
                onKeyDown={handleKeyDown}
            >
                <button
                    type="button"
                    className="ed-sr-only"
                    aria-pressed={isSelected}
                    onClick={(event) => {
                        event.stopPropagation();
                        onSelect(node.id);
                    }}
                >
                    {`Выбрать ${node.name}`}
                </button>
                <span className="ed-canvas-node__label">
                    {!stacked && canEdit && !node.locked ? (
                        <button
                            type="button"
                            className="ed-canvas-node__drag"
                            aria-label={`Переместить ${node.name} за ручку`}
                            title="Переместить блок"
                            onPointerDown={(event) => startDrag(event, 'move', '')}
                            onPointerMove={handleDragMove}
                            onPointerUp={endDrag}
                            onPointerCancel={endDrag}
                            onLostPointerCapture={endDrag}
                            onClick={(event) => event.stopPropagation()}
                        >
                            <Icon name="grip" />
                        </button>
                    ) : null}
                    {nodeTypeLabel(node.type)}
                    {isHiddenHere ? <span className="ed-canvas-node__hidden-tag">скрыт на {device}</span> : null}
                </span>
                <NodePreview node={node} device={device} canEdit={canEdit} onEditText={editText} compact renderState={imageState} />
            </div>
            {isSelected && canEdit && !node.locked && !stacked
                ? handleClasses.map((handle) => (
                      <button
                          key={handle}
                          type="button"
                          className={`ed-resize ed-resize--${handle}`}
                          aria-label={`Изменить размер ${node.name}: ${handle}. Стрелки — изменить, Shift+стрелки — крупнее.`}
                          onPointerDown={(event) => startDrag(event, 'resize', handle)}
                          onPointerMove={handleDragMove}
                          onPointerUp={endDrag}
                          onPointerCancel={endDrag}
                          onLostPointerCapture={endDrag}
                          onKeyDown={(event) => handleResizeKeyDown(event, handle)}
                      />
                  ))
                : null}
            {canContain(node) && node.children.length > 0 ? (
                <div className={stacked ? 'ed-canvas-node__children is-stacked' : 'ed-canvas-node__children'}>
                    {node.children.map((child, childIndex) => (
                        <CanvasNode
                            key={child.id}
                            node={child}
                            parentId={node.id}
                            index={childIndex}
                            document={document}
                            device={device}
                            zoom={zoom}
                            selectedId={selectedId}
                            canEdit={canEdit}
                            stacked={stacked}
                            imageState={imageState}
                            onSelect={onSelect}
                            onUpdateNode={onUpdateNode}
                            onDelete={onDelete}
                            onMove={onMove}
                        />
                    ))}
                </div>
            ) : null}
        </div>
    );
}

export function Canvas({
    document,
    selectedId,
    device,
    zoom,
    canEdit,
    onSelect,
    onUpdateNode,
    onDelete,
    onMove,
    onSetDevice,
    onSetZoom,
    onUpdateCanvas,
}: CanvasProps) {
    const root = rootNode(document);
    const [dragId, setDragId] = useState<string | null>(null);
    const [dropId, setDropId] = useState<string | null>(null);
    const width = deviceWidth(document, device);
    const factor = zoom / 100;
    const stacked = isStackedDevice(device);
    const canvasImageState: PreviewRenderState = { imageCount: 0 };
    const flowImageState: PreviewRenderState = { imageCount: 0 };
    const stageStyle: CSSProperties = stacked
        ? {
            width: `${width}px`,
            minHeight: `${document.canvas.minHeight}px`,
        }
        : {
            width: `${Math.round(width * factor)}px`,
            height: `${Math.round(document.canvas.minHeight * factor)}px`,
        };
    const innerStyle = {
        ...pageBackgroundStyle(document.background),
        width: `${width}px`,
        minHeight: `${document.canvas.minHeight}px`,
        ...(stacked ? {} : { transform: `scale(${factor})` }),
        ['--ed-grid-size' as string]: `${document.canvas.gridSize * (stacked ? 1 : factor)}px`,
    } as CSSProperties;

    const editText = (id: string, key: string, value: string): void => {
        if (!canEdit) {
            return;
        }
        const textKeys = key === 'content' || key === 'text' || key === 'title';
        onUpdateNode(id, {
            props: {
                [key]: value === '' ? undefined : value,
                ...(textKeys ? { html: undefined } : {}),
            },
            coalesceKey: `inline:${key}`,
            coalesceAt: Date.now(),
        });
    };

    const handleSectionKeyDown = (event: ReactKeyboardEvent<HTMLElement>, node: PageNode, index: number): void => {
        if (event.target !== event.currentTarget) {
            return;
        }
        if (!event.altKey || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
            return;
        }
        event.preventDefault();
        const target = index + (event.key === 'ArrowUp' ? -1 : 1);
        if (canEdit && !node.locked && target >= 0 && target < root.children.length) {
            onMove(node.id, root.id, target);
        }
    };

    const handleDragStart = (event: ReactDragEvent<HTMLElement>, node: PageNode): void => {
        if (!canEdit || node.locked) {
            event.preventDefault();

            return;
        }
        event.dataTransfer.setData('text/plain', node.id);
        event.dataTransfer.effectAllowed = 'move';
        setDragId(node.id);
    };

    const handleDrop = (event: ReactDragEvent<HTMLElement>, index: number): void => {
        event.preventDefault();
        event.stopPropagation();
        const draggedId = event.dataTransfer.getData('text/plain') || dragId;
        const target = root.children[index];
        setDragId(null);
        setDropId(null);
        if (!draggedId || (target && isDescendant(document, draggedId, target.id))) {
            return;
        }
        const draggedIndex = root.children.findIndex((child) => child.id === draggedId);
        const finalIndex = target
            ? (draggedIndex !== -1 && draggedIndex < index ? index - 1 : index)
            : root.children.length - (draggedIndex !== -1 ? 1 : 0);
        onMove(draggedId, root.id, finalIndex);
    };

    return (
        <div className="ed-canvas-shell">
            <CanvasBar document={document} device={device} zoom={zoom} canEdit={canEdit} onSetDevice={onSetDevice} onSetZoom={onSetZoom} onUpdateCanvas={onUpdateCanvas} />
            {document.mode === 'canvas' ? (
                <div className="ed-canvas-scroll">
                    <div className={stacked ? 'ed-stage is-stacked' : 'ed-stage'} style={stageStyle}>
                        <div className={[
                            'ed-stage__inner',
                            stacked ? 'is-stacked' : '',
                            document.canvas.snapToGrid && !stacked ? 'has-grid' : '',
                        ].filter(Boolean).join(' ')} style={innerStyle}>
                            <PageBackgroundLayers background={document.background} />
                            {root.children.map((node, index) => (
                                <CanvasNode
                                    key={node.id}
                                    node={node}
                                    parentId={root.id}
                                    index={index}
                                    document={document}
                                    device={device}
                                    zoom={zoom}
                                    selectedId={selectedId}
                                    canEdit={canEdit}
                                    stacked={stacked}
                                    imageState={canvasImageState}
                                    onSelect={onSelect}
                                    onUpdateNode={onUpdateNode}
                                    onDelete={onDelete}
                                    onMove={onMove}
                                />
                            ))}
                        </div>
                    </div>
                </div>
            ) : (
                <div className="ed-canvas-scroll ed-canvas-scroll--sections">
                    <div className="ed-sections-list" style={pageBackgroundStyle(document.background)}>
                        <PageBackgroundLayers background={document.background} />
                        {root.children.length === 0 ? (
                            <p className="ed-empty">Пока нет блоков. Добавьте первый блок через палитру выше.</p>
                        ) : (
                            root.children.map((node, index) => (
                                <section
                                    key={node.id}
                                    className={[
                                        'ed-section-card',
                                        selectedId === node.id ? 'is-selected' : '',
                                        node.visible ? '' : 'is-hidden',
                                        dropId === node.id ? 'is-drop' : '',
                                    ]
                                        .filter(Boolean)
                                        .join(' ')}
                                    aria-label={node.name}
                                    tabIndex={0}
                                    onFocus={() => onSelect(node.id)}
                                    onKeyDown={(event) => handleSectionKeyDown(event, node, index)}
                                    onDragOver={(event) => {
                                        if (dragId && dragId !== node.id) {
                                            event.preventDefault();
                                            event.stopPropagation();
                                            setDropId(node.id);
                                        }
                                    }}
                                    onDrop={(event) => handleDrop(event, index)}
                                >
                                    <div
                                        className="ed-section-card__head"
                                        draggable={canEdit && !node.locked}
                                        onDragStart={(event) => handleDragStart(event, node)}
                                        onDragEnd={() => {
                                            setDragId(null);
                                            setDropId(null);
                                        }}
                                    >
                                        <span className="ed-section-card__grip" aria-hidden="true">
                                            <Icon name="grip" />
                                        </span>
                                        <span className="ed-section-card__badge">{nodeTypeLabel(node.type)}</span>
                                        <h2 className="ed-section-card__name">{node.name}</h2>
                                        <span className="ed-section-card__count">{node.children.length} влож.</span>
                                    </div>
                                    <div className="ed-section-card__preview-wrap" draggable={false} onDragStart={(event) => event.stopPropagation()}>
                                        <NodePreview node={node} device={device} canEdit={canEdit} onEditText={editText} renderState={flowImageState} />
                                    </div>
                                    {node.children.length > 0 ? (
                                        <ul className="ed-section-card__children">
                                            {node.children.map((child) => (
                                                <li key={child.id}>
                                                    <button
                                                        type="button"
                                                        className={selectedId === child.id ? 'is-selected' : ''}
                                                        draggable={false}
                                                        onClick={() => onSelect(child.id)}
                                                    >
                                                        <span aria-hidden="true">↳</span> {child.name}
                                                        <span className="ed-section-card__child-type">{nodeTypeLabel(child.type)}</span>
                                                    </button>
                                                    <div className="ed-section-card__child-preview" draggable={false} onDragStart={(event) => event.stopPropagation()}>
                                                        <NodePreview node={child} device={device} canEdit={canEdit} onEditText={editText} compact renderState={flowImageState} />
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    ) : null}
                                </section>
                            ))
                        )}
                        {canEdit ? (
                            <div
                                className={dropId === END_DROP_ID ? 'ed-section-card__drop-zone is-drop' : 'ed-section-card__drop-zone'}
                                aria-hidden="true"
                                onDragOver={(event) => {
                                    if (dragId) {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        setDropId(END_DROP_ID);
                                    }
                                }}
                                onDragLeave={() => setDropId((current) => (current === END_DROP_ID ? null : current))}
                                onDrop={(event) => handleDrop(event, root.children.length)}
                            >
                                {dragId ? 'Перетащите сюда, чтобы поставить после всех блоков' : ''}
                            </div>
                        ) : null}
                    </div>
                </div>
            )}
        </div>
    );
}
