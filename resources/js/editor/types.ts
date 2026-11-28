export type NodeType =
    | 'root'
    | 'section'
    | 'column'
    | 'heading'
    | 'text'
    | 'quote'
    | 'list'
    | 'callout'
    | 'image'
    | 'gallery'
    | 'slider'
    | 'video'
    | 'audio'
    | 'document'
    | 'button'
    | 'card'
    | 'accordion'
    | 'divider'
    | 'icon'
    | 'spacer'
    | 'map'
    | 'embed'
    | 'group';

export type StyleValue = string | number | boolean;
export type Breakpoint = 'desktop' | 'tablet' | 'mobile';
export type Device = Breakpoint;

export type ResponsiveKey =
    | 'x'
    | 'y'
    | 'w'
    | 'h'
    | 'hidden'
    | 'fontSize'
    | 'textAlign'
    | 'padding'
    | 'width'
    | 'height';

export type ResponsiveValues = Partial<Record<ResponsiveKey, StyleValue>>;

export interface PageNode {
    id: string;
    type: NodeType;
    name: string;
    visible: boolean;
    locked: boolean;
    styles: Record<string, StyleValue>;
    props: Record<string, unknown>;
    responsive: Record<Breakpoint, ResponsiveValues>;
    children: PageNode[];
}

export interface PageBackground {
    type: 'color' | 'gradient' | 'image' | 'pattern';
    color: string;
    gradientFrom: string;
    gradientTo: string;
    angle: number;
    imageUrl: string | null;
    overlayColor: string;
    overlayOpacity: number;
    blur: number;
}

export interface PageCanvas {
    width: number;
    minHeight: number;
    gridSize: number;
    snapToGrid: boolean;
}

export interface PageSeo {
    title: string;
    description: string;
    ogImage: string | null;
    noindex: boolean;
}

export interface PageDocument {
    version: number;
    mode: 'sections' | 'canvas';
    title: string;
    background: PageBackground;
    canvas: PageCanvas;
    seo: PageSeo;
    nodes: PageNode[];
}

export interface MediaAsset {
    id: string | number;
    name: string;
    kind: string;
    status: string;
    url: string;
    thumbnailUrl: string | null;
    width: number | null;
    height: number | null;
    sizeBytes: number | null;
    mimeType?: string | null;
    posterUrl?: string | null;
    srcset?: string;
    variants?: Record<string, string>;
}

export interface MediaPagination {
    currentPage: number;
    lastPage: number;
    total: number;
}

/** A single media choice, expanded into every prop the renderer understands. */
export interface MediaSelection {
    url: string;
    name?: string;
    kind?: string;
    poster?: string | null;
    width?: number | null;
    height?: number | null;
    variants?: Record<string, string>;
    srcset?: string;
    mimeType?: string | null;
}

export type SaveState = 'saved' | 'saving' | 'unsaved' | 'error';

export interface Toast {
    kind: 'success' | 'error' | 'info';
    message: string;
}

export interface MountConfig {
    element: HTMLElement;
    pageId: string;
    publicUrl: string;
    previewUrl: string;
    csrf: string;
    autosaveSeconds: number;
    mediaLimits: { imageBytes: number; videoBytes: number };
    versionNumber: number | null;
    publishedAt: string | null;
    document: PageDocument;
}

export const CONTAINER_TYPES: NodeType[] = ['root', 'section', 'column', 'group', 'card'];

export const BLOCK_GROUPS: Array<{ id: string; label: string; types: NodeType[] }> = [
    { id: 'basic', label: 'Базовые', types: ['heading', 'text', 'quote', 'list', 'callout', 'icon', 'button'] },
    { id: 'media', label: 'Медиа', types: ['image', 'gallery', 'slider', 'video', 'audio', 'document'] },
    { id: 'layout', label: 'Композиция', types: ['section', 'column', 'group', 'card', 'accordion', 'divider', 'spacer'] },
    { id: 'advanced', label: 'Дополнительно', types: ['map', 'embed'] },
];

export const DEVICE_LABELS: Record<Device, string> = {
    desktop: 'Компьютер',
    tablet: 'Планшет',
    mobile: 'Телефон',
};

