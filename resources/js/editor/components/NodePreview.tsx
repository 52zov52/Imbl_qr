import { useEffect, useRef, useState, type ChangeEvent, type CSSProperties, type KeyboardEvent as ReactKeyboardEvent, type PointerEvent as ReactPointerEvent, type ReactNode } from 'react';
import type { Device, PageNode } from '../types';
import { numberValue, plainText, safeColor, safeUrl } from '../types';
import { Icon } from './Toolbar';

export interface NodePreviewProps {
    node: PageNode;
    device?: Device;
    canEdit?: boolean;
    onEditText?(id: string, key: string, value: string): void;
    compact?: boolean;
}

const COLOR_KEYS = new Set(['color', 'backgroundColor', 'borderColor']);
const NUMBER_KEYS = new Set([
    'fontSize', 'lineHeight', 'letterSpacing', 'padding', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
    'margin', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'gap', 'rowGap', 'columnGap',
    'borderRadius', 'borderWidth', 'opacity', 'minHeight', 'maxWidth', 'flexGrow', 'flexShrink', 'gridColumns',
]);
const TEXT_KEYS = new Set(['textAlign', 'fontWeight', 'fontStyle', 'textDecoration', 'display', 'flexDirection', 'flexWrap', 'alignItems', 'justifyContent', 'overflow', 'position', 'objectFit', 'backgroundSize', 'backgroundRepeat', 'backgroundPosition', 'borderStyle']);
const FONT_KEYS = new Set(['fontFamily']);

const EMBED_HOSTS = [
    'www.youtube.com', 'youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com',
    'youtu.be', 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com',
    'rutube.ru', 'www.rutube.ru', 'vk.com', 'www.vk.com',
];

const ICON_GLYPHS: Record<string, string> = {
    arrow: '→', 'arrow-right': '→', 'arrow-left': '←', check: '✓', star: '★',
    info: 'i', quote: '❝', play: '▶', mail: '✉', phone: '☎', print: '⎙', qr: '▦',
};

function isEmbedHost(url: string): boolean {
    try {
        return EMBED_HOSTS.includes(new URL(url).hostname.toLowerCase());
    } catch {
        return false;
    }
}

function embedPreviewUrl(value: unknown): string | null {
    const url = safeUrl(value);
    if (url === null || !isEmbedHost(url)) {
        return null;
    }

    try {
        const parsed = new URL(url);
        const host = parsed.hostname.toLowerCase();
        const segments = parsed.pathname.split('/').filter(Boolean);

        if (host.includes('youtu')) {
            const id = host === 'youtu.be'
                ? segments[0] ?? ''
                : segments[0] === 'embed' || segments[0] === 'shorts'
                    ? segments[1] ?? ''
                    : segments[1] === 'embed'
                        ? segments[2] ?? ''
                        : parsed.searchParams.get('v') ?? '';

            return /^[A-Za-z0-9_-]{6,20}$/.test(id) ? `https://www.youtube-nocookie.com/embed/${id}` : null;
        }

        if (host.includes('vimeo.com')) {
            const id = segments[0] === 'video' ? segments[1] ?? '' : segments[0] ?? '';

            return /^\d{4,12}$/.test(id) ? `https://player.vimeo.com/video/${id}` : null;
        }

        if (host.includes('rutube.ru')) {
            const id = segments[0] === 'video'
                ? segments[1] ?? ''
                : segments[0] === 'play' && segments[1] === 'embed'
                    ? segments[2] ?? ''
                    : '';

            return /^[a-z0-9_-]{6,40}$/i.test(id) ? `https://rutube.ru/play/embed/${id}` : null;
        }

        if (host === 'vk.com' || host === 'www.vk.com') {
            let oid = '';
            let id = '';
            const videoParam = parsed.searchParams.get('v') ?? '';
            const videoMatch = /^video(-?\d+)_(\d+)$/.exec(videoParam);
            const segmentMatch = /^video(-?\d+)_(\d+)$/.exec(segments[0] ?? '');

            if (segments[0] === 'video_ext.php') {
                oid = parsed.searchParams.get('oid') ?? '';
                id = parsed.searchParams.get('id') ?? '';
            } else if (segments[0] === 'video.php' && videoMatch !== null) {
                oid = videoMatch[1];
                id = videoMatch[2];
            } else if (segmentMatch !== null) {
                oid = segmentMatch[1];
                id = segmentMatch[2];
            }

            return /^-?\d{1,12}$/.test(oid) && /^\d{1,12}$/.test(id)
                ? `https://vk.com/video_ext.php?oid=${encodeURIComponent(oid)}&id=${encodeURIComponent(id)}`
                : null;
        }

        return null;
    } catch {
        return null;
    }
}

