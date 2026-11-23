import {
    CONTAINER_TYPES,
    createEmptyDocument,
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

export interface NodePatch {
    props?: Record<string, unknown>;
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
}

export type EditorAction =
    | { type: 'SELECT'; id: string }
    | { type: 'UPDATE_NODE'; id: string; patch: NodePatch }
    | { type: 'INSERT_NODE'; parentId: string; node: PageNode; index?: number }
    | { type: 'DELETE_NODE'; id: string }
    | { type: 'MOVE_NODE'; id: string; parentId: string; index: number }
    | { type: 'TOGGLE_VISIBLE'; id: string }
    | { type: 'TOGGLE_LOCK'; id: string }
    | { type: 'RENAME'; id: string; name: string }
    | { type: 'SET_MODE'; mode: PageDocument['mode'] }
    | { type: 'SET_BACKGROUND'; patch: Partial<PageBackground> }
    | { type: 'SET_CANVAS'; patch: Partial<PageCanvas> }
    | { type: 'SET_SEO'; patch: Partial<PageSeo> }
    | { type: 'SET_DEVICE'; device: Device }
    | { type: 'SET_ZOOM'; zoom: number }
    | { type: 'LOAD_DOCUMENT'; document: PageDocument }
    | { type: 'MARK_SAVED' }
    | { type: 'UNDO' }
    | { type: 'REDO' };

const DANGEROUS_KEYS = ['__proto__', 'constructor', 'prototype'];
const HISTORY_LIMIT = 100;

function cleanValues<T>(values: Record<string, T | undefined> | undefined): Record<string, T> {
    const result: Record<string, T> = {};
    if (!values) {
        return result;
    }
    for (const [key, value] of Object.entries(values)) {
        if (value !== undefined && !DANGEROUS_KEYS.includes(key.toLowerCase())) {
            Object.defineProperty(result, key, { value, enumerable: true, writable: true, configurable: true });
        }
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
    };
}

function withDocument(state: EditorState, document: PageDocument, selectedId?: string): EditorState {
    if (document === state.document && (selectedId === undefined || selectedId === state.selectedId)) {
        return state;
    }

    return {
        ...state,
        document,
        selectedId: selectedId ?? state.selectedId,
        past: [...state.past.slice(-(HISTORY_LIMIT - 1)), state.document],
        future: [],
        dirty: true,
        revision: state.revision + 1,
    };
}

export function editorReducer(state: EditorState, action: EditorAction): EditorState {
    const document = state.document;

    switch (action.type) {
        case 'SELECT':
            return state.selectedId === action.id ? state : { ...state, selectedId: action.id };

        case 'UPDATE_NODE': {
            const nodes = updateInTree(document.nodes, action.id, (node) => ({
                ...node,
                props: action.patch.props ? { ...node.props, ...cleanValues(action.patch.props as Record<string, unknown | undefined>) } : node.props,
                styles: action.patch.styles ? { ...node.styles, ...cleanValues(action.patch.styles) } : node.styles,
                responsive: action.patch.responsive
                    ? {
                          ...node.responsive,
                          ...Object.fromEntries(
                              Object.entries(action.patch.responsive).map(([key, values]) => [key, { ...(node.responsive[key as Breakpoint] ?? {}), ...cleanValues(values) }]),
                          ),
                      }
                    : node.responsive,
            }));

            return withDocument(state, { ...document, nodes });
        }

        case 'INSERT_NODE': {
            const target = findNode(document, action.parentId);
            if (target === null || !canContain(target) || target.locked) {
                return state;
            }
            const nodes = insertIntoTree(document.nodes, action.parentId, action.index ?? target.children.length, action.node);

            return withDocument(state, { ...document, nodes }, action.node.id);
        }

        case 'DELETE_NODE': {
            const root = rootNode(document);
            if (action.id === root.id) {
                return state;
            }
            const parent = findParent(document, action.id);
            if (!parent || parent.locked) {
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
            const name = action.name.slice(0, 120);
            const nodes = updateInTree(document.nodes, action.id, (node) => ({ ...node, name }));

            return withDocument(state, { ...document, nodes });
        }

        case 'SET_MODE':
            return action.mode === document.mode ? state : withDocument(state, { ...document, mode: action.mode });

        case 'SET_BACKGROUND':
            return withDocument(state, { ...document, background: { ...document.background, ...cleanValues(action.patch as Record<string, string | number | boolean | null | undefined>) } as PageBackground });

        case 'SET_CANVAS':
            return withDocument(state, { ...document, canvas: { ...document.canvas, ...cleanValues(action.patch as Record<string, number | boolean | undefined>) } as PageCanvas });

        case 'SET_SEO':
            return withDocument(state, { ...document, seo: { ...document.seo, ...cleanValues(action.patch as Record<string, string | boolean | null | undefined>) } as PageSeo });

        case 'SET_DEVICE':
            return state.device === action.device ? state : { ...state, device: action.device };

        case 'SET_ZOOM':
            return state.zoom === action.zoom ? state : { ...state, zoom: action.zoom };

        case 'LOAD_DOCUMENT':
            return {
                ...createInitialState(action.document),
                selectedId: findNode(action.document, state.selectedId) ? state.selectedId : rootNode(action.document).id,
                device: state.device,
                zoom: state.zoom,
            };

        case 'MARK_SAVED':
            return state.dirty ? { ...state, dirty: false } : state;

        case 'UNDO': {
            if (state.past.length === 0) {
                return state;
            }
            const previous = state.past[state.past.length - 1];

            return {
                ...state,
                document: previous,
                past: state.past.slice(0, -1),
                future: [state.document, ...state.future].slice(0, HISTORY_LIMIT),
                dirty: true,
                revision: state.revision + 1,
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
                past: [...state.past.slice(-(HISTORY_LIMIT - 1)), state.document],
                future: state.future.slice(1),
                dirty: true,
                revision: state.revision + 1,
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

/** Desktop values are the fallback for breakpoints that have no override yet. */
export function geometryFor(node: PageNode, device: Device, index: number = 0): Geometry {
    const desktop = node.responsive.desktop ?? {};
    const override = node.responsive[device] ?? {};
    const read = (key: 'x' | 'y' | 'w' | 'h', fallback: number): number => {
        const value = override[key] ?? desktop[key];

        return numberValue(value, fallback);
    };

    return {
        x: read('x', 24 + (index % 2) * 300),
        y: read('y', 24 + index * 150),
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
