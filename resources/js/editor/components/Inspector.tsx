import { createContext, useContext, useId, useRef, useState, type KeyboardEvent as ReactKeyboardEvent, type ReactNode } from 'react';
import type { Device, NodeType, PageDocument, PageNode, ResponsiveKey, StyleValue } from '../types';
import { numberValue, plainText, safeColor } from '../types';
import type { NodePatch } from '../store';
import { Icon } from './Toolbar';

export interface InspectorProps {
    document: PageDocument;
    node: PageNode;
    device: Device;
    canEdit: boolean;
    onUpdateNode(id: string, patch: NodePatch): void;
    onRename(id: string, name: string): void;
    onToggleVisible(id: string): void;
    onToggleLock(id: string): void;
    onSetBackground(patch: Partial<PageDocument['background']>): void;
    onSetSeo(patch: Partial<PageDocument['seo']>): void;
    onSetCanvas(patch: Partial<PageDocument['canvas']>): void;
    onSetDevice(device: Device): void;
    onOpenMedia(path: string): void;
}

const MediaPickContext = createContext<(path: string) => void>(() => undefined);

type Tab = 'content' | 'style' | 'responsive' | 'settings';
type FieldKind = 'number' | 'color' | 'enum' | 'boolean' | 'url' | 'font' | 'text';
type PropFieldKind = 'text' | 'multiline' | 'html' | 'number' | 'boolean' | 'url' | 'enum' | 'color' | 'list' | 'variants' | 'background';
type ItemFieldKind = 'text' | 'multiline' | 'url' | 'media' | 'variants';

interface StyleField {
    key: string;
    label: string;
    kind: FieldKind;
    options?: string[];
}

interface PropField {
    key: string;
    label: string;
    kind: PropFieldKind;
    options?: string[];
    media?: boolean;
    hint?: string;
}

interface ItemField {
    key: string;
    label: string;
    kind: ItemFieldKind;
}

const URL_HINT = 'Только http(s), mailto:, tel: или путь, начинающийся с «/».';
const HTML_HINT = 'HTML будет санитизирован при публикации.';

const ENUMS: Record<string, string[]> = {
    display: ['block', 'flex', 'grid', 'inline-flex', 'inline-block', 'none'],
    flexDirection: ['row', 'row-reverse', 'column', 'column-reverse'],
    flexWrap: ['wrap', 'nowrap'],
    alignItems: ['flex-start', 'center', 'flex-end', 'stretch', 'baseline'],
    justifyContent: ['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly'],
    textAlign: ['left', 'center', 'right', 'justify'],
    fontWeight: ['300', '400', '500', '600', '700', '800', '900'],
    fontStyle: ['normal', 'italic'],
    textDecoration: ['none', 'underline', 'line-through'],
    overflow: ['visible', 'hidden', 'auto', 'scroll'],
    position: ['static', 'relative', 'absolute'],
    backgroundSize: ['auto', 'cover', 'contain'],
    backgroundRepeat: ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'],
    backgroundPosition: ['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'],
    objectFit: ['contain', 'cover', 'fill', 'none', 'scale-down'],
    borderStyle: ['solid', 'dashed', 'dotted', 'none'],
};

const STYLE_GROUPS: Array<{ label: string; fields: StyleField[] }> = [
    {
        label: 'Размер и позиция',
        fields: [
            { key: 'width', label: 'Ширина', kind: 'number' },
            { key: 'height', label: 'Высота', kind: 'number' },
            { key: 'minHeight', label: 'Мин. высота', kind: 'number' },
            { key: 'maxWidth', label: 'Макс. ширина', kind: 'number' },
            { key: 'top', label: 'Top', kind: 'number' },
            { key: 'right', label: 'Right', kind: 'number' },
            { key: 'bottom', label: 'Bottom', kind: 'number' },
            { key: 'left', label: 'Left', kind: 'number' },
            { key: 'flex', label: 'Flex', kind: 'number' },
            { key: 'flexGrow', label: 'Flex grow', kind: 'number' },
            { key: 'flexShrink', label: 'Flex shrink', kind: 'number' },
            { key: 'gridColumns', label: 'Колонки сетки', kind: 'number' },
            { key: 'opacity', label: 'Прозрачность', kind: 'number' },
        ],
    },
    {
        label: 'Отступы и границы',
        fields: [
            { key: 'padding', label: 'Padding', kind: 'number' },
            { key: 'paddingTop', label: 'Padding top', kind: 'number' },
            { key: 'paddingRight', label: 'Padding right', kind: 'number' },
            { key: 'paddingBottom', label: 'Padding bottom', kind: 'number' },
            { key: 'paddingLeft', label: 'Padding left', kind: 'number' },
            { key: 'margin', label: 'Margin', kind: 'number' },
            { key: 'marginTop', label: 'Margin top', kind: 'number' },
            { key: 'marginRight', label: 'Margin right', kind: 'number' },
            { key: 'marginBottom', label: 'Margin bottom', kind: 'number' },
            { key: 'marginLeft', label: 'Margin left', kind: 'number' },
            { key: 'gap', label: 'Gap', kind: 'number' },
            { key: 'rowGap', label: 'Row gap', kind: 'number' },
            { key: 'columnGap', label: 'Column gap', kind: 'number' },
            { key: 'borderRadius', label: 'Радиус', kind: 'number' },
            { key: 'borderWidth', label: 'Толщина границы', kind: 'number' },
            { key: 'borderStyle', label: 'Стиль границы', kind: 'enum', options: ENUMS.borderStyle },
        ],
    },
    {
        label: 'Типографика',
        fields: [
            { key: 'fontSize', label: 'Размер шрифта', kind: 'number' },
            { key: 'lineHeight', label: 'Интерлиньяж', kind: 'number' },
            { key: 'letterSpacing', label: 'Межбуквенный', kind: 'number' },
            { key: 'color', label: 'Цвет текста', kind: 'color' },
            { key: 'fontFamily', label: 'Шрифт', kind: 'font' },
            { key: 'fontWeight', label: 'Насыщенность', kind: 'enum', options: ENUMS.fontWeight },
            { key: 'fontStyle', label: 'Начертание', kind: 'enum', options: ENUMS.fontStyle },
            { key: 'textAlign', label: 'Выравнивание', kind: 'enum', options: ENUMS.textAlign },
            { key: 'textDecoration', label: 'Подчёркивание', kind: 'enum', options: ENUMS.textDecoration },
        ],
    },
    {
        label: 'Раскладка',
        fields: [
            { key: 'display', label: 'Display', kind: 'enum', options: ENUMS.display },
            { key: 'flexDirection', label: 'Направление', kind: 'enum', options: ENUMS.flexDirection },
            { key: 'flexWrap', label: 'Перенос', kind: 'enum', options: ENUMS.flexWrap },
            { key: 'alignItems', label: 'Align items', kind: 'enum', options: ENUMS.alignItems },
            { key: 'justifyContent', label: 'Justify content', kind: 'enum', options: ENUMS.justifyContent },
            { key: 'overflow', label: 'Overflow', kind: 'enum', options: ENUMS.overflow },
            { key: 'position', label: 'Position', kind: 'enum', options: ENUMS.position },
        ],
    },
    {
        label: 'Оформление и медиа',
        fields: [
            { key: 'backgroundColor', label: 'Цвет фона', kind: 'color' },
            { key: 'borderColor', label: 'Цвет границы', kind: 'color' },
            { key: 'boxShadow', label: 'Тень', kind: 'boolean' },
            { key: 'backgroundImage', label: 'Фоновое изображение', kind: 'url' },
            { key: 'backgroundSize', label: 'Размер фона', kind: 'enum', options: ENUMS.backgroundSize },
            { key: 'backgroundRepeat', label: 'Повтор фона', kind: 'enum', options: ENUMS.backgroundRepeat },
            { key: 'backgroundPosition', label: 'Позиция фона', kind: 'enum', options: ENUMS.backgroundPosition },
            { key: 'objectFit', label: 'Object fit', kind: 'enum', options: ENUMS.objectFit },
        ],
    },
];