function previewStyle(node: PageNode, device: Device): CSSProperties {
    const style: CSSProperties = {};
    const values: Record<string, unknown> = { ...node.styles, ...(node.responsive[device] ?? {}) };
    for (const [key, value] of Object.entries(values)) {
        if (typeof value === 'boolean' || value === undefined) {
            continue;
        }
        if (COLOR_KEYS.has(key)) {
            (style as Record<string, unknown>)[key] = safeColor(value, key === 'color' ? '#102A43' : 'transparent');
        } else if (NUMBER_KEYS.has(key) && (typeof value === 'number' || typeof value === 'string')) {
            const numeric = numberValue(value, 0);
            (style as Record<string, unknown>)[key] = Math.max(-200, Math.min(4000, numeric));
        } else if (TEXT_KEYS.has(key) && typeof value === 'string') {
            (style as Record<string, unknown>)[key] = value.slice(0, 40);
        } else if (FONT_KEYS.has(key) && typeof value === 'string') {
            style.fontFamily = `"${value.replace(/["<>]/g, '')}", 'Instrument Sans', system-ui, sans-serif`;
        } else if (key === 'backgroundImage' && typeof value === 'string') {
            const url = safeUrl(value);
            if (url) {
                style.backgroundImage = `url("${url.replace(/"/g, '%22')}")`;
                style.backgroundSize = 'cover';
                style.backgroundPosition = 'center';
            }
        } else if (key === 'boxShadow' && value === true) {
            style.boxShadow = '0 2px 8px rgba(16, 42, 67, 0.12)';
        }
    }

    return style;
}

function textValue(source: Record<string, unknown>, preferHtml: boolean = true): string {
    const html = preferHtml && typeof source.html === 'string' ? source.html : null;
    if (html !== null && plainText(html) !== '') {
        return plainText(html);
    }
    for (const key of ['content', 'text', 'title', 'label', 'caption']) {
        if (typeof source[key] === 'string' && (source[key] as string).trim() !== '') {
            return plainText(source[key]);
        }
    }

    return '';
}

function itemArray(value: unknown): Array<Record<string, unknown>> {
    if (!Array.isArray(value)) {
        return [];
    }

    return value.slice(0, 24).map((item) => (item !== null && typeof item === 'object' && !Array.isArray(item)
        ? item as Record<string, unknown>
        : { text: String(item) }));
}

function recordValue(value: unknown): Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : {};
}

const NAMED_VARIANT_WIDTHS: Record<string, string> = {
    thumb: '320', sm: '640', md: '1024', lg: '1600',
};

function variantDescriptor(key: string): string | null {
    const name = key.toLowerCase();
    if (/^\d+$/.test(name)) {
        return `${Number(name)}w`;
    }
    if (NAMED_VARIANT_WIDTHS[name] !== undefined) {
        return `${NAMED_VARIANT_WIDTHS[name]}w`;
    }
    if (/^\d+(?:\.\d+)?x$/.test(name)) {
        return name;
    }

    return null;
}

/** Mirrors the public renderer's canonical srcset generation. */
function srcsetFor(source: Record<string, unknown>): string {
    const variants = recordValue(source.variants);
    const imageVariants = recordValue(source.imageVariants);
    const entries = Object.entries(Object.keys(variants).length > 0 ? variants : imageVariants);
    const pairs: Array<{ descriptor: string; url: string }> = [];
    for (const [key, value] of entries) {
        const descriptor = variantDescriptor(key);
        const url = safeUrl(value);
        if (descriptor === null || url === null) {
            continue;
        }
        pairs.push({ descriptor, url });
    }

    return pairs
        .sort((a, b) => parseFloat(a.descriptor) - parseFloat(b.descriptor))
        .map((pair) => `${pair.url} ${pair.descriptor}`)
        .join(', ');
}