export const MAX_NODES = 500;
export const MAX_LIST_ITEMS = 100;
/** Mirrors App\Support\PageDocument::MAX_VARIANTS. */
export const MAX_VARIANTS = 20;
/** Mirrors App\Support\PageDocument::MAX_DEPTH (root is depth 0). */
export const MAX_DEPTH = 12;
/** Mirrors the variant-key normalization in App\Support\PageDocument. */
export const VARIANT_KEY_PATTERN = /^(?:[a-z0-9_]{1,20}|\d+(?:\.\d+)?x)$/;

export function isValidVariantKey(value: string): boolean {
    return VARIANT_KEY_PATTERN.test(value);
}

/** Mirrors App\Support\SafeUrl::sanitize(). */
export function safeUrl(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    const candidate = value.trim();
    if (candidate === '' || candidate.length > 2048 || /[\u0000-\u001f\\]/.test(candidate)) {
        return null;
    }

    if (candidate.startsWith('//')) {
        return null;
    }

    if (candidate.startsWith('/') && !candidate.startsWith('/\\')) {
        return candidate;
    }

    const schemeMatch = /^([a-z][a-z0-9+.-]*):/i.exec(candidate);
    if (schemeMatch === null) {
        return null;
    }

    const scheme = schemeMatch[1].toLowerCase();
    if (scheme === 'mailto' || scheme === 'tel') {
        return candidate.replace(/[^\w+@.\-?=&#()\s:]/gu, '');
    }

    if (scheme !== 'http' && scheme !== 'https') {
        return null;
    }

    let parsed: URL;
    try {
        parsed = new URL(candidate);
    } catch {
        return null;
    }

    const host = parsed.hostname.toLowerCase();
    if (host === '' || /\s/.test(host) || isIpAddress(host) || host.endsWith('.local') || host.endsWith('.internal')) {
        return null;
    }

    return candidate;
}

function isIpAddress(host: string): boolean {
    if (/^\d{1,3}(?:\.\d{1,3}){3}$/.test(host)) {
        return host.split('.').every((part) => Number(part) <= 255);
    }

    return host.includes(':');
}

/** Backend-normalized colors are trusted here as far as a strict pattern allows. */
export function safeColor(value: unknown, fallback: string = 'transparent'): string {
    if (typeof value !== 'string') {
        return fallback;
    }

    const candidate = value.trim();
    if (/^#(?:[0-9a-fA-F]{3,8})$/.test(candidate)) {
        return candidate;
    }
    if (/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/.test(candidate)) {
        return candidate;
    }
    if (['white', 'black', 'transparent', 'currentcolor', 'inherit'].includes(candidate.toLowerCase())) {
        return candidate.toLowerCase();
    }

    return fallback;
}

/** Rich text is never injected into the editor DOM; this only makes a preview label. */
export function plainText(value: unknown, limit: number = 180): string {
    if (typeof value !== 'string') {
        return '';
    }

    return value
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#39;/g, "'")
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, limit);
}

export function makeId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return `el-${crypto.randomUUID().replace(/-/g, '').slice(0, 16)}`;
    }

    return `el-${Date.now().toString(36)}${Math.random().toString(36).slice(2, 10)}`;
}

export function numberValue(value: unknown, fallback: number): number {
    if (typeof value === 'number' && Number.isFinite(value)) {
        return value;
    }
    if (typeof value === 'string' && value.trim() !== '' && Number.isFinite(Number(value))) {
        return Number(value);
    }

    return fallback;
}