const BACKGROUND_FIELD: PropField = { key: 'background', label: 'Фон блока', kind: 'background' };

const PROP_FIELDS: Partial<Record<NodeType, PropField[]>> = {
    root: [BACKGROUND_FIELD],
    section: [{ key: 'title', label: 'Заголовок', kind: 'text' }, BACKGROUND_FIELD],
    column: [BACKGROUND_FIELD],
    group: [BACKGROUND_FIELD],
    heading: [
        { key: 'content', label: 'Текст', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
        { key: 'level', label: 'Уровень', kind: 'enum', options: ['2', '3', '4'] },
    ],
    text: [
        { key: 'content', label: 'Текст', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
    ],
    quote: [
        { key: 'content', label: 'Цитата', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
        { key: 'cite', label: 'Автор', kind: 'text' },
    ],
    list: [
        { key: 'content', label: 'Вступление', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
        { key: 'items', label: 'Пункты списка', kind: 'list' },
        { key: 'ordered', label: 'Нумерованный', kind: 'boolean' },
    ],
    callout: [
        { key: 'title', label: 'Заголовок', kind: 'text' },
        { key: 'content', label: 'Текст', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
        { key: 'tone', label: 'Тон', kind: 'enum', options: ['info', 'success', 'warning', 'danger'] },
    ],
    image: [
        { key: 'src', label: 'Изображение', kind: 'text', media: true },
        { key: 'imageUrl', label: 'Доп. URL изображения', kind: 'text', media: true },
        { key: 'alt', label: 'Alt', kind: 'text' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
        { key: 'fit', label: 'Обрезка', kind: 'enum', options: ['cover', 'contain', 'fill', 'none', 'scale-down'] },
        { key: 'radius', label: 'Радиус, px', kind: 'number' },
        { key: 'width', label: 'Ширина, px', kind: 'number' },
        { key: 'height', label: 'Высота, px', kind: 'number' },
        { key: 'loading', label: 'Загрузка', kind: 'enum', options: ['lazy', 'eager'] },
        { key: 'variants', label: 'Варианты', kind: 'variants' },
        { key: 'imageVariants', label: 'Варианты изображения', kind: 'variants' },
        { key: 'href', label: 'Ссылка', kind: 'url' },
    ],
    gallery: [
        { key: 'items', label: 'Изображения', kind: 'list' },
        { key: 'columns', label: 'Колонки', kind: 'number' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
    ],
    slider: [
        { key: 'slides', label: 'Слайды', kind: 'list' },
        { key: 'items', label: 'Доп. элементы', kind: 'list' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
    ],
    video: [
        { key: 'src', label: 'Видео', kind: 'text', media: true },
        { key: 'embedUrl', label: 'Embed-ссылка', kind: 'url' },
        { key: 'poster', label: 'Постер', kind: 'text', media: true },
        { key: 'provider', label: 'Провайдер', kind: 'enum', options: ['local', 'youtube', 'vimeo', 'rutube', 'vk'] },
        { key: 'title', label: 'Название', kind: 'text' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
        { key: 'variants', label: 'Варианты видео', kind: 'variants' },
        { key: 'mimeType', label: 'MIME-тип', kind: 'text' },
    ],
    audio: [
        { key: 'src', label: 'Аудио', kind: 'text', media: true },
        { key: 'caption', label: 'Подпись', kind: 'text' },
        { key: 'controls', label: 'Элементы управления', kind: 'boolean' },
    ],
    document: [
        { key: 'src', label: 'Файл', kind: 'text', media: true },
        { key: 'label', label: 'Текст ссылки', kind: 'text' },
        { key: 'files', label: 'Файлы', kind: 'list' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
    ],
    button: [
        { key: 'label', label: 'Текст кнопки', kind: 'text' },
        { key: 'text', label: 'Альт. текст', kind: 'text' },
        { key: 'href', label: 'Ссылка', kind: 'url' },
        { key: 'url', label: 'Доп. ссылка', kind: 'url' },
        { key: 'variant', label: 'Вид', kind: 'enum', options: ['primary', 'secondary', 'accent', 'ghost'] },
        { key: 'targetBlank', label: 'Новая вкладка', kind: 'boolean' },
        { key: 'icon', label: 'Иконка', kind: 'text' },
    ],
    card: [
        { key: 'title', label: 'Заголовок', kind: 'text' },
        { key: 'subtitle', label: 'Подзаголовок', kind: 'text' },
        { key: 'content', label: 'Текст', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
        { key: 'href', label: 'Ссылка', kind: 'url' },
        { key: 'icon', label: 'Иконка', kind: 'text' },
        BACKGROUND_FIELD,
    ],
    accordion: [
        { key: 'title', label: 'Заголовок', kind: 'text' },
        { key: 'content', label: 'Текст', kind: 'multiline' },
        { key: 'html', label: 'HTML', kind: 'html', hint: HTML_HINT },
        { key: 'items', label: 'Пункты', kind: 'list' },
    ],
    divider: [
        { key: 'orientation', label: 'Направление', kind: 'enum', options: ['horizontal', 'vertical'] },
        { key: 'label', label: 'Подпись', kind: 'text' },
    ],
    icon: [
        { key: 'name', label: 'Название', kind: 'text' },
        { key: 'size', label: 'Размер, px', kind: 'number' },
        { key: 'color', label: 'Цвет', kind: 'color' },
        { key: 'label', label: 'Подпись', kind: 'text' },
    ],
    spacer: [{ key: 'height', label: 'Высота, px', kind: 'number' }],
    map: [
        { key: 'address', label: 'Адрес', kind: 'text' },
        { key: 'src', label: 'Ссылка на карту', kind: 'url' },
        { key: 'title', label: 'Заголовок', kind: 'text' },
    ],
    embed: [
        { key: 'src', label: 'Ссылка', kind: 'url' },
        { key: 'embedUrl', label: 'Embed-ссылка', kind: 'url' },
        { key: 'title', label: 'Заголовок', kind: 'text' },
        { key: 'aspect', label: 'Пропорции', kind: 'text' },
    ],
};

function itemSchema(nodeType: NodeType, listKey: string): ItemField[] {
    if (listKey === 'files' || (nodeType === 'document' && listKey === 'items')) {
        return [
            { key: 'src', label: 'Файл', kind: 'media' },
            { key: 'label', label: 'Название', kind: 'text' },
            { key: 'title', label: 'Заголовок', kind: 'text' },
        ];
    }
    if (nodeType === 'accordion') {
        return [
            { key: 'title', label: 'Вопрос', kind: 'text' },
            { key: 'content', label: 'Ответ', kind: 'multiline' },
        ];
    }
    if (listKey === 'slides' || nodeType === 'gallery' || nodeType === 'slider') {
        return [
            { key: 'src', label: 'Изображение', kind: 'media' },
            { key: 'alt', label: 'Alt', kind: 'text' },
            { key: 'caption', label: 'Подпись', kind: 'text' },
            { key: 'url', label: 'Ссылка', kind: 'url' },
            { key: 'variants', label: 'Варианты', kind: 'variants' },
        ];
    }

    return [
        { key: 'text', label: 'Текст', kind: 'multiline' },
        { key: 'title', label: 'Заголовок', kind: 'text' },
        { key: 'content', label: 'Доп. текст', kind: 'multiline' },
        { key: 'src', label: 'Изображение', kind: 'media' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
    ];
}

function blankItem(nodeType: NodeType, listKey: string, schema: ItemField[]): Record<string, unknown> {
    const seed = listKey === 'files'
        ? 'Новый файл'
        : listKey === 'slides' || nodeType === 'gallery' || nodeType === 'slider'
            ? 'Новый слайд'
            : nodeType === 'accordion' ? 'Новый вопрос' : 'Новый пункт';
    const item: Record<string, unknown> = {};
    let seeded = false;
    for (const field of schema) {
        if (field.kind === 'variants') {
            item[field.key] = {};
            continue;
        }
        if (!seeded && (field.kind === 'text' || field.kind === 'multiline')) {
            item[field.key] = seed;
            seeded = true;
            continue;
        }
        item[field.key] = '';
    }
    if (!seeded) {
        item.text = seed;
    }

    return item;
}

function asRecord(value: unknown): Record<string, unknown> | null {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : null;
}

function displayValue(value: unknown): string {
    if (value === undefined || value === null) {
        return '';
    }

    return typeof value === 'string' ? value : String(value);
}

function Field({
    label,
    value,
    onChange,
    type = 'text',
    placeholder,
    multiline = false,
    mediaKey,
    canEdit = true,
    hint,
}: {
    label: string;
    value: string;
    onChange(value: string): void;
    type?: 'text' | 'number' | 'url' | 'color';
    placeholder?: string;
    multiline?: boolean;
    mediaKey?: string;
    canEdit?: boolean;
    hint?: string;
}) {
    const id = useId();
    const openMedia = useContext(MediaPickContext);
    const normalizedColor = safeColor(value, '#0A4093');
    const displayValue = type === 'color' && /^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(normalizedColor) ? normalizedColor : value;

    return (
        <div className="ed-field">
            <label className="ed-field__label" htmlFor={id}>
                {label}
            </label>
            <div className="ed-field__control">
                {multiline ? (
                    <textarea id={id} value={value} rows={4} placeholder={placeholder} disabled={!canEdit} onChange={(event) => onChange(event.target.value)} />
                ) : (
                    <input id={id} type={type} value={displayValue} placeholder={placeholder} disabled={!canEdit} onChange={(event) => onChange(event.target.value)} />
                )}
                {mediaKey ? (
                    <button type="button" className="ed-btn ed-btn--icon" aria-label={`Выбрать медиа для «${label}»`} title="Выбрать из медиатеки" disabled={!canEdit} onClick={() => openMedia(mediaKey)}>
                        <Icon name="upload" />
                    </button>
                ) : null}
            </div>
            {hint ? <p className="ed-field__hint">{hint}</p> : null}
        </div>
    );
}

function ToggleField({ label, checked, onChange, disabled = false }: { label: string; checked: boolean; onChange(value: boolean): void; disabled?: boolean }) {
    const id = useId();

    return (
        <div className="ed-toggle">
            <input id={id} type="checkbox" checked={checked} disabled={disabled} onChange={(event) => onChange(event.target.checked)} />
            <label htmlFor={id}>{label}</label>
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    // Controlled state keeps the user's open/closed choice through re-renders.
    const [open, setOpen] = useState(true);

    return (
        <details className="ed-inspector-section" open={open} onToggle={(event) => setOpen(event.currentTarget.open)}>
            <summary>{title}</summary>
            <div className="ed-inspector-section__body">{children}</div>
        </details>
    );
}

const SUGGESTED_VARIANT_KEYS = ['320', '640', '1024', '1600', '2x', 'sd', 'hd'];

function VariantKeyInput({
    value,
    onCommit,
}: {
    value: string;
    onCommit(next: string): boolean;
}) {
    const [draft, setDraft] = useState(value);

    const commit = (): void => {
        const next = draft.trim().toLowerCase();
        if (next === '' || next === value) {
            setDraft(value);
            return;
        }
        if (! onCommit(next)) {
            setDraft(value);
        }
    };

    return (
        <input
            className="ed-kv__key-input"
            aria-label={`Ключ варианта ${value}`}
            value={draft}
            onChange={(event) => setDraft(event.target.value)}
            onBlur={commit}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    event.currentTarget.blur();
                }
                if (event.key === 'Escape') {
                    setDraft(value);
                    event.currentTarget.blur();
                }
            }}
        />
    );
}

function KeyValueEditor({
    label,
    value,
    onChange,
    canEdit,
    mediaPathPrefix,
}: {
    label: string;
    value: unknown;
    onChange(next: Record<string, string> | undefined): void;
    canEdit: boolean;
    mediaPathPrefix?: string;
}) {
    const id = useId();
    const record = asRecord(value) ?? {};
    const entries = Object.entries(record).filter((entry): entry is [string, string] => typeof entry[1] === 'string');

    const add = (): void => {
        const suggested = SUGGESTED_VARIANT_KEYS.find((key) => ! Object.prototype.hasOwnProperty.call(record, key));
        let key = suggested;
        if (key === undefined) {
            let width = 2000;
            while (Object.prototype.hasOwnProperty.call(record, String(width))) {
                width += 320;
            }
            key = String(width);
        }
        onChange({ ...record as Record<string, string>, [key]: '' } as Record<string, string>);
    };

    const rename = (from: string, rawTo: string): boolean => {
        const to = rawTo.trim().toLowerCase();
        if (to === '' || to === from || Object.prototype.hasOwnProperty.call(record, to)) {
            return false;
        }

        const next: Record<string, string> = {};
        for (const [key, url] of Object.entries(record as Record<string, string>)) {
            next[key === from ? to : key] = url;
        }
        onChange(next);

        return true;
    };

    const write = (key: string, url: string): void => {
        const next: Record<string, string> = { ...record as Record<string, string> };
        if (url === '') {
            delete next[key];
        } else {
            next[key] = url;
        }
        onChange(Object.keys(next).length === 0 ? undefined : next);
    };

    return (
        <div className="ed-list">
            <div className="ed-list__head">
                <span>{label}</span>
                <button type="button" className="ed-btn ed-btn--tiny" disabled={!canEdit} onClick={add}>
                    <Icon name="plus" /> Добавить
                </button>
            </div>
            {entries.length === 0 ? <p className="ed-field__hint">Нет вариантов. Добавьте URL для ширины или качества.</p> : null}
            {entries.map(([key, url]) => (
                <div className="ed-list__item ed-kv" key={key}>
                    <VariantKeyInput value={key} onCommit={(next) => rename(key, next)} />
                    <Field
                        label={`URL для ${key}`}
                        value={url}
                        type="url"
                        canEdit={canEdit}
                        mediaKey={mediaPathPrefix ? `${mediaPathPrefix}.${key}` : undefined}
                        onChange={(next) => write(key, next)}
                    />
                    <button
                        type="button"
                        className="ed-btn ed-btn--tiny ed-btn--danger"
                        aria-label={`Удалить вариант ${key}`}
                        disabled={!canEdit}
                        onClick={() => write(key, '')}
                    >
                        <Icon name="trash" />
                    </button>
                </div>
            ))}
            <span className="ed-sr-only" id={`${id}-hint`}>Ключ варианта можно изменить: ширина (320, 640), DPR (2x, 1.5x) или качество (sd, hd).</span>
        </div>
    );
}

function ListEditor({
    label,
    value,
    schema,
    nodeType,
    canEdit,
    onChange,
}: {
    label: string;
    value: unknown;
    schema: ItemField[];
    nodeType: NodeType;
    canEdit: boolean;
    onChange(next: unknown[]): void;
}) {
    const idPrefix = useId().replace(/:/g, '');
    const openMedia = useContext(MediaPickContext);
    const items = Array.isArray(value) ? value : [];

    const writeItem = (index: number, key: string, raw: unknown): void => {
        const current = items[index];
        const record = asRecord(current);
        const next = [...items];
        const cleared = raw === '' || raw === undefined || raw === null;
        if (record) {
            const updated: Record<string, unknown> = { ...record };
            if (cleared) {
                delete updated[key];
            } else {
                updated[key] = raw;
            }
            next[index] = updated;
        } else if (key === 'text' || key === 'value') {
            next[index] = cleared ? '' : raw;
        } else {
            const updated: Record<string, unknown> = { text: displayValue(current) };
            if (!cleared) {
                updated[key] = raw;
            }
            next[index] = updated;
        }
        onChange(next);
    };

    const move = (index: number, offset: number): void => {
        const target = index + offset;
        if (target < 0 || target >= items.length) {
            return;
        }
        const next = [...items];
        [next[index], next[target]] = [next[target], next[index]];
        onChange(next);
    };

    return (
        <div className="ed-list">
            <div className="ed-list__head">
                <span>{label}</span>
                <button
                    type="button"
                    className="ed-btn ed-btn--tiny"
                    disabled={!canEdit || items.length >= 100}
                    title={items.length >= 100 ? 'Достигнут лимит в 100 элементов' : undefined}
                    onClick={() => onChange([...items, blankItem(nodeType, label, schema)])}
                >
                    <Icon name="plus" /> Добавить
                </button>
            </div>
            {items.length === 0 ? <p className="ed-field__hint">Список пуст. Добавьте первый элемент.</p> : null}
            {items.map((item, index) => {
                const record = asRecord(item);
                const itemFields: ItemField[] = record
                    ? schema
                    : [{ key: 'text', label: 'Значение', kind: 'multiline' }];

                return (
                    <div className="ed-list__item" key={index}>
                        <div className="ed-list__item-head">
                            <strong>№ {index + 1}</strong>
                            <span>
                                <button type="button" className="ed-btn ed-btn--icon ed-btn--tiny" aria-label={`Переместить элемент ${index + 1} выше`} disabled={!canEdit || index === 0} onClick={() => move(index, -1)}>
                                    ↑
                                </button>
                                <button type="button" className="ed-btn ed-btn--icon ed-btn--tiny" aria-label={`Переместить элемент ${index + 1} ниже`} disabled={!canEdit || index === items.length - 1} onClick={() => move(index, 1)}>
                                    ↓
                                </button>
                                <button
                                    type="button"
                                    className="ed-btn ed-btn--icon ed-btn--tiny ed-btn--danger"
                                    aria-label={`Удалить элемент ${index + 1}`}
                                    disabled={!canEdit}
                                    onClick={() => onChange(items.filter((_, itemIndex) => itemIndex !== index))}
                                >
                                    <Icon name="trash" />
                                </button>
                            </span>
                        </div>
                        {itemFields.map((field) => {
                            const raw = record ? record[field.key] : item;
                            const fieldId = `${idPrefix}-${index}-${field.key}`;
                            if (field.kind === 'variants') {
                                return (
                                    <KeyValueEditor
                                        key={field.key}
                                        label={field.label}
                                        value={raw}
                                        canEdit={canEdit}
                                        mediaPathPrefix={`props.${label}.${index}.${field.key}`}
                                        onChange={(next) => writeItem(index, field.key, next)}
                                    />
                                );
                            }

                            return (
                                <div className="ed-field ed-field--compact" key={field.key}>
                                    <label className="ed-field__label" htmlFor={fieldId}>
                                        {field.label}
                                    </label>
                                    <div className="ed-field__control">
                                        {field.kind === 'multiline' ? (
                                            <textarea id={fieldId} value={displayValue(raw)} rows={2} disabled={!canEdit} onChange={(event) => writeItem(index, field.key, event.target.value)} />
                                        ) : (
                                            <input
                                                id={fieldId}
                                                type={field.kind === 'url' ? 'url' : 'text'}
                                                value={displayValue(raw)}
                                                disabled={!canEdit}
                                                onChange={(event) => writeItem(index, field.key, event.target.value)}
                                            />
                                        )}
                                        {field.kind === 'media' ? (
                                            <button
                                                type="button"
                                                className="ed-btn ed-btn--icon"
                                                aria-label={`Выбрать медиа для «${field.label}» в элементе ${index + 1}`}
                                                title="Выбрать из медиатеки"
                                                disabled={!canEdit}
                                                onClick={() => openMedia(`props.${label}.${index}.${field.key}`)}
                                            >
                                                <Icon name="upload" />
                                            </button>
                                        ) : null}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                );
            })}
        </div>
    );
}

function BackgroundPropEditor({
    value,
    canEdit,
    onChange,
}: {
    value: unknown;
    canEdit: boolean;
    onChange(next: Record<string, unknown> | undefined): void;
}) {
    const openMedia = useContext(MediaPickContext);
    const record = asRecord(value);
    const type = record?.type === 'image' ? 'image' : 'color';
    const color = safeColor(record?.color, '#0A4093');
    const imageUrl = typeof record?.imageUrl === 'string' ? record.imageUrl : '';

    const write = (patch: Record<string, unknown>): void => {
        onChange({ type, color, imageUrl, ...patch });
    };

    return (
        <div className="ed-field">
            <span className="ed-field__label">Фон блока</span>
            <div className="ed-field__control">
                <select aria-label="Тип фона блока" value={type} disabled={!canEdit} onChange={(event) => write({ type: event.target.value })}>
                    <option value="color">Цвет</option>
                    <option value="image">Изображение</option>
                </select>
                <input aria-label="Цвет фона блока" type="color" value={color} disabled={!canEdit} onChange={(event) => write({ color: event.target.value })} />
            </div>
            {type === 'image' ? (
                <div className="ed-field__control">
                    <input aria-label="URL фона блока" type="url" placeholder="/storage/..." value={imageUrl} disabled={!canEdit} onChange={(event) => write({ imageUrl: event.target.value })} />
                    <button type="button" className="ed-btn ed-btn--icon" aria-label="Выбрать фон из медиатеки" disabled={!canEdit} onClick={() => openMedia('props.background.imageUrl')}>
                        <Icon name="upload" />
                    </button>
                </div>
            ) : null}
            <button type="button" className="ed-btn ed-btn--tiny" disabled={!canEdit} onClick={() => onChange(undefined)}>
                Сбросить фон
            </button>
        </div>
    );
}

export function Inspector({
    document,
    node,
    device,
    canEdit,
    onUpdateNode,
    onRename,
    onToggleVisible,
    onToggleLock,
    onSetBackground,
    onSetSeo,
    onSetCanvas,
    onSetDevice,
    onOpenMedia,
}: InspectorProps) {
    const [tab, setTab] = useState<Tab>('content');
    const idPrefix = useId().replace(/:/g, '');
    const tabRefs = useRef<Record<Tab, HTMLButtonElement | null>>({ content: null, style: null, responsive: null, settings: null });
    const isRoot = node.id === document.nodes[0]?.id;
    const tabs: Tab[] = ['content', 'style', 'responsive', 'settings'];
    const editable = canEdit && !node.locked;

    const setProp = (key: string, value: unknown): void =>
        onUpdateNode(node.id, {
            props: { [key]: value },
            coalesceKey: `prop:${key}`,
            coalesceAt: Date.now(),
        });
    const setStyle = (key: string, value: StyleValue | undefined): void =>
        onUpdateNode(node.id, {
            styles: { [key]: value },
            coalesceKey: `style:${key}`,
            coalesceAt: Date.now(),
        });
    const setResponsive = (key: ResponsiveKey, value: StyleValue | undefined): void =>
        onUpdateNode(node.id, {
            responsive: { [device]: { [key]: value } },
            coalesceKey: `responsive:${device}:${key}`,
            coalesceAt: Date.now(),
        });

    const handleTabKeyDown = (event: ReactKeyboardEvent<HTMLButtonElement>, current: Tab): void => {
        const index = tabs.indexOf(current);
        let target: Tab | null = null;
        if (event.key === 'ArrowRight') {
            target = tabs[(index + 1) % tabs.length];
        } else if (event.key === 'ArrowLeft') {
            target = tabs[(index - 1 + tabs.length) % tabs.length];
        } else if (event.key === 'Home') {
            target = tabs[0];
        } else if (event.key === 'End') {
            target = tabs[tabs.length - 1];
        }
        if (target) {
            event.preventDefault();
            setTab(target);
            tabRefs.current[target]?.focus();
        }
    };

    const renderPropField = (field: PropField): ReactNode => {
        const raw = node.props[field.key];
        if (field.kind === 'list') {
            return (
                <ListEditor
                    key={field.key}
                    label={field.key}
                    value={raw}
                    schema={itemSchema(node.type, field.key)}
                    nodeType={node.type}
                    canEdit={editable}
                    onChange={(next) => setProp(field.key, next)}
                />
            );
        }
        if (field.kind === 'variants') {
            return (
                <KeyValueEditor
                    key={field.key}
                    label={field.label}
                    value={raw}
                    canEdit={editable}
                    mediaPathPrefix={`props.${field.key}`}
                    onChange={(next) => setProp(field.key, next)}
                />
            );
        }
        if (field.kind === 'background') {
            return <BackgroundPropEditor key={field.key} value={raw} canEdit={editable} onChange={(next) => setProp(field.key, next)} />;
        }
        if (field.kind === 'boolean') {
            return <ToggleField key={field.key} label={field.label} checked={raw === true} disabled={!editable} onChange={(next) => setProp(field.key, next)} />;
        }
        if (field.kind === 'enum') {
            return (
                <div className="ed-field" key={field.key}>
                    <label className="ed-field__label" htmlFor={`${idPrefix}-prop-${field.key}`}>{field.label}</label>
                    <select
                        id={`${idPrefix}-prop-${field.key}`}
                        value={displayValue(raw)}
                        disabled={!editable}
                        onChange={(event) => {
                            const next = event.target.value;
                            setProp(field.key, next === '' ? undefined : field.key === 'level' ? Number(next) : next);
                        }}
                    >
                        <option value="">—</option>
                        {(field.options ?? []).map((option) => (
                            <option key={option} value={option}>{option}</option>
                        ))}
                    </select>
                </div>
            );
        }

        return (
            <Field
                key={field.key}
                label={field.label}
                value={displayValue(raw)}
                type={field.kind === 'number' ? 'number' : field.kind === 'url' ? 'url' : field.kind === 'color' ? 'color' : 'text'}
                multiline={field.kind === 'multiline' || field.kind === 'html'}
                mediaKey={field.media && editable ? `props.${field.key}` : undefined}
                canEdit={editable}
                hint={field.hint ?? (field.kind === 'url' ? URL_HINT : undefined)}
                onChange={(next) => setProp(field.key, next === '' ? undefined : field.kind === 'number' ? Number(next) : next)}
            />
        );
    };

    const renderContent = (): ReactNode => {
        const fields = PROP_FIELDS[node.type] ?? [];
        const known = new Set(fields.map((field) => field.key));
        const extras = Object.keys(node.props).filter((key) => !known.has(key));

        return (
            <>
                <Section title="Содержимое">
                    {fields.length === 0 && extras.length === 0 ? <p className="ed-empty">У этого блока нет контентных полей.</p> : null}
                    {fields.map(renderPropField)}
                </Section>
                {extras.length > 0 ? (
                    <Section title="Дополнительные поля">
                        {extras.map((key) => {
                            const raw = node.props[key];
                            if (Array.isArray(raw)) {
                                return (
                                    <ListEditor
                                        key={key}
                                        label={key}
                                        value={raw}
                                        schema={itemSchema(node.type, key)}
                                        nodeType={node.type}
                                        canEdit={editable}
                                        onChange={(next) => setProp(key, next)}
                                    />
                                );
                            }
                            if (typeof raw === 'boolean') {
                                return <ToggleField key={key} label={key} checked={raw} disabled={!editable} onChange={(next) => setProp(key, next)} />;
                            }
                            if (raw !== null && typeof raw === 'object') {
                                const record = asRecord(raw);
                                const strings = record ? Object.entries(record).filter(([, entry]) => typeof entry === 'string') : [];
                                if (record && strings.length === Object.keys(record).length) {
                                    return (
                                        <KeyValueEditor
                                            key={key}
                                            label={key}
                                            value={raw}
                                            canEdit={editable}
                                            onChange={(next) => setProp(key, next)}
                                        />
                                    );
                                }

                                return <p className="ed-field__hint" key={key}>{key}: {plainText(JSON.stringify(raw), 120)}</p>;
                            }

                            return (
                                <Field
                                    key={key}
                                    label={key}
                                    value={displayValue(raw)}
                                    type={typeof raw === 'number' ? 'number' : 'text'}
                                    canEdit={editable}
                                    onChange={(next) => setProp(key, next === '' ? undefined : typeof raw === 'number' ? Number(next) : next)}
                                />
                            );
                        })}
                    </Section>
                ) : null}
            </>
        );
    };

    const renderStyle = (): ReactNode =>
        STYLE_GROUPS.map((group) => (
            <Section title={group.label} key={group.label}>
                {group.fields.map((field) => {
                    const raw = node.styles[field.key];
                    const update = (value: StyleValue | undefined): void => setStyle(field.key, value);

                    if (field.kind === 'boolean') {
                        return <ToggleField key={field.key} label={field.label} checked={raw === true} disabled={!editable} onChange={(value) => update(value ? true : undefined)} />;
                    }
                    if (field.kind === 'enum' || field.kind === 'font') {
                        const options = field.kind === 'font'
                            ? ['Geometria', 'Inter', 'Instrument Sans', 'Arial', 'Georgia', 'Times New Roman', 'Verdana', 'Tahoma', 'Courier New', 'system-ui']
                            : field.options ?? [];
                        const id = `${idPrefix}-style-${field.key}`;

                        return (
                            <div className="ed-field" key={field.key}>
                                <label className="ed-field__label" htmlFor={id}>{field.label}</label>
                                <select id={id} value={displayValue(raw)} disabled={!editable} onChange={(event) => update(event.target.value === '' ? undefined : event.target.value)}>
                                    <option value="">—</option>
                                    {options.map((option) => (
                                        <option key={option} value={option}>{option}</option>
                                    ))}
                                </select>
                            </div>
                        );
                    }
                    if (field.kind === 'color') {
                        const color = typeof raw === 'string' ? raw : '';
                        const hex = /^#[0-9a-fA-F]{6}$/.test(color) ? color : /^#[0-9a-fA-F]{3}$/.test(color) ? color : '#0A4093';

                        return (
                            <div className="ed-field" key={field.key}>
                                <label className="ed-field__label" htmlFor={`${idPrefix}-style-${field.key}`}>{field.label}</label>
                                <div className="ed-field__control">
                                    <input id={`${idPrefix}-style-${field.key}`} type="color" value={hex} disabled={!editable} onChange={(event) => update(event.target.value)} />
                                    <input aria-label={`${field.label} — значение`} value={color} placeholder="#0A4093" disabled={!editable} onChange={(event) => update(event.target.value === '' ? undefined : event.target.value)} />
                                </div>
                            </div>
                        );
                    }
                    if (field.kind === 'number') {
                        return (
                            <Field
                                key={field.key}
                                label={field.label}
                                type="number"
                                value={displayValue(raw)}
                                canEdit={editable}
                                onChange={(next) => update(next === '' ? undefined : Number(next))}
                            />
                        );
                    }

                    return (
                        <Field
                            key={field.key}
                            label={field.label}
                            value={displayValue(raw)}
                            type="url"
                            canEdit={editable}
                            mediaKey={editable ? `styles.${field.key}` : undefined}
                            hint={URL_HINT}
                            onChange={(next) => update(next === '' ? undefined : next)}
                        />
                    );
                })}
            </Section>
        ));

    const renderResponsive = (): ReactNode => {
        const values = node.responsive[device] ?? {};
        const numericKeys: ResponsiveKey[] = ['x', 'y', 'w', 'h', 'fontSize', 'padding', 'width', 'height'];

        return (
            <>
                <div className="ed-breakpoints" role="group" aria-label="Брейкпоинт">
                    {(['desktop', 'tablet', 'mobile'] as Device[]).map((breakpoint) => (
                        <button key={breakpoint} type="button" className="ed-seg" aria-pressed={device === breakpoint} onClick={() => onSetDevice(breakpoint)}>
                            {breakpoint}
                        </button>
                    ))}
                </div>
                <p className="ed-field__hint">Пустое поле удаляет переопределение для «{device}».</p>
                <ToggleField
                    label={`Скрыть на ${device}`}
                    checked={values.hidden === true}
                    disabled={!editable}
                    onChange={(value) => setResponsive('hidden', value ? true : undefined)}
                />
                {numericKeys.map((key) => (
                    <Field
                        key={key}
                        label={key}
                        type="number"
                        value={displayValue(values[key])}
                        canEdit={editable}
                        onChange={(next) => setResponsive(key, next === '' ? undefined : Number(next))}
                    />
                ))}
                <div className="ed-field">
                    <label className="ed-field__label" htmlFor={`${idPrefix}-responsive-text-align`}>textAlign</label>
                    <select
                        id={`${idPrefix}-responsive-text-align`}
                        value={displayValue(values.textAlign)}
                        disabled={!editable}
                        onChange={(event) => setResponsive('textAlign', event.target.value === '' ? undefined : event.target.value)}
                    >
                        <option value="">—</option>
                        {ENUMS.textAlign.map((option) => (
                            <option key={option} value={option}>{option}</option>
                        ))}
                    </select>
                </div>
            </>
        );
    };

    const renderSettings = (): ReactNode => {
        const background = document.background;

        return (
            <>
                <Section title="Слой">
                    <Field label="Имя" value={node.name} canEdit={editable} onChange={(value) => onRename(node.id, value)} />
                    <ToggleField label="Видимый" checked={node.visible} disabled={!canEdit || isRoot} onChange={() => onToggleVisible(node.id)} />
                    <ToggleField label="Заблокирован" checked={node.locked} disabled={!canEdit || isRoot} onChange={() => onToggleLock(node.id)} />
                    <div className="ed-field">
                        <label className="ed-field__label" htmlFor={`${idPrefix}-node-id`}>ID</label>
                        <input id={`${idPrefix}-node-id`} value={node.id} readOnly />
                    </div>
                    <p className="ed-field__hint">Тип: {node.type} · потомков: {node.children.length}</p>
                </Section>
                {isRoot ? (
                    <>
                        <Section title="SEO страницы">
                            <Field label="Title" value={document.seo.title} canEdit={canEdit} onChange={(value) => onSetSeo({ title: value })} />
                            <Field label="Description" value={document.seo.description} multiline canEdit={canEdit} onChange={(value) => onSetSeo({ description: value })} />
                            <Field
                                label="OG изображение"
                                value={document.seo.ogImage ?? ''}
                                type="url"
                                canEdit={canEdit}
                                mediaKey={canEdit ? 'seo.ogImage' : undefined}
                                hint={URL_HINT}
                                onChange={(value) => onSetSeo({ ogImage: value === '' ? null : value })}
                            />
                            <ToggleField label="noindex" checked={document.seo.noindex} disabled={!canEdit} onChange={(value) => onSetSeo({ noindex: value })} />
                        </Section>
                        <Section title="Фон страницы">
                            <div className="ed-field">
                                <label className="ed-field__label" htmlFor={`${idPrefix}-bg-type`}>Тип фона</label>
                                <select id={`${idPrefix}-bg-type`} value={background.type} disabled={!canEdit} onChange={(event) => onSetBackground({ type: event.target.value as PageDocument['background']['type'] })}>
                                    <option value="color">Цвет</option>
                                    <option value="gradient">Градиент</option>
                                    <option value="image">Изображение</option>
                                    <option value="pattern">Паттерн</option>
                                </select>
                            </div>
                            <Field label="Цвет" value={background.color} type="color" canEdit={canEdit} onChange={(value) => onSetBackground({ color: value })} />
                            <Field label="Градиент: от" value={background.gradientFrom} type="color" canEdit={canEdit} onChange={(value) => onSetBackground({ gradientFrom: value })} />
                            <Field label="Градиент: до" value={background.gradientTo} type="color" canEdit={canEdit} onChange={(value) => onSetBackground({ gradientTo: value })} />
                            <Field label="Угол" type="number" value={String(background.angle)} canEdit={canEdit} onChange={(value) => onSetBackground({ angle: numberValue(value, 135) })} />
                            <Field
                                label="URL изображения"
                                value={background.imageUrl ?? ''}
                                type="url"
                                canEdit={canEdit}
                                mediaKey={canEdit ? 'background.imageUrl' : undefined}
                                hint={URL_HINT}
                                onChange={(value) => onSetBackground({ imageUrl: value === '' ? null : value })}
                            />
                            <Field label="Цвет оверлея" value={background.overlayColor} type="color" canEdit={canEdit} onChange={(value) => onSetBackground({ overlayColor: value })} />
                            <Field label="Прозрачность оверлея" type="number" value={String(background.overlayOpacity)} canEdit={canEdit} onChange={(value) => onSetBackground({ overlayOpacity: Math.max(0, Math.min(1, numberValue(value, 0))) })} />
                            <Field label="Blur" type="number" value={String(background.blur)} canEdit={canEdit} onChange={(value) => onSetBackground({ blur: Math.max(0, Math.min(40, numberValue(value, 0))) })} />
                        </Section>
                        <Section title="Холст">
                            <Field label="Ширина" type="number" value={String(document.canvas.width)} canEdit={canEdit} onChange={(value) => onSetCanvas({ width: Math.max(320, Math.min(2400, numberValue(value, 1200))) })} />
                            <Field label="Мин. высота" type="number" value={String(document.canvas.minHeight)} canEdit={canEdit} onChange={(value) => onSetCanvas({ minHeight: Math.max(320, Math.min(12000, numberValue(value, 1600))) })} />
                            <Field label="Размер сетки" type="number" value={String(document.canvas.gridSize)} canEdit={canEdit} onChange={(value) => onSetCanvas({ gridSize: Math.max(4, Math.min(128, numberValue(value, 16))) })} />
                            <ToggleField label="Привязка к сетке" checked={document.canvas.snapToGrid} disabled={!canEdit} onChange={(value) => onSetCanvas({ snapToGrid: value })} />
                        </Section>
                    </>
                ) : null}
            </>
        );
    };

    const tabLabel: Record<Tab, string> = {
        content: 'Контент',
        style: 'Стиль',
        responsive: 'Адаптив',
        settings: 'Настройки',
    };

    return (
        <MediaPickContext.Provider value={onOpenMedia}>
            <section className="ed-panel-section" aria-labelledby={`${idPrefix}-inspector-heading`}>
                <div className="ed-panel-head">
                    <h2 id={`${idPrefix}-inspector-heading`} className="ed-panel-head__title">
                        Инспектор
                    </h2>
                    <span className="ed-panel-head__count">{node.name}</span>
                </div>
                <div className="ed-tabs" role="tablist" aria-label="Разделы инспектора">
                    {tabs.map((item) => (
                        <button
                            key={item}
                            type="button"
                            role="tab"
                            id={`${idPrefix}-tab-${item}`}
                            ref={(element) => {
                                tabRefs.current[item] = element;
                            }}
                            aria-selected={tab === item}
                            aria-controls={`${idPrefix}-panel-${item}`}
                            tabIndex={tab === item ? 0 : -1}
                            onClick={() => setTab(item)}
                            onKeyDown={(event) => handleTabKeyDown(event, item)}
                        >
                            {tabLabel[item]}
                        </button>
                    ))}
                </div>
                {tabs.map((item) => (
                    <div
                        key={item}
                        className="ed-panel-body"
                        role="tabpanel"
                        id={`${idPrefix}-panel-${item}`}
                        aria-labelledby={`${idPrefix}-tab-${item}`}
                        hidden={tab !== item}
                        tabIndex={0}
                    >
                        {item === 'content' ? renderContent() : null}
                        {item === 'style' ? renderStyle() : null}
                        {item === 'responsive' ? renderResponsive() : null}
                        {item === 'settings' ? renderSettings() : null}
                    </div>
                ))}
            </section>
        </MediaPickContext.Provider>
    );
}