/** Mirrors the public renderer's video MIME inference. */
function videoSourceType(mimeType: unknown, url: string): string | undefined {
    const declared = typeof mimeType === 'string' ? mimeType.trim().toLowerCase() : '';
    if (/^video\/[a-z0-9][a-z0-9.+-]{0,20}$/.test(declared)) {
        return declared;
    }
    const path = (() => {
        try {
            return new URL(url, window.location.origin).pathname.toLowerCase();
        } catch {
            return '';
        }
    })();
    const extension = path.split('.').pop() ?? '';
    const inferred: Record<string, string> = {
        mp4: 'video/mp4', m4v: 'video/mp4', webm: 'video/webm',
        ogv: 'video/ogg', ogg: 'video/ogg', mov: 'video/quicktime',
    };

    return inferred[extension];
}

const FIT_VALUES = ['contain', 'cover', 'fill', 'none', 'scale-down'];

function fitFor(node: PageNode, item: Record<string, unknown> = {}): string {
    for (const candidate of [node.styles.objectFit, node.props.fit, item.fit]) {
        const fit = typeof candidate === 'string' ? candidate.toLowerCase() : '';
        if (FIT_VALUES.includes(fit)) {
            return fit;
        }
    }

    return 'cover';
}

interface EditableTextProps {
    value: string;
    placeholder?: string;
    canEdit: boolean;
    multiline?: boolean;
    className?: string;
    label: string;
    onCommit(value: string): void;
}

