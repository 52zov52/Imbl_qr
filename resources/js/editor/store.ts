import {
    CONTAINER_TYPES,
    createEmptyDocument,
    MAX_DEPTH,
    MAX_LIST_ITEMS,
    MAX_NODES,
    MAX_VARIANTS,
    numberValue,
    type Breakpoint,
    type Device,
    type NodeType,
    type PageBackground,
    type PageCanvas,
    type PageDocument,
    type PageNode,
    type PageSeo,
    type ResponsiveValues,
    type StyleValue,
} from './types';

export interface CoalesceMeta {
    /** Consecutive edits of the same field become one history entry. */
    coalesceKey?: string;
    coalesceAt?: number;
}

export interface NodePatch extends CoalesceMeta {
    props?: Record<string, unknown | undefined>;
    styles?: Record<string, StyleValue | undefined>;
    responsive?: Partial<Record<Breakpoint, Record<string, StyleValue | undefined>>>;
}

export interface EditorState {
    document: PageDocument;
    selectedId: string;
    device: Device;
    zoom: number;
    past: PageDocument[];
    future: PageDocument[];
    dirty: boolean;
    revision: number;
    error: string | null;
    lastCoalesceKey: string | null;
    lastCoalesceAt: number;
}

export type EditorAction =
    | { type: 'SELECT'; id: string }
    | { type: 'UPDATE_NODE'; id: string; patch: NodePatch }
    | { type: 'INSERT_NODE'; parentId: string; node: PageNode; index?: number }
    | { type: 'DELETE_NODE'; id: string }
    | { type: 'MOVE_NODE'; id: string; parentId: string; index: number }
    | { type: 'TOGGLE_VISIBLE'; id: string }
    | { type: 'TOGGLE_LOCK'; id: string }
    | ({ type: 'RENAME'; id: string; name: string } & CoalesceMeta)
    | { type: 'SET_MODE'; mode: PageDocument['mode'] }
    | ({ type: 'SET_BACKGROUND'; patch: Partial<PageBackground> } & CoalesceMeta)
    | ({ type: 'SET_CANVAS'; patch: Partial<PageCanvas> } & CoalesceMeta)
    | ({ type: 'SET_SEO'; patch: Partial<PageSeo> } & CoalesceMeta)
    | { type: 'SET_DEVICE'; device: Device }
    | { type: 'SET_ZOOM'; zoom: number }
    | { type: 'LOAD_DOCUMENT'; document: PageDocument }
    | { type: 'SYNC_DOCUMENT'; document: PageDocument; expectedRevision?: number }
    | { type: 'MARK_SAVED' }
    | { type: 'DISMISS_ERROR' }
    | { type: 'UNDO' }
    | { type: 'REDO' };

const DANGEROUS_KEYS = ['__proto__', 'constructor', 'prototype'];
const HISTORY_LIMIT = 100;
const COALESCE_WINDOW_MS = 900;
const LIST_PROP_KEYS = ['items', 'slides', 'files'];

function withError(state: EditorState, message: string): EditorState {
    return { ...state, error: message };
}

/** Merges a patch, but removes keys whose value is undefined or null. */
function applyValues<T extends StyleValue | unknown>(
    target: Record<string, T>,
    patch: Record<string, T | undefined | null> | undefined,
): Record<string, T> {
    if (!patch) {
        return target;
    }
    const result: Record<string, T> = { ...target };
    for (const [key, value] of Object.entries(patch)) {
        if (DANGEROUS_KEYS.includes(key.toLowerCase())) {
            continue;
        }
        if (value === undefined || value === null) {
            delete result[key];
            continue;
        }
        Object.defineProperty(result, key, { value, enumerable: true, writable: true, configurable: true });
    }

    return result;
}

export function findNode(document: PageDocument, id: string): PageNode | null {
    const walk = (nodes: PageNode[]): PageNode | null => {
        for (const node of nodes) {
            if (node.id === id) {
                return node;
            }
            const found = walk(node.children);
            if (found) {
                return found;
            }
        }

        return null;
    };

    return walk(document.nodes);
}

export function findParent(document: PageDocument, id: string): PageNode | null {
    const walk = (nodes: PageNode[], parent: PageNode | null): PageNode | null => {
        for (const node of nodes) {
            if (node.id === id) {
                return parent;
            }
            const found = walk(node.children, node);
            if (found) {
                return found;
            }
        }

        return null;
    };

    return walk(document.nodes, null);
}