const NODE_DEFAULTS: Partial<Record<NodeType, { name: string; props?: Record<string, unknown>; styles?: Record<string, StyleValue> }>> = {
    root: { name: 'Страница' },
    section: { name: 'Секция', props: { title: 'Новая секция' }, styles: { display: 'flex', flexDirection: 'column', gap: 16, padding: 48 } },
    column: { name: 'Колонка', styles: { display: 'flex', flexDirection: 'column', gap: 12, flexGrow: 1 } },
    group: { name: 'Группа', styles: { display: 'flex', flexDirection: 'column', gap: 8 } },
    heading: { name: 'Заголовок', props: { content: 'Заголовок', level: 2 }, styles: { fontSize: 32, fontWeight: '700', color: '#102A43' } },
    text: { name: 'Текст', props: { content: 'Текстовый блок' }, styles: { fontSize: 16, lineHeight: 1.6 } },
    quote: { name: 'Цитата', props: { content: 'Цитата', cite: '' }, styles: { fontSize: 18, fontStyle: 'italic', padding: 16 } },
    list: { name: 'Список', props: { items: [{ text: 'Первый пункт' }, { text: 'Второй пункт' }], ordered: false } },
    callout: {
        name: 'Выноска',
        props: { title: 'Важно', content: 'Важная информация', tone: 'info' },
        styles: { padding: 16, borderRadius: 8, backgroundColor: '#FAF3E7', borderWidth: 1, borderColor: '#7A2020' },
    },
    image: { name: 'Изображение', props: { src: '', alt: '', caption: '', fit: 'cover', radius: 0, loading: 'lazy', variants: {}, imageVariants: {} }, styles: { objectFit: 'cover' } },
    gallery: { name: 'Галерея', props: { items: [{ src: '', alt: '', caption: '' }], columns: 2, caption: '' }, styles: { display: 'grid', gridColumns: 2, gap: 12 } },
    slider: { name: 'Слайдер', props: { slides: [{ src: '', alt: '', caption: '' }], caption: '' } },
    video: { name: 'Видео', props: { src: '', poster: '', caption: '', provider: 'local', title: 'Видео', mimeType: '', variants: {} } },
    audio: { name: 'Аудио', props: { src: '', caption: '', controls: true } },
    document: { name: 'Документ', props: { src: '', label: 'Скачать документ', files: [], caption: '' } },
    button: { name: 'Кнопка', props: { label: 'Подробнее', href: '', variant: 'primary', targetBlank: false, icon: '' } },
    card: { name: 'Карточка', props: { title: 'Карточка', subtitle: '', content: 'Краткое описание', href: '', icon: '' }, styles: { padding: 20, borderRadius: 10, boxShadow: true } },
    accordion: { name: 'Аккордеон', props: { items: [{ title: 'Вопрос', content: 'Ответ' }], title: '' } },
    divider: { name: 'Разделитель', props: { orientation: 'horizontal', label: '' }, styles: { borderWidth: 1, borderColor: '#D8E2F0', margin: 16 } },
    icon: { name: 'Иконка', props: { name: 'star', size: 24, color: '#7A2020', label: 'Иконка' } },
    spacer: { name: 'Отступ', props: { height: 32 }, styles: { height: 32 } },
    map: { name: 'Карта', props: { address: '', src: '', title: 'Карта проезда' } },
    embed: { name: 'Встраиваемый контент', props: { src: '', title: 'Встроенный контент', aspect: '16 / 9' } },
};

export function createNode(type: NodeType): PageNode {
    const preset = NODE_DEFAULTS[type] ?? { name: type };
    const responsive: Record<Breakpoint, ResponsiveValues> = { desktop: {}, tablet: {}, mobile: {} };

    return {
        id: makeId(),
        type,
        name: preset.name,
        visible: true,
        locked: false,
        styles: { ...(preset.styles ?? {}) },
        props: { ...(preset.props ?? {}) },
        responsive,
        children: [],
    };
}

export function createEmptyDocument(): PageDocument {
    const root = createNode('root');
    root.name = 'Страница';

    return {
        version: 1,
        mode: 'sections',
        title: 'Новая страница',
        background: {
            type: 'color',
            color: '#FAF3E7',
            gradientFrom: '#7A2020',
            gradientTo: '#3A1C18',
            angle: 135,
            imageUrl: null,
            overlayColor: '#3A1C18',
            overlayOpacity: 0.15,
            blur: 0,
        },
        canvas: { width: 1200, minHeight: 1600, gridSize: 16, snapToGrid: false },
        seo: { title: 'Новая страница', description: '', ogImage: null, noindex: false },
        nodes: [root],
    };
}