function EditableText({ value, placeholder = '', canEdit, multiline = false, className = '', label, onCommit }: EditableTextProps) {
    const [editing, setEditing] = useState(false);
    const [draft, setDraft] = useState(value);
    const committedRef = useRef(false);

    useEffect(() => {
        if (!editing) {
            setDraft(value);
        }
    }, [value, editing]);

    const begin = (): void => {
        if (!canEdit) {
            return;
        }
        committedRef.current = false;
        setDraft(value);
        setEditing(true);
    };

    const commit = (): void => {
        if (committedRef.current) {
            return;
        }
        committedRef.current = true;
        setEditing(false);
        if (draft !== value) {
            onCommit(draft);
        }
    };

    const cancel = (): void => {
        if (committedRef.current) {
            return;
        }
        committedRef.current = true;
        setDraft(value);
        setEditing(false);
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLInputElement | HTMLTextAreaElement>): void => {
        event.stopPropagation();
        if (event.key === 'Escape') {
            event.preventDefault();
            cancel();

            return;
        }
        if (((event.ctrlKey || event.metaKey) && event.key === 'Enter') || (!multiline && event.key === 'Enter')) {
            event.preventDefault();
            commit();
        }
    };

    if (editing) {
        const shared = {
            className: `ed-inline-edit ${multiline ? 'ed-inline-edit--multiline' : ''}`,
            value: draft,
            'aria-label': label,
            autoFocus: true,
            onChange: (event: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setDraft(event.target.value),
            onBlur: commit,
            onKeyDown: handleKeyDown,
            onPointerDown: (event: ReactPointerEvent<HTMLInputElement | HTMLTextAreaElement>) => event.stopPropagation(),
        };
        return multiline ? <textarea {...shared} rows={3} /> : <input {...shared} type="text" />;
    }

    return (
        <button
            type="button"
            className={`ed-inline-text${canEdit ? ' is-editable' : ''} ${className}`.trim()}
            title={canEdit ? 'Двойной щелчок или Enter — редактировать' : undefined}
            aria-label={`${label}: ${value || placeholder}`}
            onDoubleClick={begin}
            onClick={(event) => event.stopPropagation()}
            onPointerDown={(event) => event.stopPropagation()}
            onKeyDown={(event) => {
                event.stopPropagation();
                if (event.key === 'Enter') {
                    event.preventDefault();
                    begin();
                }
            }}
        >
            {value === '' ? <span className="ed-inline-text__placeholder">{placeholder}</span> : value}
        </button>
    );
}

function Placeholder({ node, label }: { node: PageNode; label: string }) {
    return (
        <div className="ed-pv-placeholder">
            <Icon name={node.type === 'image' || node.type === 'gallery' || node.type === 'slider' ? 'upload' : 'grip'} />
            <span>{label}</span>
        </div>
    );
}

function PreviewDetails({ summary, initiallyOpen = false, children }: { summary: ReactNode; initiallyOpen?: boolean; children: ReactNode }) {
    const [open, setOpen] = useState(initiallyOpen);

    return (
        <details className="ed-pv-accordion__item" open={open} onToggle={(event) => setOpen(event.currentTarget.open)}>
            <summary>{summary}</summary>
            <div className="ed-pv-accordion__body">{children}</div>
        </details>
    );
}

export function NodePreview({ node, device = 'desktop', canEdit = false, onEditText, compact = false }: NodePreviewProps) {
    const props = node.props;
    const style = previewStyle(node, device);
    const editable = canEdit && !node.locked && typeof onEditText === 'function';
    const edit = (key: string) => (value: string): void => onEditText?.(node.id, key, value);
    const hasHtml = typeof props.html === 'string' && plainText(props.html) !== '';
    const background = recordValue(props.background);
    const backgroundUrl = background.type === 'image' ? safeUrl(background.imageUrl) : null;
    const common = `ed-pv ed-pv--${node.type}${compact ? ' is-compact' : ''}`;

    let body: ReactNode = null;

    switch (node.type) {
        case 'heading': {
            const rawLevel = numberValue(props.level, 2);
            const level = rawLevel === 3 ? 3 : rawLevel === 4 ? 4 : 2;
            const Tag = level === 3 ? 'h3' : level === 4 ? 'h4' : 'h2';
            body = (
                <Tag className={`ed-pv-heading ed-pv-heading--${level}`}>
                    <EditableText value={textValue(props)} placeholder="Заголовок" canEdit={editable} label="Текст заголовка" onCommit={edit('content')} />
                </Tag>
            );
            break;
        }
        case 'text':
            body = (
                <p className="ed-pv-text">
                    <EditableText value={textValue(props)} placeholder="Текстовый блок" canEdit={editable} multiline label="Текст" onCommit={edit('content')} />
                </p>
            );
            break;
        case 'quote':
            body = (
                <blockquote className="ed-pv-quote">
                    <EditableText value={textValue(props)} placeholder="Цитата" canEdit={editable} multiline label="Цитата" onCommit={edit('content')} />
                    {typeof props.cite === 'string' && props.cite !== '' ? (
                        <cite className="ed-pv-cite">
                            <EditableText value={plainText(props.cite)} canEdit={editable} label="Автор цитаты" onCommit={edit('cite')} />
                        </cite>
                    ) : null}
                </blockquote>
            );
            break;
        case 'list': {
            const items = itemArray(props.items);
            const ordered = props.ordered === true;
            const ListTag = ordered ? 'ol' : 'ul';
            const bodyText = textValue(props);
            body = (
                <div className="ed-pv-list">
                    {bodyText !== '' ? <p className="ed-pv-text">{bodyText}</p> : null}
                    {items.length > 0 ? (
                        <ListTag className={ordered ? 'is-ordered' : ''}>
                            {items.map((item, index) => (
                                <li key={index}>
                                    {textValue(item) || `Пункт ${index + 1}`}
                                </li>
                            ))}
                        </ListTag>
                    ) : !bodyText ? <Placeholder node={node} label="Пустой список" /> : null}
                </div>
            );
            break;
        }
        case 'callout': {
            const tone = typeof props.tone === 'string' && ['info', 'success', 'warning', 'danger'].includes(props.tone) ? props.tone : 'info';
            body = (
                <aside className={`ed-pv-callout ed-pv-callout--${tone}`} role="note">
                    <div className="ed-pv-callout__head">
                        <Icon name={tone === 'danger' ? 'alert' : 'info'} />
                        <strong>
                            <EditableText value={plainText(props.title)} placeholder="Выноска" canEdit={editable} label="Заголовок выноски" onCommit={edit('title')} />
                        </strong>
                        <span className="ed-pv-tone">{tone}</span>
                    </div>
                    <EditableText value={textValue(props)} placeholder="Важная информация" canEdit={editable} multiline label="Текст выноски" onCommit={edit('content')} />
                </aside>
            );
            break;
        }
        case 'image': {
            const src = safeUrl(props.src ?? props.imageUrl);
            const fit = fitFor(node);
            const srcset = srcsetFor(props);
            const radius = Math.max(0, Math.min(64, numberValue(props.radius, 0)));
            body = (
                <figure className={`ed-pv-image ed-pv-image--${fit}`}>
                    {src ? (
                        <img
                            src={src}
                            srcSet={srcset === '' ? undefined : srcset}
                            sizes="(max-width: 639px) 100vw, 720px"
                            alt={plainText(props.alt)}
                            loading="lazy"
                            style={{ objectFit: fit as CSSProperties['objectFit'], borderRadius: `${radius}px` }}
                        />
                    ) : <Placeholder node={node} label="Выберите изображение в инспекторе" />}
                    {plainText(props.caption) !== '' ? <figcaption>{plainText(props.caption)}</figcaption> : null}
                </figure>
            );
            break;
        }
        case 'gallery':
        case 'slider': {
            const items = itemArray(props.slides ?? props.items);
            const columns = Math.max(1, Math.min(6, numberValue(props.columns, 2)));
            body = (
                <div className={`ed-pv-gallery${node.type === 'slider' ? ' is-slider' : ''}`} style={node.type === 'gallery' ? { gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` } : undefined}>
                    {items.length > 0 ? items.map((item, index) => {
                        const src = safeUrl(item.src ?? item.imageUrl ?? item.url);
                        const srcset = srcsetFor(item);
                        const itemFit = fitFor(node, item);
                        const itemRadius = Math.max(0, Math.min(64, numberValue(item.radius, numberValue(props.radius, 0))));
                        return (
                            <figure key={index} className={`ed-pv-gallery__item ed-pv-gallery__item--${itemFit}`}>
                                {src ? (
                                    <img
                                        src={src}
                                        srcSet={srcset === '' ? undefined : srcset}
                                        sizes="(max-width: 639px) 100vw, (max-width: 1023px) 50vw, 33vw"
                                        alt={plainText(item.alt)}
                                        loading="lazy"
                                        style={{ objectFit: itemFit as CSSProperties['objectFit'], borderRadius: `${itemRadius}px` }}
                                    />
                                ) : <Placeholder node={node} label={`Слайд ${index + 1}`} />}
                                {plainText(item.caption) !== '' ? <figcaption>{plainText(item.caption)}</figcaption> : null}
                            </figure>
                        );
                    }) : <Placeholder node={node} label="Добавьте изображения в инспекторе" />}
                </div>
            );
            if (plainText(props.caption) !== '') {
                body = <>{body}<p className="ed-pv-caption">{plainText(props.caption)}</p></>;
            }
            break;
        }
        case 'video': {
            const rawSrc = typeof props.src === 'string' ? props.src : '';
            const embedCandidate = embedPreviewUrl(props.embedUrl) ?? embedPreviewUrl(rawSrc);
            const localSrc = embedCandidate === null ? safeUrl(rawSrc) : null;
            const poster = safeUrl(props.poster);
            const variants = recordValue(props.variants);
            const sourceUrls = localSrc === null ? [] : Array.from(new Set([
                localSrc,
                ...(['sd', 'hd'] as const).map((key) => safeUrl(variants[key])).filter((url): url is string => url !== null),
            ]));
            const sources = sourceUrls.map((url) => ({ url, type: videoSourceType(props.mimeType, url) }));
            body = (
                <div className="ed-pv-video">
                    {embedCandidate !== null && isEmbedHost(embedCandidate) ? (
                        <iframe src={embedCandidate} title={plainText(props.title) || 'Видео'} loading="lazy" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
                    ) : sources.length > 0 ? (
                        <div className="ed-pv-video__frame">
                            <video poster={poster ?? undefined} controls preload="none" aria-label={plainText(props.title) || 'Видео'}>
                                {sources.map((source) => <source key={source.url} src={source.url} type={source.type} />)}
                            </video>
                            <span className="ed-pv-play" aria-hidden="true"><Icon name="play" /></span>
                        </div>
                    ) : <Placeholder node={node} label="Выберите видео или вставьте embed-ссылку" />}
                    {plainText(props.caption) !== '' ? <p className="ed-pv-caption">{plainText(props.caption)}</p> : null}
                </div>
            );
            break;
        }
        case 'audio': {
            const src = safeUrl(props.src);
            body = (
                <div className="ed-pv-audio">
                    {src ? <audio src={src} controls={props.controls !== false} preload="none" aria-label="Аудио" /> : <Placeholder node={node} label="Выберите аудиофайл" />}
                    {plainText(props.caption) !== '' ? <p className="ed-pv-caption">{plainText(props.caption)}</p> : null}
                </div>
            );
            break;
        }
        case 'document': {
            const src = safeUrl(props.src);
            const files = itemArray(props.files);
            const label = plainText(props.label) || 'Скачать документ';
            const buttonContent = <><Icon name="upload" />{label}</>;
            body = (
                <div className="ed-pv-document">
                    {src ? (
                        <a className="ed-pv-button ed-pv-button--secondary" href={src} target="_blank" rel="noopener noreferrer">{buttonContent}</a>
                    ) : (
                        <span className="ed-pv-button ed-pv-button--secondary is-disabled">{buttonContent}</span>
                    )}
                    {files.map((file, index) => {
                        const fileHref = safeUrl(file.src ?? file.url ?? file.href);
                        const fileLabel = plainText(file.label ?? file.title ?? file.text) || `Файл ${index + 1}`;

                        return fileHref ? (
                            <a key={index} className="ed-pv-document__file" href={fileHref} target="_blank" rel="noopener noreferrer">{fileLabel}</a>
                        ) : (
                            <span key={index} className="ed-pv-document__file">{fileLabel}</span>
                        );
                    })}
                    {plainText(props.caption) !== '' ? <p className="ed-pv-caption">{plainText(props.caption)}</p> : null}
                </div>
            );
            break;
        }
        case 'button': {
            const variant = typeof props.variant === 'string' && ['primary', 'secondary', 'accent', 'ghost'].includes(props.variant) ? props.variant : 'primary';
            const label = plainText(props.label) || plainText(props.text) || 'Подробнее';
            const href = safeUrl(props.href ?? props.url);
            body = (
                <div className="ed-pv-button-wrap">
                    <span className={`ed-pv-button ed-pv-button--${variant}`}>
                        {plainText(props.icon) ? <span aria-hidden="true">{plainText(props.icon)}</span> : null}
                        <EditableText value={label} canEdit={editable} label="Текст кнопки" onCommit={edit('label')} />
                        {props.targetBlank === true ? <span aria-hidden="true" className="ed-pv-external">↗</span> : null}
                    </span>
                    <span className="ed-pv-href">{href ?? 'ссылка не задана'}</span>
                </div>
            );
            break;
        }
        case 'card': {
            body = (
                <article className="ed-pv-card">
                    {plainText(props.icon) ? <span className="ed-pv-card__icon" aria-hidden="true">{plainText(props.icon)}</span> : null}
                    <h3 className="ed-pv-card__title">
                        {safeUrl(props.href) ? (
                            <a href={safeUrl(props.href) ?? undefined} target="_blank" rel="noopener noreferrer">
                                <EditableText value={plainText(props.title)} placeholder="Карточка" canEdit={editable} label="Заголовок карточки" onCommit={edit('title')} />
                            </a>
                        ) : (
                            <EditableText value={plainText(props.title)} placeholder="Карточка" canEdit={editable} label="Заголовок карточки" onCommit={edit('title')} />
                        )}
                    </h3>
                    {plainText(props.subtitle) !== '' ? <p className="ed-pv-card__subtitle"><EditableText value={plainText(props.subtitle)} canEdit={editable} label="Подзаголовок карточки" onCommit={edit('subtitle')} /></p> : null}
                    <EditableText value={textValue(props)} placeholder="Краткое описание" canEdit={editable} multiline label="Текст карточки" onCommit={edit('content')} />
                    {safeUrl(props.href) ? <span className="ed-pv-href">{safeUrl(props.href)}</span> : null}
                </article>
            );
            break;
        }
        case 'accordion': {
            const items = itemArray(props.items);
            body = (
                <div className="ed-pv-accordion">
                    {plainText(props.title) !== '' || editable ? (
                        <PreviewDetails
                            key="accordion-root"
                            initiallyOpen
                            summary={<EditableText value={plainText(props.title)} placeholder="Заголовок аккордеона" canEdit={editable} label="Заголовок аккордеона" onCommit={edit('title')} />}
                        >
                            {textValue(props) || 'Содержимое аккордеона'}
                        </PreviewDetails>
                    ) : null}
                    {items.map((item, index) => (
                        <PreviewDetails key={index} summary={plainText(item.title) || plainText(item.text) || `Пункт ${index + 1}`}>
                            {plainText(item.content ?? item.text) || 'Ответ'}
                        </PreviewDetails>
                    ))}
                </div>
            );
            break;
        }
        case 'divider': {
            const vertical = props.orientation === 'vertical';
            body = (
                <div className={`ed-pv-divider${vertical ? ' is-vertical' : ''}`} role="separator" aria-orientation={vertical ? 'vertical' : 'horizontal'}>
                    {!vertical && plainText(props.label) !== '' ? (
                        <EditableText value={plainText(props.label)} canEdit={editable} label="Подпись разделителя" onCommit={edit('label')} />
                    ) : null}
                </div>
            );
            break;
        }
        case 'icon': {
            const name = typeof props.name === 'string' ? props.name.toLowerCase() : 'info';
            const size = Math.max(12, Math.min(72, numberValue(props.size, 24)));
            body = (
                <div className="ed-pv-icon-wrap">
                    <span className="ed-pv-icon" style={{ color: safeColor(props.color, '#0A4093'), fontSize: `${size}px` }} aria-hidden="true">
                        {ICON_GLYPHS[name] ?? '•'}
                    </span>
                    <EditableText value={plainText(props.label) || name} canEdit={editable} label="Подпись иконки" onCommit={edit('label')} />
                </div>
            );
            break;
        }
        case 'spacer':
            body = <div className="ed-pv-spacer" style={{ height: `${Math.max(4, Math.min(400, numberValue(props.height, 32)))}px` }} aria-hidden="true"><span>{numberValue(props.height, 32)} px</span></div>;
            break;
        case 'map': {
            const src = safeUrl(props.src);
            body = (
                <div className="ed-pv-map">
                    {src ? <iframe src={src} title={plainText(props.title) || 'Карта'} loading="lazy" referrerPolicy="strict-origin-when-cross-origin" /> : <Placeholder node={node} label="Карта проезда" />}
                    <div className="ed-pv-map__caption">
                        <EditableText value={plainText(props.address)} placeholder="Адрес" canEdit={editable} label="Адрес на карте" onCommit={edit('address')} />
                        {plainText(props.title) !== '' && plainText(props.title) !== plainText(props.address) ? <span className="ed-pv-caption">{plainText(props.title)}</span> : null}
                    </div>
                </div>
            );
            break;
        }
        case 'embed': {
            const rawSrc = safeUrl(props.embedUrl) ?? safeUrl(props.src);
            const src = embedPreviewUrl(props.embedUrl)
                ?? embedPreviewUrl(props.src)
                ?? (rawSrc !== null && isEmbedHost(rawSrc) ? rawSrc : null);
            const aspect = /^\d{1,2}\s*\/\s*\d{1,2}$/.test(plainText(props.aspect)) ? plainText(props.aspect).replace(/\s/g, '') : '16/9';
            body = (
                <div className="ed-pv-embed">
                    {src && isEmbedHost(src) ? (
                        <iframe src={src} title={plainText(props.title) || 'Встроенный материал'} style={{ aspectRatio: aspect }} loading="lazy" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
                    ) : (
                        <div className="ed-pv-embed__placeholder" style={{ aspectRatio: aspect }}>
                            <Icon name="external" />
                            <span>{plainText(props.title) || 'Встроенный материал'}</span>
                            <small>{rawSrc ?? 'embed-ссылка не задана'}</small>
                        </div>
                    )}
                </div>
            );
            break;
        }
        default: {
            const title = textValue({ content: props.title });
            body = (
                <div className="ed-pv-container">
                    {title !== '' ? (
                        <h2 className="ed-pv-container__title">
                            <EditableText value={title} canEdit={editable} label="Заголовок секции" onCommit={edit('title')} />
                        </h2>
                    ) : <span className="ed-pv-container__type">{node.name}</span>}
                    {node.children.length === 0 ? <span className="ed-pv-container__hint">Перетащите сюда блоки</span> : null}
                </div>
            );
            break;
        }
    }

    return (
        <div className={common} style={style} data-node-type={node.type}>
            {backgroundUrl !== null ? (
                <>
                    <img className="ed-pv-bg-image" src={backgroundUrl} alt="" aria-hidden="true" loading="lazy" />
                    {numberValue(background.overlayOpacity, 0) > 0 ? (
                        <span
                            className="ed-pv-bg-overlay"
                            style={{
                                backgroundColor: safeColor(background.overlayColor, '#0A4093'),
                                opacity: Math.max(0, Math.min(1, numberValue(background.overlayOpacity, 0))),
                            }}
                            aria-hidden="true"
                        />
                    ) : null}
                </>
            ) : null}
            {body}
            {hasHtml ? <span className="ed-pv-html-hint">HTML sanitized on publish</span> : null}
        </div>
    );
}