export function isDescendant(document: PageDocument, ancestorId: string, candidateId: string): boolean {
    const ancestor = findNode(document, ancestorId);
    if (!ancestor) {
        return false;
    }
    const walk = (node: PageNode): boolean => {
        if (node.id === candidateId) {
            return true;
        }

        return node.children.some(walk);
    };

    return walk(ancestor);
}

/** Zero-based depth of a node; returns -1 when the id is absent. */
export function nodeDepth(document: PageDocument, id: string): number {
    const walk = (nodes: PageNode[], depth: number): number => {
        for (const node of nodes) {
            if (node.id === id) {
                return depth;
            }
            const found = walk(node.children, depth + 1);
            if (found >= 0) {
                return found;
            }
        }

        return -1;
    };

    return walk(document.nodes, 0);
}

/** Number of levels in a subtree; a leaf has height 1. */
export function subtreeHeight(node: PageNode): number {
    if (node.children.length === 0) {
        return 1;
    }

    return 1 + Math.max(...node.children.map(subtreeHeight));
}

export function allNodes(document: PageDocument): PageNode[] {
    const result: PageNode[] = [];
    const walk = (nodes: PageNode[]): void => {
        for (const node of nodes) {
            result.push(node);
            walk(node.children);
        }
    };
    walk(document.nodes);

    return result;
}

export function rootNode(document: PageDocument): PageNode {
    return document.nodes[0] ?? createEmptyDocument().nodes[0];
}

export function canContain(node: PageNode | null): boolean {
    return node !== null && CONTAINER_TYPES.includes(node.type);
}

/** Blocks saves before the server silently truncates the document. */
export function validateDocument(document: PageDocument): string | null {
    const nodes = allNodes(document);
    if (nodes.length > MAX_NODES) {
        return `Документ содержит ${nodes.length} блоков (максимум ${MAX_NODES}). Удалите лишние блоки перед сохранением.`;
    }
    const variantCounts = (record: Record<string, unknown>): number[] => ['variants', 'imageVariants']
        .map((key) => {
            const value = record[key];

            return value !== null && typeof value === 'object' && !Array.isArray(value) ? Object.keys(value).length : 0;
        });
    for (const node of nodes) {
        for (const key of LIST_PROP_KEYS) {
            const value = node.props[key];
            if (Array.isArray(value) && value.length > MAX_LIST_ITEMS) {
                return `В блоке «${node.name}» больше ${MAX_LIST_ITEMS} элементов. Сократите список перед сохранением.`;
            }
            if (Array.isArray(value)) {
                for (const item of value) {
                    if (item === null || typeof item !== 'object' || Array.isArray(item)) {
                        continue;
                    }
                    if (variantCounts(item as Record<string, unknown>).some((count) => count > MAX_VARIANTS)) {
                        return `В блоке «${node.name}» больше ${MAX_VARIANTS} вариантов изображения. Удалите лишние перед сохранением.`;
                    }
                }
            }
        }
        if (variantCounts(node.props).some((count) => count > MAX_VARIANTS)) {
            return `В блоке «${node.name}» больше ${MAX_VARIANTS} вариантов изображения. Удалите лишние перед сохранением.`;
        }
    }
    const walkDepth = (items: PageNode[], depth: number): boolean => {
        return items.some((node) => depth > MAX_DEPTH || walkDepth(node.children, depth + 1));
    };
    if (walkDepth(document.nodes, 0)) {
        return `Документ содержит вложенность глубже ${MAX_DEPTH} уровней. Уменьшите глубину перед сохранением.`;
    }

    return null;
}

function updateInTree(nodes: PageNode[], id: string, updater: (node: PageNode) => PageNode): PageNode[] {
    let changed = false;
    const next = nodes.map((node) => {
        if (node.id === id) {
            changed = true;

            return updater(node);
        }
        if (node.children.length === 0) {
            return node;
        }
        const children = updateInTree(node.children, id, updater);
        if (children !== node.children) {
            changed = true;

            return { ...node, children };
        }

        return node;
    });

    return changed ? next : nodes;
}

function removeFromTree(nodes: PageNode[], id: string): { nodes: PageNode[]; removed: PageNode | null } {
    let removed: PageNode | null = null;
    let changed = false;
    const next: PageNode[] = [];

    for (const node of nodes) {
        if (node.id === id) {
            removed = node;
            changed = true;
            continue;
        }
        if (node.children.length > 0) {
            const result = removeFromTree(node.children, id);
            if (result.removed) {
                removed = result.removed;
                changed = true;
                next.push({ ...node, children: result.nodes });
                continue;
            }
        }
        next.push(node);
    }

    return { nodes: changed ? next : nodes, removed };
}

