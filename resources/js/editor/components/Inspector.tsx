import { createContext, useContext, useId, useRef, useState, type KeyboardEvent as ReactKeyboardEvent, type ReactNode } from 'react';
import type { Device, PageDocument, PageNode, ResponsiveKey, StyleValue } from '../types';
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

interface StyleField {
    key: string;
    label: string;
    kind: FieldKind;
    options?: string[];
}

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

const CONTENT_URL_KEYS = ['src', 'imageUrl', 'poster', 'embedUrl', 'href', 'url', 'file', 'address'];
const CONTENT_LIST_KEYS = ['items', 'slides', 'files'];
const LIST_FIELDS = ['text', 'title', 'content', 'label', 'caption', 'alt', 'src', 'url', 'href'];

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
    const displayValue =
        type === 'color' && /^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(normalizedColor) ? normalizedColor : type === 'color' ? '#0A4093' : value;
    return (
        <div className="ed-field">
            <label className="ed-field__label" htmlFor={id}>
                {label}
            </label>
            <div className="ed-field__control">
                {multiline ? (
                    <textarea id={id} value={value} rows={5} placeholder={placeholder} disabled={!canEdit} onChange={(event) => onChange(event.target.value)} />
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
    return (
        <details className="ed-inspector-section" open>
            <summary>{title}</summary>
            <div className="ed-inspector-section__body">{children}</div>
        </details>
    );
}

function ListEditor({
    label,
    value,
    onChange,
    canEdit,
}: {
    label: string;
    value: unknown;
    onChange(next: unknown[]): void;
    canEdit: boolean;
}) {
    const items = Array.isArray(value) ? value : [];
    const fieldsFor = (item: unknown): string[] => {
        if (item !== null && typeof item === 'object') {
            const keys = Object.keys(item as Record<string, unknown>);

            return LIST_FIELDS.filter((key) => keys.includes(key)).concat(keys.filter((key) => !LIST_FIELDS.includes(key)).slice(0, 4));
        }

        return ['value'];
    };

    const updateItem = (index: number, key: string, fieldValue: string): void => {
        const next = items.map((item, itemIndex) => {
            if (itemIndex !== index) {
                return item;
            }
            if (item !== null && typeof item === 'object' && !Array.isArray(item)) {
                return { ...(item as Record<string, unknown>), [key]: fieldValue };
            }

            return fieldValue;
        });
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
                <button type="button" className="ed-btn ed-btn--tiny" disabled={!canEdit} onClick={() => onChange([...items, {}])}>
                    <Icon name="plus" /> Добавить
                </button>
            </div>
            {items.length === 0 ? <p className="ed-field__hint">Список пуст.</p> : null}
            {items.map((item, index) => (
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
                    {fieldsFor(item).map((key) => {
                        const raw = item !== null && typeof item === 'object' ? (item as Record<string, unknown>)[key] : item;
                        const id = `${label}-${index}-${key}`.replace(/[^a-zA-Z0-9_-]/g, '_');

                        return (
                            <div className="ed-field ed-field--compact" key={key}>
                                <label className="ed-field__label" htmlFor={id}>
                                    {key}
                                </label>
                                <input id={id} value={plainText(raw, 500)} disabled={!canEdit} onChange={(event) => updateItem(index, key, event.target.value)} />
                            </div>
                        );
                    })}
                </div>
            ))}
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
    const tabRefs = useRef<Record<Tab, HTMLButtonElement | null>>({ content: null, style: null, responsive: null, settings: null });
    const isRoot = node.id === document.nodes[0]?.id;
    const tabs: Tab[] = ['content', 'style', 'responsive', 'settings'];

    const setProp = (key: string, value: unknown): void => onUpdateNode(node.id, { props: { [key]: value } });
    const setStyle = (key: string, value: StyleValue | undefined): void => onUpdateNode(node.id, { styles: { [key]: value } });
    const setResponsive = (key: ResponsiveKey, value: StyleValue | undefined): void => onUpdateNode(node.id, { responsive: { [device]: { [key]: value } } });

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

    const renderContent = (): ReactNode => {
        const keys = Object.keys(node.props);
        if (keys.length === 0) {
            return <p className="ed-empty">У этого блока нет контентных полей.</p>;
        }

        return keys.map((key) => {
            const value = node.props[key];
            if (CONTENT_LIST_KEYS.includes(key) || (Array.isArray(value) && value.length > 0)) {
                return <ListEditor key={key} label={key} value={value} canEdit={canEdit && !node.locked} onChange={(next) => setProp(key, next)} />;
            }
            if (typeof value === 'boolean') {
                return <ToggleField key={key} label={key} checked={value} disabled={!canEdit || node.locked} onChange={(next) => setProp(key, next)} />;
            }
            if (typeof value === 'number') {
                return (
                    <Field
                        key={key}
                        label={key}
                        type="number"
                        value={String(value)}
                        canEdit={canEdit && !node.locked}
                        onChange={(next) => setProp(key, next === '' ? null : Number(next))}
                    />
                );
            }
            if (value !== null && typeof value === 'object') {
                return <p className="ed-field__hint" key={key}>{key}: {plainText(JSON.stringify(value), 100)}</p>;
            }
            const urlField = CONTENT_URL_KEYS.includes(key);
            const mediaField = ['src', 'imageUrl', 'poster'].includes(key);

            return (
                <Field
                    key={key}
                    label={key}
                    value={typeof value === 'string' ? value : ''}
                    type={urlField ? 'url' : 'text'}
                    multiline={key === 'html' || key === 'content'}
                    mediaKey={mediaField && canEdit && !node.locked ? `props.${key}` : undefined}
                    canEdit={canEdit && !node.locked}
                    hint={urlField ? 'Только http(s) или относительные ссылки.' : undefined}
                    onChange={(next) => setProp(key, next)}
                />
            );
        });
    };

    const renderStyle = (): ReactNode =>
        STYLE_GROUPS.map((group) => (
            <Section title={group.label} key={group.label}>
                {group.fields.map((field) => {
                    const raw = node.styles[field.key];
                    const disabled = !canEdit || node.locked;
                    const update = (value: StyleValue | undefined): void => setStyle(field.key, value);

                    if (field.kind === 'boolean') {
                        return <ToggleField key={field.key} label={field.label} checked={raw === true} disabled={disabled} onChange={(value) => update(value)} />;
                    }
                    if (field.kind === 'enum' || field.kind === 'font') {
                        const options = field.kind === 'font'
                            ? ['Geometria', 'Inter', 'Instrument Sans', 'Arial', 'Georgia', 'Times New Roman', 'Verdana', 'Tahoma', 'Courier New', 'system-ui']
                            : field.options ?? [];
                        const id = `style-${field.key}`;

                        return (
                            <div className="ed-field" key={field.key}>
                                <label className="ed-field__label" htmlFor={id}>{field.label}</label>
                                <select id={id} value={typeof raw === 'string' ? raw : ''} disabled={disabled} onChange={(event) => update(event.target.value === '' ? undefined : event.target.value)}>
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
                                <label className="ed-field__label" htmlFor={`style-${field.key}`}>{field.label}</label>
                                <div className="ed-field__control">
                                    <input id={`style-${field.key}`} type="color" value={hex} disabled={disabled} onChange={(event) => update(event.target.value)} />
                                    <input aria-label={`${field.label} — значение`} value={color} placeholder="#0A4093" disabled={disabled} onChange={(event) => update(event.target.value === '' ? undefined : event.target.value)} />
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
                                value={raw === undefined || raw === null ? '' : String(raw)}
                                canEdit={!disabled}
                                onChange={(next) => update(next === '' ? undefined : Number(next))}
                            />
                        );
                    }

                    return (
                        <Field
                            key={field.key}
                            label={field.label}
                            value={typeof raw === 'string' ? raw : ''}
                            type="url"
                            canEdit={!disabled}
                            mediaKey={disabled ? undefined : `styles.${field.key}`}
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
                <p className="ed-field__hint">Пустое поле сбрасывает переопределение для «{device}».</p>
                <ToggleField
                    label={`Скрыть на ${device}`}
                    checked={values.hidden === true}
                    disabled={!canEdit || node.locked}
                    onChange={(value) => setResponsive('hidden', value)}
                />
                {numericKeys.map((key) => (
                    <Field
                        key={key}
                        label={key}
                        type="number"
                        value={values[key] === undefined ? '' : String(values[key])}
                        canEdit={canEdit && !node.locked}
                        onChange={(next) => setResponsive(key, next === '' ? undefined : Number(next))}
                    />
                ))}
                <div className="ed-field">
                    <label className="ed-field__label" htmlFor="responsive-text-align">textAlign</label>
                    <select
                        id="responsive-text-align"
                        value={typeof values.textAlign === 'string' ? values.textAlign : ''}
                        disabled={!canEdit || node.locked}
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
                    <Field label="Имя" value={node.name} canEdit={canEdit && !node.locked} onChange={(value) => onRename(node.id, value)} />
                    <ToggleField label="Видимый" checked={node.visible} disabled={!canEdit} onChange={() => onToggleVisible(node.id)} />
                    <ToggleField label="Заблокирован" checked={node.locked} disabled={!canEdit || isRoot} onChange={() => onToggleLock(node.id)} />
                    <div className="ed-field">
                        <label className="ed-field__label" htmlFor="node-id">ID</label>
                        <input id="node-id" value={node.id} readOnly />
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
                                onChange={(value) => onSetSeo({ ogImage: value === '' ? null : value })}
                            />
                            <ToggleField label="noindex" checked={document.seo.noindex} disabled={!canEdit} onChange={(value) => onSetSeo({ noindex: value })} />
                        </Section>
                        <Section title="Фон страницы">
                            <div className="ed-field">
                                <label className="ed-field__label" htmlFor="bg-type">Тип фона</label>
                                <select id="bg-type" value={background.type} disabled={!canEdit} onChange={(event) => onSetBackground({ type: event.target.value as PageDocument['background']['type'] })}>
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

    return (
        <MediaPickContext.Provider value={onOpenMedia}>
        <section className="ed-panel-section" aria-labelledby="ed-inspector-heading">
            <div className="ed-panel-head">
                <h2 id="ed-inspector-heading" className="ed-panel-head__title">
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
                        id={`ed-tab-${item}`}
                        ref={(element) => {
                            tabRefs.current[item] = element;
                        }}
                        aria-selected={tab === item}
                        aria-controls={`ed-panel-${item}`}
                        tabIndex={tab === item ? 0 : -1}
                        onClick={() => setTab(item)}
                        onKeyDown={(event) => handleTabKeyDown(event, item)}
                    >
                        {item === 'content' ? 'Контент' : item === 'style' ? 'Стиль' : item === 'responsive' ? 'Адаптив' : 'Настройки'}
                    </button>
                ))}
            </div>
            <div className="ed-panel-body" role="tabpanel" id={`ed-panel-${tab}`} aria-labelledby={`ed-tab-${tab}`} tabIndex={0}>
                {tab === 'content' ? renderContent() : null}
                {tab === 'style' ? renderStyle() : null}
                {tab === 'responsive' ? renderResponsive() : null}
                {tab === 'settings' ? renderSettings() : null}
            </div>
        </section>
        </MediaPickContext.Provider>
    );
}
