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
    document: PageDocument;
}

export const CONTAINER_TYPES: NodeType[] = ['root', 'section', 'column', 'group', 'card'];

export const BLOCK_GROUPS: Array<{ label: string; types: NodeType[] }> = [
    { label: 'Basic', types: ['heading', 'text', 'quote', 'list', 'callout', 'icon', 'button'] },
    { label: 'Media', types: ['image', 'gallery', 'slider', 'video', 'audio', 'document'] },
    { label: 'Layout', types: ['section', 'column', 'group', 'card', 'accordion', 'divider', 'spacer'] },
    { label: 'Advanced', types: ['map', 'embed'] },
];

const NAMED_COLORS = ['white', 'black', 'transparent', 'currentcolor', 'inherit'];

/** Accepts only http(s), protocol-relative and relative URLs. */
export function safeUrl(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    const candidate = value.trim();
    if (candidate === '' || /[\u0000-\u001f\\]/.test(candidate)) {
        return null;
    }

    if (/^[a-z][a-z0-9+.-]*:/i.test(candidate)) {
        try {
            const parsed = new URL(candidate);
            if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
                return candidate;
            }
        } catch {
            return null;
        }

        return null;
    }

    if (candidate.startsWith('//')) {
        try {
            new URL(`https:${candidate}`);

            return candidate;
        } catch {
            return null;
        }
    }

    return /^(\/|\.\/|\.\.\/|[^/?#]+(?:[/?#]|$))/.test(candidate) ? candidate : null;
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
    if (NAMED_COLORS.includes(candidate.toLowerCase())) {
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
    section: { name: 'Секция', styles: { display: 'flex', flexDirection: 'column', gap: 16, padding: 48 } },
    column: { name: 'Колонка', styles: { display: 'flex', flexDirection: 'column', gap: 12, flexGrow: 1 } },
    group: { name: 'Группа', styles: { display: 'flex', flexDirection: 'column', gap: 8 } },
    heading: { name: 'Заголовок', props: { content: 'Заголовок' }, styles: { fontSize: 32, fontWeight: '700', color: '#102A43' } },
    text: { name: 'Текст', props: { content: 'Текстовый блок' }, styles: { fontSize: 16, lineHeight: 1.6 } },
    quote: { name: 'Цитата', props: { content: 'Цитата' }, styles: { fontSize: 18, fontStyle: 'italic', padding: 16 } },
    list: { name: 'Список', props: { items: [{ text: 'Первый пункт' }, { text: 'Второй пункт' }] } },
    callout: {
        name: 'Выноска',
        props: { content: 'Важная информация' },
        styles: { padding: 16, borderRadius: 8, backgroundColor: '#F2F7FF', borderWidth: 1, borderColor: '#0A4093' },
    },
    image: { name: 'Изображение', props: { src: '', alt: '', caption: '', variants: {} }, styles: { objectFit: 'cover' } },
    gallery: { name: 'Галерея', props: { items: [{ src: '', alt: '', caption: '' }] }, styles: { display: 'grid', gridColumns: 2, gap: 12 } },
    slider: { name: 'Слайдер', props: { slides: [{ src: '', alt: '', caption: '' }] } },
    video: { name: 'Видео', props: { src: '', poster: '', caption: '', provider: '', embedUrl: '' } },
    audio: { name: 'Аудио', props: { src: '' } },
    document: { name: 'Документ', props: { src: '', label: 'Скачать документ' } },
    button: { name: 'Кнопка', props: { label: 'Подробнее', href: '', variant: 'primary', targetBlank: false } },
    card: { name: 'Карточка', props: { title: 'Карточка', content: 'Краткое описание', icon: '' }, styles: { padding: 20, borderRadius: 10, boxShadow: true } },
    accordion: { name: 'Аккордеон', props: { items: [{ title: 'Вопрос', content: 'Ответ' }] } },
    divider: { name: 'Разделитель', props: { orientation: 'horizontal' }, styles: { borderWidth: 1, borderColor: '#D8E2F0', margin: 16 } },
    icon: { name: 'Иконка', props: { name: 'star', size: 24, color: '#0A4093' } },
    spacer: { name: 'Отступ', props: { height: 32 }, styles: { height: 32 } },
    map: { name: 'Карта', props: { address: '', src: '' } },
    embed: { name: 'Встраиваемый контент', props: { src: '', title: 'Встроенный контент' } },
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
            color: '#F2F7FF',
            gradientFrom: '#0A4093',
            gradientTo: '#F24944',
            angle: 135,
            imageUrl: null,
            overlayColor: '#0A4093',
            overlayOpacity: 0.15,
            blur: 0,
        },
        canvas: { width: 1200, minHeight: 1600, gridSize: 16, snapToGrid: false },
        seo: { title: 'Новая страница', description: '', ogImage: null, noindex: false },
        nodes: [root],
    };
}