function insertIntoTree(nodes: PageNode[], parentId: string, index: number, node: PageNode): PageNode[] {
    let changed = false;
    const next = nodes.map((candidate) => {
        if (candidate.id === parentId) {
            changed = true;
            const children = [...candidate.children];
            children.splice(Math.max(0, Math.min(index, children.length)), 0, node);

            return { ...candidate, children };
        }
        if (candidate.children.length === 0) {
            return candidate;
        }
        const children = insertIntoTree(candidate.children, parentId, index, node);
        if (children !== candidate.children) {
            changed = true;

            return { ...candidate, children };
        }

        return candidate;
    });

    return changed ? next : nodes;
}

export function createInitialState(document: PageDocument): EditorState {
    return {
        document,
        selectedId: document.nodes[0]?.id ?? 'root',
        device: 'desktop',
        zoom: 100,
        past: [],
        future: [],
        dirty: false,
        revision: 0,
        error: null,
        lastCoalesceKey: null,
        lastCoalesceAt: 0,
    };
}

function coalesceFor(meta: CoalesceMeta): { key: string; at: number } | undefined {
    return meta.coalesceKey !== undefined
        ? { key: meta.coalesceKey, at: meta.coalesceAt ?? 0 }
        : undefined;
}

/** History metadata is never part of the saved document. */
function stripCoalesceMeta<T extends object>(patch: T | undefined): T | undefined {
    if (!patch) {
        return patch;
    }
    const clean = { ...patch } as T & Record<string, unknown>;
    delete clean.coalesceKey;
    delete clean.coalesceAt;

    return clean;
}

function withDocument(
    state: EditorState,
    document: PageDocument,
    selectedId?: string,
    coalesce?: { key: string; at: number },
): EditorState {
    const canCoalesce = coalesce !== undefined
        && state.lastCoalesceKey === coalesce.key
        && coalesce.at - state.lastCoalesceAt < COALESCE_WINDOW_MS
        && state.past.length > 0;

    return {
        ...state,
        document,
        selectedId: selectedId ?? state.selectedId,
        past: canCoalesce ? state.past : [...state.past.slice(-(HISTORY_LIMIT - 1)), state.document],
        future: [],
        dirty: true,
        revision: state.revision + 1,
        error: null,
        lastCoalesceKey: coalesce?.key ?? null,
        lastCoalesceAt: coalesce?.at ?? 0,
    };
}

export function editorReducer(state: EditorState, action: EditorAction): EditorState {
    const document = state.document;

    switch (action.type) {
        case 'SELECT':
            return state.selectedId === action.id || findNode(document, action.id) === null
                ? state
                : { ...state, selectedId: action.id, lastCoalesceKey: null, lastCoalesceAt: 0 };

        case 'UPDATE_NODE': {
            const target = findNode(document, action.id);
            if (!target || target.locked) {
                return state;
            }
            const cleanProps = stripCoalesceMeta(action.patch.props);
            const cleanStyles = stripCoalesceMeta(action.patch.styles);
            for (const key of LIST_PROP_KEYS) {
                const value = cleanProps?.[key];
                if (Array.isArray(value) && value.length > MAX_LIST_ITEMS) {
                    return withError(state, `Можно добавить не более ${MAX_LIST_ITEMS} элементов в список.`);
                }
            }
            const nodes = updateInTree(document.nodes, action.id, (node) => {
                const responsive = { ...node.responsive };
                if (action.patch.responsive) {
                    for (const [breakpoint, values] of Object.entries(action.patch.responsive)) {
                        responsive[breakpoint as Breakpoint] = applyValues(responsive[breakpoint as Breakpoint] ?? {}, stripCoalesceMeta(values));
                    }
                }

                return {
                    ...node,
                    props: applyValues(node.props, cleanProps),
                    styles: applyValues(node.styles, cleanStyles),
                    responsive,
                };
            });
            const coalesce = action.patch.coalesceKey !== undefined
                ? { key: `${action.id}:${action.patch.coalesceKey}`, at: action.patch.coalesceAt ?? 0 }
                : undefined;

            return withDocument(state, { ...document, nodes }, undefined, coalesce);
        }

        case 'INSERT_NODE': {
            const target = findNode(document, action.parentId);
            if (target === null || !canContain(target) || target.locked) {
                return state;
            }
            if (allNodes(document).length >= MAX_NODES) {
                return withError(state, `Достигнут лимит в ${MAX_NODES} блоков. Удалите блоки перед добавлением новых.`);
            }
            if (nodeDepth(document, target.id) + subtreeHeight(action.node) > MAX_DEPTH) {
                return withError(state, `Нельзя добавить блок глубже ${MAX_DEPTH} уровней.`);
            }
            const index = action.index ?? target.children.length;
            let node = action.node;
            if (action.parentId !== rootNode(document).id && node.responsive.desktop.x === undefined && node.responsive.desktop.y === undefined) {
                node = {
                    ...node,
                    responsive: {
                        ...node.responsive,
                        desktop: {
                            ...node.responsive.desktop,
                            x: 16 + (index % 2) * 280,
                            y: 16 + index * 120,
                        },
                    },
                };
            }
            const nodes = insertIntoTree(document.nodes, action.parentId, index, node);

            return withDocument(state, { ...document, nodes }, node.id);
        }

        case 'DELETE_NODE': {
            const root = rootNode(document);
            if (action.id === root.id) {
                return state;
            }
            const node = findNode(document, action.id);
            const parent = findParent(document, action.id);
            if (!node || node.locked || !parent || parent.locked) {
                return state;
            }
            const { nodes, removed } = removeFromTree(document.nodes, action.id);
            if (!removed) {
                return state;
            }
            const fallback = isDescendant({ ...document, nodes: [removed] }, removed.id, state.selectedId) ? parent.id : state.selectedId;

            return withDocument(state, { ...document, nodes }, fallback);
        }

        case 'MOVE_NODE': {
            const root = rootNode(document);
            if (action.id === root.id || isDescendant(document, action.id, action.parentId)) {
                return state;
            }
            const moving = findNode(document, action.id);
            const target = findNode(document, action.parentId);
            if (!moving || moving.locked || target === null || !canContain(target) || target.locked) {
                return state;
            }
            if (nodeDepth(document, target.id) + subtreeHeight(moving) > MAX_DEPTH) {
                return withError(state, `Нельзя переместить блок глубже ${MAX_DEPTH} уровней.`);
            }
            // action.index is the node's final position among the target's
            // children after removal from its current parent.
            const oldParent = findParent(document, action.id);
            const lastIndex = target.children.length - (oldParent?.id === target.id ? 1 : 0);
            const index = Math.max(0, Math.min(action.index, lastIndex));
            const { nodes, removed } = removeFromTree(document.nodes, action.id);
            if (!removed) {
                return state;
            }

            return withDocument(state, { ...document, nodes: insertIntoTree(nodes, action.parentId, index, removed) });
        }

        case 'TOGGLE_VISIBLE': {
            const root = rootNode(document);
            const target = findNode(document, action.id);
            if (!target || target.id === root.id || target.locked) {
                return state;
            }
            const nodes = updateInTree(document.nodes, action.id, (node) => ({ ...node, visible: !node.visible }));

            return withDocument(state, { ...document, nodes });
        }

        case 'TOGGLE_LOCK': {
            if (action.id === rootNode(document).id) {
                return state;
            }
            const nodes = updateInTree(document.nodes, action.id, (node) => ({ ...node, locked: !node.locked }));

            return withDocument(state, { ...document, nodes });
        }

        case 'RENAME': {
            const target = findNode(document, action.id);
            if (!target || target.locked || target.name === action.name.trim()) {
                return state;
            }
            const name = action.name.trim().slice(0, 120);
            const nodes = updateInTree(document.nodes, action.id, (node) => ({ ...node, name }));
            const coalesce = action.coalesceKey !== undefined
                ? { key: `${action.id}:${action.coalesceKey}`, at: action.coalesceAt ?? 0 }
                : undefined;

            return withDocument(state, { ...document, nodes }, undefined, coalesce);
        }

        case 'SET_MODE':
            return action.mode === document.mode ? state : withDocument(state, { ...document, mode: action.mode });

        case 'SET_BACKGROUND':
            return withDocument(
                state,
                { ...document, background: { ...document.background, ...stripCoalesceMeta(action.patch) } as PageBackground },
                undefined,
                coalesceFor(action),
            );

        case 'SET_CANVAS':
            return withDocument(
                state,
                { ...document, canvas: { ...document.canvas, ...stripCoalesceMeta(action.patch) } as PageCanvas },
                undefined,
                coalesceFor(action),
            );

        case 'SET_SEO':
            return withDocument(
                state,
                { ...document, seo: { ...document.seo, ...stripCoalesceMeta(action.patch) } as PageSeo },
                undefined,
                coalesceFor(action),
            );

        case 'SET_DEVICE':
            return state.device === action.device ? state : { ...state, device: action.device, lastCoalesceKey: null };

        case 'SET_ZOOM':
            return state.zoom === action.zoom ? state : { ...state, zoom: action.zoom };

        case 'LOAD_DOCUMENT':
            return {
                ...createInitialState(action.document),
                selectedId: findNode(action.document, state.selectedId) ? state.selectedId : rootNode(action.document).id,
                device: state.device,
                zoom: state.zoom,
            };

        case 'SYNC_DOCUMENT':
            if (action.expectedRevision !== undefined && state.revision !== action.expectedRevision) {
                return state;
            }

            return {
                ...state,
                document: action.document,
                selectedId: findNode(action.document, state.selectedId) ? state.selectedId : rootNode(action.document).id,
                dirty: false,
                error: null,
                past: [],
                future: [],
                lastCoalesceKey: null,
                lastCoalesceAt: 0,
            };

        case 'MARK_SAVED':
            return state.dirty ? { ...state, dirty: false } : state;

        case 'DISMISS_ERROR':
            return state.error === null ? state : { ...state, error: null };

        case 'UNDO': {
            if (state.past.length === 0) {
                return state;
            }
            const previous = state.past[state.past.length - 1];

            return {
                ...state,
                document: previous,
                selectedId: findNode(previous, state.selectedId) ? state.selectedId : rootNode(previous).id,
                past: state.past.slice(0, -1),
                future: [state.document, ...state.future].slice(0, HISTORY_LIMIT),
                dirty: true,
                revision: state.revision + 1,
                lastCoalesceKey: null,
                lastCoalesceAt: 0,
            };
        }

        case 'REDO': {
            if (state.future.length === 0) {
                return state;
            }
            const next = state.future[0];

            return {
                ...state,
                document: next,
                selectedId: findNode(next, state.selectedId) ? state.selectedId : rootNode(next).id,
                past: [...state.past.slice(-(HISTORY_LIMIT - 1)), state.document],
                future: state.future.slice(1),
                dirty: true,
                revision: state.revision + 1,
                lastCoalesceKey: null,
                lastCoalesceAt: 0,
            };
        }

        default:
            return state;
    }
}

export interface Geometry {
    x: number;
    y: number;
    w: number;
    h: number;
}

export function isStackedDevice(device: Device): boolean {
    return device !== 'desktop';
}

/** Only desktop uses absolute coordinates; smaller breakpoints flow like the public renderer. */
export function geometryFor(node: PageNode, device: Device, index: number = 0): Geometry {
    const values = node.responsive[device] ?? {};
    const desktop = device === 'desktop';
    const read = (key: 'x' | 'y' | 'w' | 'h', fallback: number): number => numberValue(values[key], fallback);

    return {
        x: read('x', desktop ? 24 + (index % 2) * 300 : 0),
        y: read('y', desktop ? 24 + index * 150 : 0),
        w: Math.max(40, read('w', 280)),
        h: Math.max(32, read('h', 120)),
    };
}

export function deviceWidth(document: PageDocument, device: Device): number {
    if (device === 'tablet') {
        return Math.min(768, document.canvas.width);
    }
    if (device === 'mobile') {
        return Math.min(390, document.canvas.width);
    }

    return document.canvas.width;
}

export function applySnap(value: number, gridSize: number, snap: boolean): number {
    if (!snap || gridSize <= 0) {
        return Math.round(value);
    }

    return Math.round(value / gridSize) * gridSize;
}

export function isResponsiveKey(key: string): key is keyof ResponsiveValues {
    return ['x', 'y', 'w', 'h', 'hidden', 'fontSize', 'textAlign', 'padding', 'width', 'height'].includes(key);
}

export function nodeTypeLabel(type: NodeType): string {
    const labels: Record<NodeType, string> = {
        root: 'Страница',
        section: 'Секция',
        column: 'Колонка',
        heading: 'Заголовок',
        text: 'Текст',
        quote: 'Цитата',
        list: 'Список',
        callout: 'Выноска',
        image: 'Изображение',
        gallery: 'Галерея',
        slider: 'Слайдер',
        video: 'Видео',
        audio: 'Аудио',
        document: 'Документ',
        button: 'Кнопка',
        card: 'Карточка',
        accordion: 'Аккордеон',
        divider: 'Разделитель',
        icon: 'Иконка',
        spacer: 'Отступ',
        map: 'Карта',
        embed: 'Встраиваемый контент',
        group: 'Группа',
    };

    return labels[type] ?? type;
}
