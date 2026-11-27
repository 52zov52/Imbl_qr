import { createContext, useContext, useEffect, useId, useRef, useState, type KeyboardEvent as ReactKeyboardEvent, type ReactNode } from 'react';
import type { Device, NodeType, PageDocument, PageNode, ResponsiveKey, StyleValue } from '../types';
import { DEVICE_LABELS, isValidVariantKey, makeId, MAX_LIST_ITEMS, MAX_VARIANTS, numberValue, plainText, safeColor } from '../types';
import { nodeTypeLabel, type CoalesceMeta, type NodePatch } from '../store';
import { Icon } from './Toolbar';
import { NumberField } from './NumberField';

export interface InspectorProps {
    document: PageDocument;
    node: PageNode;
    device: Device;
    canEdit: boolean;
    onUpdateNode(id: string, patch: NodePatch): void;
    onRename(id: string, name: string, coalesce?: CoalesceMeta): void;
    onToggleVisible(id: string): void;
    onToggleLock(id: string): void;
    onSetBackground(patch: Partial<PageDocument['background']>, coalesce?: CoalesceMeta): void;
    onSetSeo(patch: Partial<PageDocument['seo']>, coalesce?: CoalesceMeta): void;
    onSetCanvas(patch: Partial<PageDocument['canvas']>, coalesce?: CoalesceMeta): void;
    onSetDevice(device: Device): void;
    onOpenMedia(path: string): void;
}

const MediaPickContext = createContext<(path: string) => void>(() => undefined);

type Tab = 'content' | 'style' | 'responsive' | 'settings';
type FieldKind = 'number' | 'color' | 'enum' | 'boolean' | 'url' | 'font' | 'text';
type PropFieldKind = 'text' | 'multiline' | 'html' | 'number' | 'boolean' | 'url' | 'enum' | 'color' | 'list' | 'variants' | 'background' | 'scale';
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
const HTML_HINT = 'HTML будет санитизирован и показан в безопасном виде.';

/** Concise help for every content field; explicit field hints still win. */
const FIELD_HINTS: Record<string, string> = {
    background: 'Фон всего блока. Пустой фон использует оформление страницы.',
    title: 'Видимый заголовок блока.',
    content: 'Основной текст блока. Обычный текст и HTML исключают друг друга.',
    html: HTML_HINT,
    level: 'Выберите уровень заголовка для структуры страницы.',
    cite: 'Имя автора или источник цитаты.',
    items: 'Элементы списка, слайды или вопросы. Порядок можно менять стрелками.',
    slides: 'Запасной список слайдов. Используется, если основной список пуст.',
    files: 'Дополнительные файлы для скачивания.',
    ordered: 'Включите нумерацию вместо маркеров.',
    tone: 'Цветовая подсказка важности выноски.',
    src: 'Файл или адрес, который используется блоком.',
    imageUrl: 'Запасной адрес изображения, если основной файл не задан.',
    alt: 'Короткое описание для посетителей с экранным диктором.',
    caption: 'Подпись, которая отображается под блоком.',
    fit: 'Выберите, как картинка заполняет рамку. Стиль «Заполнение изображения» действует только если здесь ничего не выбрано.',
    radius: 'Закругление углов в пикселях.',
    width: 'Ширина на странице в пикселях.',
    height: 'Высота на странице в пикселях.',
    loading: '«Сразу» ускоряет показ, «При прокрутке» экономит трафик.',
    variants: 'Разные размеры одного изображения. Ключ — ширина (320), кратность экрана (2x, 1.5x) или качество (sd, hd).',
    imageVariants: 'Запасные размеры изображения с такими же ключами, как основной список.',
    href: 'Адрес перехода. Разрешены http(s), mailto:, tel: и пути с «/».',
    url: 'Дополнительный адрес, если основная ссылка не задана.',
    columns: 'Сколько изображений стоит в одном ряду.',
    poster: 'Кадр, который виден до начала воспроизведения.',
    provider: 'Выберите «Свой файл» или сервис, откуда берётся видео.',
    mimeType: 'Тип видеофайла, например video/mp4. Определяется автоматически.',
    controls: 'Показывать стандартные элементы управления аудио.',
    label: 'Видимая подпись элемента или текст кнопки.',
    text: 'Запасной текст, если основная подпись пуста.',
    variant: 'Внешний вид кнопки.',
    targetBlank: 'Открывать ссылку в новой вкладке.',
    icon: 'Символ из списка или короткая подпись рядом.',
    name: 'Название символа, например arrow, check, star.',
    size: 'Размер символа в пикселях.',
    color: 'Цвет символа или текста.',
    subtitle: 'Дополнительная строка под заголовком.',
    orientation: 'Горизонтальная или вертикальная линия.',
    address: 'Адрес, показанный рядом с картой.',
    aspect: 'Пропорции окна, например 16/9.',
    scale: 'Ширина медиа в процентах от доступного места. Быстрые кнопки меняют размер сразу.',
};

/** Concise help for every common style control. */
const STYLE_HINTS: Record<string, string> = {
    width: 'Ширина блока в пикселях.',
    height: 'Фиксированная высота блока в пикселях.',
    minHeight: 'Блок не будет короче этого значения.',
    maxWidth: 'Ограничивает максимальную ширину блока.',
    top: 'Сдвиг вниз при относительном позиционировании.',
    right: 'Сдвиг влево при относительном позиционировании.',
    bottom: 'Сдвиг вверх при относительном позиционировании.',
    left: 'Сдвиг вправо при относительном позиционировании.',
    flex: 'Коэффициент роста и сжатия внутри flex-контейнера.',
    flexGrow: 'Какую долю свободного места занимает блок.',
    flexShrink: 'Насколько блок сжимается при нехватке места.',
    gridColumns: 'Число равных колонок, от 1 до 6.',
    opacity: 'Прозрачность от 0 до 1.',
    padding: 'Отступ от границы до содержимого со всех сторон.',
    paddingTop: 'Внутренний отступ сверху.',
    paddingRight: 'Внутренний отступ справа.',
    paddingBottom: 'Внутренний отступ снизу.',
    paddingLeft: 'Внутренний отступ слева.',
    margin: 'Внешний отступ со всех сторон.',
    marginTop: 'Внешний отступ сверху.',
    marginRight: 'Внешний отступ справа.',
    marginBottom: 'Внешний отступ снизу.',
    marginLeft: 'Внешний отступ слева.',
    gap: 'Промежуток между дочерними элементами.',
    rowGap: 'Промежуток между строками.',
    columnGap: 'Промежуток между колонками.',
    borderRadius: 'Радиус скругления углов.',
    borderWidth: 'Толщина границы в пикселях.',
    borderStyle: 'Вид линии границы.',
    fontSize: 'Размер текста в пикселях.',
    lineHeight: 'Расстояние между строками.',
    letterSpacing: 'Расстояние между буквами.',
    color: 'Цвет текста.',
    fontFamily: 'Шрифт текста.',
    fontWeight: 'Насыщенность шрифта.',
    fontStyle: 'Обычное начертание или курсив.',
    textAlign: 'Выравнивание текста.',
    textDecoration: 'Подчёркивание или перечёркивание.',
    display: 'Способ отображения блока в потоке.',
    flexDirection: 'Направление расположения элементов.',
    flexWrap: 'Разрешить перенос элементов на новую строку.',
    alignItems: 'Выравнивание элементов поперёк главной оси.',
    justifyContent: 'Распределение элементов вдоль главной оси.',
    overflow: 'Что делать с содержимым, выходящим за границы.',
    position: 'Потоковое, относительное или абсолютное позиционирование.',
    backgroundColor: 'Цвет под текстом блока.',
    borderColor: 'Цвет линии границы.',
    boxShadow: 'Добавить мягкую тень вокруг блока.',
    boxShadowColor: 'Цвет тени.',
    blur: 'Размытие фона от 0 до 40 пикселей.',
    backgroundImage: URL_HINT,
    backgroundSize: 'Как изображение заполняет блок.',
    backgroundRepeat: 'Повторять ли фоновое изображение.',
    backgroundPosition: 'Положение фонового изображения.',
    objectFit: 'Как заполнить рамку изображением.',
};

const RESPONSIVE_LABELS: Record<string, { label: string; hint: string }> = {
    x: { label: 'Смещение по горизонтали, px', hint: 'Положительное значение — вправо.' },
    y: { label: 'Смещение по вертикали, px', hint: 'Положительное значение — вниз.' },
    w: { label: 'Ширина блока, px', hint: 'Оставьте пустым, чтобы использовать ширину по умолчанию.' },
    h: { label: 'Высота блока, px', hint: 'Оставьте пустым, чтобы использовать высоту по содержимому.' },
    fontSize: { label: 'Размер шрифта, px', hint: 'Переопределяет размер текста для выбранного устройства.' },
    textAlign: { label: 'Выравнивание текста', hint: 'Переопределяет выравнивание для выбранного устройства.' },
    padding: { label: 'Внутренний отступ, px', hint: 'Отступ от границы блока до его содержимого.' },
    width: { label: 'Ширина элемента, px', hint: 'Ограничивает ширину содержимого внутри блока.' },
    height: { label: 'Высота элемента, px', hint: 'Задаёт фиксированную высоту содержимого.' },
};

function coalesceFor(key: string): CoalesceMeta {
    return { coalesceKey: key, coalesceAt: Date.now() };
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
    borderStyle: ['solid', 'dashed', 'dotted', 'none'],
};

const OPTION_LABELS: Record<string, string> = {
    block: 'Блок', flex: 'Flex-контейнер', grid: 'Сетка', 'inline-flex': 'Строка (flex)',
    'inline-block': 'Строка', none: 'Без оформления / скрыть',
    row: 'По строке', 'row-reverse': 'По строке, справа налево',
    column: 'По столбцу', 'column-reverse': 'По столбцу, снизу вверх',
    wrap: 'Переносить', nowrap: 'В одну строку',
    'flex-start': 'В начало', center: 'По центру', 'flex-end': 'В конец',
    stretch: 'Растянуть', baseline: 'По базовой линии',
    'space-between': 'Между элементами', 'space-around': 'Вокруг элементов', 'space-evenly': 'Равномерно',
    left: 'По левому краю', right: 'По правому краю', justify: 'По ширине',
    '300': 'Лёгкий (300)', '400': 'Обычный (400)', '500': 'Средний (500)',
    '600': 'Полужирный (600)', '700': 'Жирный (700)', '800': 'Очень жирный (800)', '900': 'Максимально жирный (900)',
    normal: 'Обычное', italic: 'Курсив',
    underline: 'Подчёркнутый', 'line-through': 'Перечёркнутый',
    visible: 'Видно', hidden: 'Скрыто', auto: 'Автоматически', scroll: 'Со скроллом',
    static: 'Потоковое', relative: 'Относительное', absolute: 'Абсолютное',
    cover: 'Заполнить и обрезать', contain: 'Вписать целиком', fill: 'Растянуть',
    'scale-down': 'Уменьшить при необходимости',
    'no-repeat': 'Не повторять', repeat: 'Повторять',
    'repeat-x': 'Повторять по горизонтали', 'repeat-y': 'Повторять по вертикали',
    top: 'Сверху', bottom: 'Снизу', 'top left': 'Слева сверху', 'top right': 'Справа сверху',
    'bottom left': 'Слева снизу', 'bottom right': 'Справа снизу',
    solid: 'Сплошная', dashed: 'Пунктирная', dotted: 'Точечная',
    info: 'Информация', success: 'Успех', warning: 'Внимание', danger: 'Опасность',
    primary: 'Основная', secondary: 'Второстепенная', accent: 'Акцентная', ghost: 'Прозрачная',
    horizontal: 'Горизонтальный', vertical: 'Вертикальный',
    local: 'Свой файл', youtube: 'YouTube', vimeo: 'Vimeo', rutube: 'Rutube', vk: 'ВКонтакте',
    eager: 'Сразу', lazy: 'При прокрутке',
    '2': 'Заголовок 2-го уровня', '3': 'Заголовок 3-го уровня', '4': 'Заголовок 4-го уровня',
    sd: 'Стандартное качество', hd: 'Высокое качество',
};

const CONTEXT_OPTION_LABELS: Record<string, Record<string, string>> = {
    objectFit: { none: 'Без масштабирования' },
    display: { none: 'Скрыть блок' },
    borderStyle: { none: 'Нет границы' },
    textDecoration: { none: 'Без подчёркивания' },
    backgroundSize: { auto: 'Как есть' },
    overflow: { visible: 'Без обрезки' },
};

function optionLabel(fieldKey: string, value: string): string {
    return CONTEXT_OPTION_LABELS[fieldKey]?.[value] ?? OPTION_LABELS[value] ?? value;
}

const STYLE_GROUPS: Array<{ label: string; fields: StyleField[] }> = [
    {
        label: 'Размер и позиция',
        fields: [
            { key: 'width', label: 'Ширина', kind: 'number' },
            { key: 'height', label: 'Высота', kind: 'number' },
            { key: 'minHeight', label: 'Мин. высота', kind: 'number' },
            { key: 'maxWidth', label: 'Максимальная ширина', kind: 'number' },
            { key: 'top', label: 'Отступ сверху', kind: 'number' },
            { key: 'right', label: 'Отступ справа', kind: 'number' },
            { key: 'bottom', label: 'Отступ снизу', kind: 'number' },
            { key: 'left', label: 'Отступ слева', kind: 'number' },
            { key: 'flex', label: 'Коэффициент размера', kind: 'number' },
            { key: 'flexGrow', label: 'Рост при расширении', kind: 'number' },
            { key: 'flexShrink', label: 'Сжатие при нехватке места', kind: 'number' },
            { key: 'gridColumns', label: 'Количество колонок', kind: 'number' },
            { key: 'opacity', label: 'Прозрачность (0–1)', kind: 'number' },
        ],
    },
    {
        label: 'Отступы и границы',
        fields: [
            { key: 'padding', label: 'Внутренний отступ', kind: 'number' },
            { key: 'paddingTop', label: 'Внутренний отступ сверху', kind: 'number' },
            { key: 'paddingRight', label: 'Внутренний отступ справа', kind: 'number' },
            { key: 'paddingBottom', label: 'Внутренний отступ снизу', kind: 'number' },
            { key: 'paddingLeft', label: 'Внутренний отступ слева', kind: 'number' },
            { key: 'margin', label: 'Внешний отступ', kind: 'number' },
            { key: 'marginTop', label: 'Внешний отступ сверху', kind: 'number' },
            { key: 'marginRight', label: 'Внешний отступ справа', kind: 'number' },
            { key: 'marginBottom', label: 'Внешний отступ снизу', kind: 'number' },
            { key: 'marginLeft', label: 'Внешний отступ слева', kind: 'number' },
            { key: 'gap', label: 'Промежуток между элементами', kind: 'number' },
            { key: 'rowGap', label: 'Промежуток между строками', kind: 'number' },
            { key: 'columnGap', label: 'Промежуток между колонками', kind: 'number' },
            { key: 'borderRadius', label: 'Радиус', kind: 'number' },
            { key: 'borderWidth', label: 'Толщина границы', kind: 'number' },
            { key: 'borderStyle', label: 'Стиль границы', kind: 'enum', options: ENUMS.borderStyle },
        ],
    },
    {
        label: 'Типографика',
        fields: [
            { key: 'fontSize', label: 'Размер шрифта', kind: 'number' },
            { key: 'lineHeight', label: 'Межстрочный интервал', kind: 'number' },
            { key: 'letterSpacing', label: 'Межбуквенный интервал', kind: 'number' },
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
            { key: 'display', label: 'Отображение', kind: 'enum', options: ENUMS.display },
            { key: 'flexDirection', label: 'Направление элементов', kind: 'enum', options: ENUMS.flexDirection },
            { key: 'flexWrap', label: 'Перенос строк', kind: 'enum', options: ENUMS.flexWrap },
            { key: 'alignItems', label: 'Выравнивание по поперечной оси', kind: 'enum', options: ENUMS.alignItems },
            { key: 'justifyContent', label: 'Распределение по главной оси', kind: 'enum', options: ENUMS.justifyContent },
            { key: 'overflow', label: 'Переполнение', kind: 'enum', options: ENUMS.overflow },
            { key: 'position', label: 'Позиционирование', kind: 'enum', options: ENUMS.position },
        ],
    },
    {
        label: 'Оформление и медиа',
        fields: [
            { key: 'backgroundColor', label: 'Цвет фона', kind: 'color' },
            { key: 'borderColor', label: 'Цвет границы', kind: 'color' },
            { key: 'boxShadow', label: 'Тень', kind: 'boolean' },
            { key: 'boxShadowColor', label: 'Цвет тени', kind: 'color' },
            { key: 'blur', label: 'Размытие фона', kind: 'number' },
            { key: 'backgroundImage', label: 'Фоновое изображение', kind: 'url' },
            { key: 'backgroundSize', label: 'Размер фона', kind: 'enum', options: ENUMS.backgroundSize },
            { key: 'backgroundRepeat', label: 'Повтор фона', kind: 'enum', options: ENUMS.backgroundRepeat },
            { key: 'backgroundPosition', label: 'Позиция фона', kind: 'enum', options: ENUMS.backgroundPosition },
            { key: 'objectFit', label: 'Заполнение изображения', kind: 'enum', options: ENUMS.objectFit },
        ],
    },
];

const BACKGROUND_FIELD: PropField = { key: 'background', label: 'Фон блока', kind: 'background' };
const FIT_HINT = 'Выберите, как картинка заполняет рамку. Настройка «Заполнение изображения» в стилях действует только если здесь ничего не выбрано.';
const VARIANT_HINT = 'Разные размеры одного изображения. Ключ — ширина в пикселях (320), кратность экрана (2x, 1.5x) или качество (sd, hd).';
const SLIDER_HINT = 'Основной список слайдов. Если он пуст, используется запасной список «Слайды (старый формат)».';
const HTML_HINT_FIELD: PropField = { key: 'html', label: 'Расширенный текст (HTML)', kind: 'html', hint: HTML_HINT };

const PROP_FIELDS: Partial<Record<NodeType, PropField[]>> = {
    root: [BACKGROUND_FIELD],
    section: [{ key: 'title', label: 'Заголовок секции', kind: 'text' }, BACKGROUND_FIELD],
    column: [BACKGROUND_FIELD],
    group: [BACKGROUND_FIELD],
    heading: [
        { key: 'content', label: 'Текст заголовка', kind: 'multiline' },
        HTML_HINT_FIELD,
        { key: 'level', label: 'Уровень заголовка', kind: 'enum', options: ['2', '3', '4'] },
    ],
    text: [
        { key: 'content', label: 'Текст', kind: 'multiline' },
        HTML_HINT_FIELD,
    ],
    quote: [
        { key: 'content', label: 'Текст цитаты', kind: 'multiline' },
        HTML_HINT_FIELD,
        { key: 'cite', label: 'Автор цитаты', kind: 'text' },
    ],
    list: [
        { key: 'content', label: 'Вступление', kind: 'multiline' },
        HTML_HINT_FIELD,
        { key: 'items', label: 'Пункты списка', kind: 'list' },
        { key: 'ordered', label: 'Нумерованный список', kind: 'boolean' },
    ],
    callout: [
        { key: 'title', label: 'Заголовок выноски', kind: 'text' },
        { key: 'content', label: 'Текст выноски', kind: 'multiline' },
        HTML_HINT_FIELD,
        { key: 'tone', label: 'Оттенок выноски', kind: 'enum', options: ['info', 'success', 'warning', 'danger'] },
    ],
    image: [
        { key: 'src', label: 'Изображение', kind: 'text', media: true },
        { key: 'imageUrl', label: 'Дополнительный адрес изображения', kind: 'text', media: true },
        { key: 'alt', label: 'Описание изображения (alt)', kind: 'text', hint: 'Коротко опишите картинку для посетителей с экранным диктором.' },
        { key: 'caption', label: 'Подпись под изображением', kind: 'text' },
        { key: 'scale', label: 'Масштаб изображения', kind: 'scale' },
        { key: 'fit', label: 'Способ заполнения', kind: 'enum', options: ['cover', 'contain', 'fill', 'none', 'scale-down'], hint: FIT_HINT },
        { key: 'radius', label: 'Закругление углов, px', kind: 'number' },
        { key: 'width', label: 'Ширина на странице, px', kind: 'number' },
        { key: 'height', label: 'Высота на странице, px', kind: 'number' },
        { key: 'loading', label: 'Когда загружать', kind: 'enum', options: ['lazy', 'eager'], hint: '«Сразу» ускоряет показ первого изображения, «При прокрутке» экономит трафик.' },
        { key: 'variants', label: 'Размеры изображения', kind: 'variants', hint: VARIANT_HINT },
        { key: 'imageVariants', label: 'Запасные размеры изображения', kind: 'variants', hint: VARIANT_HINT },
        { key: 'href', label: 'Ссылка при нажатии на картинку', kind: 'url' },
    ],
    gallery: [
        { key: 'items', label: 'Изображения галереи', kind: 'list' },
        { key: 'columns', label: 'Колонок в ряду', kind: 'number' },
        { key: 'scale', label: 'Масштаб галереи', kind: 'scale' },
        { key: 'caption', label: 'Общая подпись', kind: 'text' },
    ],
    slider: [
        { key: 'items', label: 'Слайды', kind: 'list', hint: SLIDER_HINT },
        { key: 'slides', label: 'Слайды (старый формат)', kind: 'list', hint: 'Запасной список. Используется, если основной список слайдов пуст.' },
        { key: 'scale', label: 'Масштаб слайдера', kind: 'scale' },
        { key: 'caption', label: 'Подпись под слайдером', kind: 'text' },
    ],
    video: [
        { key: 'src', label: 'Видеофайл или ссылка', kind: 'text', media: true },
        { key: 'embedUrl', label: 'Ссылка для встраивания', kind: 'url' },
        { key: 'poster', label: 'Кадр-заглушка', kind: 'text', media: true },
        { key: 'provider', label: 'Источник видео', kind: 'enum', options: ['local', 'youtube', 'vimeo', 'rutube', 'vk'], hint: 'Выберите «Свой файл» для загруженного видео или нужный сервис для ссылки.' },
        { key: 'scale', label: 'Масштаб видео', kind: 'scale' },
        { key: 'aspect', label: 'Пропорции видео', kind: 'enum', options: ['16/9', '4/3', '1/1', '9/16'], hint: 'Оставьте пустым для формы видео по умолчанию.' },
        { key: 'title', label: 'Название видео', kind: 'text' },
        { key: 'caption', label: 'Подпись под видео', kind: 'text' },
        { key: 'variants', label: 'Варианты качества', kind: 'variants', hint: 'Используйте ключи sd и hd для разных версий одного видео.' },
        { key: 'mimeType', label: 'Тип видеофайла', kind: 'text' },
    ],
    audio: [
        { key: 'src', label: 'Аудиофайл', kind: 'text', media: true },
        { key: 'caption', label: 'Подпись', kind: 'text' },
        { key: 'controls', label: 'Показывать элементы управления', kind: 'boolean' },
    ],
    document: [
        { key: 'src', label: 'Файл для скачивания', kind: 'text', media: true },
        { key: 'label', label: 'Текст на кнопке', kind: 'text' },
        { key: 'files', label: 'Дополнительные файлы', kind: 'list' },
        { key: 'caption', label: 'Подпись', kind: 'text' },
    ],
    button: [
        { key: 'label', label: 'Текст кнопки', kind: 'text' },
        { key: 'text', label: 'Запасной текст кнопки', kind: 'text' },
        { key: 'href', label: 'Ссылка', kind: 'url' },
        { key: 'url', label: 'Дополнительная ссылка', kind: 'url' },
        { key: 'variant', label: 'Вид кнопки', kind: 'enum', options: ['primary', 'secondary', 'accent', 'ghost'] },
        { key: 'targetBlank', label: 'Открывать в новой вкладке', kind: 'boolean' },
        { key: 'icon', label: 'Символ на кнопке', kind: 'text' },
    ],
    card: [
        { key: 'title', label: 'Заголовок карточки', kind: 'text' },
        { key: 'subtitle', label: 'Подзаголовок', kind: 'text' },
        { key: 'content', label: 'Описание', kind: 'multiline' },
        HTML_HINT_FIELD,
        { key: 'href', label: 'Ссылка с карточки', kind: 'url' },
        { key: 'icon', label: 'Символ карточки', kind: 'text' },
        BACKGROUND_FIELD,
    ],
    accordion: [
        { key: 'title', label: 'Общий заголовок', kind: 'text' },
        { key: 'content', label: 'Вступительный текст', kind: 'multiline' },
        HTML_HINT_FIELD,
        { key: 'items', label: 'Вопросы и ответы', kind: 'list' },
    ],
    divider: [
        { key: 'orientation', label: 'Направление линии', kind: 'enum', options: ['horizontal', 'vertical'] },
        { key: 'label', label: 'Подпись на линии', kind: 'text', hint: 'Если подпись пуста, отобразится простая линия.' },
    ],
    icon: [
        { key: 'name', label: 'Название символа', kind: 'text', hint: 'Например: arrow, check, star, info, mail, phone.' },
        { key: 'size', label: 'Размер, px', kind: 'number' },
        { key: 'color', label: 'Цвет символа', kind: 'color' },
        { key: 'label', label: 'Подпись иконки для экранного диктора', kind: 'text' },
    ],
    spacer: [{ key: 'height', label: 'Высота отступа, px', kind: 'number' }],
    map: [
        { key: 'address', label: 'Адрес', kind: 'text' },
        { key: 'src', label: 'Ссылка на карту', kind: 'url' },
        { key: 'title', label: 'Заголовок карты', kind: 'text' },
    ],
    embed: [
        { key: 'src', label: 'Ссылка на материал', kind: 'url' },
        { key: 'embedUrl', label: 'Ссылка для встраивания', kind: 'url' },
        { key: 'title', label: 'Заголовок', kind: 'text' },
        { key: 'aspect', label: 'Пропорции окна', kind: 'text', hint: 'Например: 16/9 или 4/3.' },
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
            { key: 'alt', label: 'Описание (alt)', kind: 'text' },
            { key: 'caption', label: 'Подпись', kind: 'text' },
            { key: 'url', label: 'Ссылка с изображения', kind: 'url' },
            { key: 'variants', label: 'Размеры изображения', kind: 'variants' },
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

function numericValue(value: unknown): number | undefined {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : undefined;
    }
    if (typeof value === 'string' && value.trim() !== '') {
        const parsed = Number(value);
        return Number.isFinite(parsed) ? parsed : undefined;
    }

    return undefined;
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
                    <input
                        id={id}
                        type={type === 'url' ? 'text' : type}
                        inputMode={type === 'url' ? 'url' : undefined}
                        spellCheck={type === 'url' ? false : undefined}
                        value={displayValue}
                        placeholder={placeholder}
                        disabled={!canEdit}
                        onChange={(event) => onChange(event.target.value)}
                    />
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

function StaticField({ label, value, hint }: { label: string; value: string; hint?: string }): ReactNode {
    return (
        <div className="ed-field">
            <span className="ed-field__label">{label}</span>
            <div className="ed-field__static">{value || '—'}</div>
            {hint ? <p className="ed-field__hint">{hint}</p> : null}
        </div>
    );
}

function ToggleField({ label, checked, onChange, disabled = false, disabledHint }: { label: string; checked: boolean; onChange(value: boolean): void; disabled?: boolean; disabledHint?: string }) {
    const id = useId();
    const reason = disabled ? disabledHint : undefined;

    return (
        <div className="ed-toggle">
            <input
                id={id}
                type="checkbox"
                checked={checked}
                disabled={disabled}
                title={reason}
                aria-label={reason ? `${label}. ${reason}` : undefined}
                onChange={(event) => onChange(event.target.checked)}
            />
            <label htmlFor={id}>{label}</label>
        </div>
    );
}

function NameField({ nodeId, value, disabled, onCommit }: { nodeId: string; value: string; disabled: boolean; onCommit(name: string): void }) {
    const id = useId();
    const [draft, setDraft] = useState(value);

    useEffect(() => {
        setDraft(value);
    }, [nodeId, value]);

    const commit = (): void => {
        const next = draft.trim();
        setDraft(next === '' ? value : next);
        if (next !== '' && next !== value) {
            onCommit(next);
        }
    };

    return (
        <div className="ed-field">
            <label className="ed-field__label" htmlFor={id}>Название слоя</label>
            <div className="ed-field__control">
                <input
                    id={id}
                    value={draft}
                    disabled={disabled}
                    aria-describedby={`${id}-hint`}
                    onChange={(event) => setDraft(event.target.value)}
                    onBlur={commit}
                    onKeyDown={(event) => {
                        event.stopPropagation();
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            event.currentTarget.blur();
                        } else if (event.key === 'Escape') {
                            setDraft(value);
                            event.currentTarget.blur();
                        }
                    }}
                />
            </div>
            <p className="ed-field__hint" id={`${id}-hint`}>Имя используется только в списке слоёв.</p>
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

const SUGGESTED_VARIANT_KEYS = ['320', '640', '1024', '1600', '1.5x', '2x', 'sd', 'hd'];

function VariantKeyInput({
    value,
    disabled = false,
    onCommit,
}: {
    value: string;
    disabled?: boolean;
    onCommit(next: string): boolean;
}) {
    const [draft, setDraft] = useState(value);
    const [error, setError] = useState('');

    useEffect(() => {
        setDraft(value);
        setError('');
    }, [value]);

    const commit = (): void => {
        const next = draft.trim().toLowerCase();
        if (next === '' || next === value) {
            setDraft(value);
            setError('');

            return;
        }
        if (! onCommit(next)) {
            setDraft(value);
            setError('Нужен уникальный ключ: ширина, 1.5x/2x или sd/hd.');
        }
    };

    return (
        <>
            <input
                className="ed-kv__key-input"
                aria-label={`Ключ варианта ${value}`}
                aria-invalid={error !== ''}
                title={error || undefined}
                value={draft}
                disabled={disabled}
                onChange={(event) => {
                    setDraft(event.target.value);
                    setError('');
                }}
                onBlur={commit}
                onKeyDown={(event) => {
                    event.stopPropagation();
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        event.currentTarget.blur();
                    }
                    if (event.key === 'Escape') {
                        setDraft(value);
                        setError('');
                        event.currentTarget.blur();
                    }
                }}
            />
            {error !== '' ? <span className="ed-kv__error" role="status">{error}</span> : null}
        </>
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
    onChange(next: Record<string, string> | undefined, coalesceKey?: string): void;
    canEdit: boolean;
    mediaPathPrefix?: string;
}) {
    const id = useId();
    const record = asRecord(value) ?? {};
    const entries = Object.entries(record).filter((entry): entry is [string, string] => typeof entry[1] === 'string');

    const add = (): void => {
        if (entries.length >= MAX_VARIANTS) {
            return;
        }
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
        if (to === '' || to === from || !isValidVariantKey(to) || Object.prototype.hasOwnProperty.call(record, to)) {
            return false;
        }

        const next: Record<string, string> = {};
        for (const [key, url] of Object.entries(record as Record<string, string>)) {
            next[key === from ? to : key] = url;
        }
        onChange(next);

        return true;
    };

    const write = (key: string, url: string, structural: boolean = false): void => {
        const next: Record<string, string> = { ...record as Record<string, string> };
        if (url === '') {
            delete next[key];
        } else {
            next[key] = url;
        }
        onChange(Object.keys(next).length === 0 ? undefined : next, structural ? undefined : `variant:${key}`);
    };

    return (
        <div className="ed-list">
            <div className="ed-list__head">
                <span>{label}</span>
                <button type="button" className="ed-btn ed-btn--tiny" disabled={!canEdit || entries.length >= MAX_VARIANTS} title={entries.length >= MAX_VARIANTS ? `Не более ${MAX_VARIANTS} вариантов` : undefined} onClick={add}>
                    <Icon name="plus" /> Добавить
                </button>
            </div>
            {entries.length === 0 ? <p className="ed-field__hint">Нет вариантов. Добавьте URL для ширины или качества.</p> : null}
            {entries.map(([key, url]) => (
                <div className="ed-list__item ed-kv" key={key}>
                    <VariantKeyInput value={key} disabled={!canEdit} onCommit={(next) => rename(key, next)} />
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
                        onClick={() => write(key, '', true)}
                    >
                        <Icon name="trash" />
                    </button>
                </div>
            ))}
            <p className="ed-field__hint" id={`${id}-hint`}>Ключ варианта можно изменить: ширина (320, 640), кратность экрана (2x, 1.5x) или качество (sd, hd).</p>
        </div>
    );
}

function ListEditor({
    label,
    listKey,
    value,
    schema,
    nodeType,
    canEdit,
    onChange,
}: {
    label: string;
    listKey: string;
    value: unknown;
    schema: ItemField[];
    nodeType: NodeType;
    canEdit: boolean;
    onChange(next: unknown[], coalesceKey?: string): void;
}) {
    const idPrefix = useId().replace(/:/g, '');
    const openMedia = useContext(MediaPickContext);
    const items = Array.isArray(value) ? value : [];
    const identities = useRef(Array.from({ length: items.length }, (_, index) => makeId()));

    useEffect(() => {
        if (identities.current.length !== items.length) {
            identities.current = Array.from({ length: items.length }, (_, index) => identities.current[index] ?? makeId());
        }
    }, [items.length]);

    const writeItem = (index: number, key: string, raw: unknown, coalesceKey?: string): void => {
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
        onChange(next, coalesceKey);
    };

    const move = (index: number, offset: number): void => {
        const target = index + offset;
        if (target < 0 || target >= items.length) {
            return;
        }
        const next = [...items];
        [next[index], next[target]] = [next[target], next[index]];
        [identities.current[index], identities.current[target]] = [identities.current[target], identities.current[index]];
        onChange(next);
    };

    return (
        <div className="ed-list">
            <div className="ed-list__head">
                <span>{label}</span>
                <button
                    type="button"
                    className="ed-btn ed-btn--tiny"
                    disabled={!canEdit || items.length >= MAX_LIST_ITEMS}
                    title={items.length >= MAX_LIST_ITEMS ? `Не более ${MAX_LIST_ITEMS} элементов` : undefined}
                    onClick={() => onChange([...items, blankItem(nodeType, listKey, schema)])}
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
                    <div className="ed-list__item" key={identities.current[index]}>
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
                                        mediaPathPrefix={`props.${listKey}.${index}.${field.key}`}
                                        onChange={(next) => writeItem(index, field.key, next, undefined)}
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
                                            <textarea id={fieldId} value={displayValue(raw)} rows={2} disabled={!canEdit} onChange={(event) => writeItem(index, field.key, event.target.value, `item:${listKey}:${index}:${field.key}`)} />
                                        ) : (
                                            <input
                                                id={fieldId}
                                                type={field.kind === 'url' ? 'url' : 'text'}
                                                value={displayValue(raw)}
                                                disabled={!canEdit}
                                                onChange={(event) => writeItem(index, field.key, event.target.value, `item:${listKey}:${index}:${field.key}`)}
                                            />
                                        )}
                                        {field.kind === 'media' ? (
                                            <button
                                                type="button"
                                                className="ed-btn ed-btn--icon"
                                                aria-label={`Выбрать медиа для «${field.label}» в элементе ${index + 1}`}
                                                title="Выбрать из медиатеки"
                                                disabled={!canEdit}
                                                onClick={() => openMedia(`props.${listKey}.${index}.${field.key}`)}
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

const NODE_BACKGROUND_TYPES = ['color', 'gradient', 'image', 'pattern'] as const;
type NodeBackgroundType = typeof NODE_BACKGROUND_TYPES[number];

function BackgroundPropEditor({
    value,
    canEdit,
    onChange,
}: {
    value: unknown;
    canEdit: boolean;
    onChange(next: Record<string, unknown> | undefined, coalesceKey?: string): void;
}) {
    const openMedia = useContext(MediaPickContext);
    const record = asRecord(value) ?? {};
    const rawType = typeof record.type === 'string' ? record.type : '';
    const type: NodeBackgroundType = NODE_BACKGROUND_TYPES.includes(rawType as NodeBackgroundType)
        ? rawType as NodeBackgroundType
        : 'color';
    const base = {
        ...record,
        type,
        color: safeColor(record.color, '#F7F9FC'),
        gradientFrom: safeColor(record.gradientFrom, '#0A4093'),
        gradientTo: safeColor(record.gradientTo, '#F24944'),
        angle: Math.max(0, Math.min(360, Math.round(numberValue(record.angle, 135)))),
        imageUrl: typeof record.imageUrl === 'string' ? record.imageUrl : '',
        overlayColor: safeColor(record.overlayColor, '#0A4093'),
        overlayOpacity: Math.max(0, Math.min(1, numberValue(record.overlayOpacity, 0.15))),
    };

    const write = (patch: Record<string, unknown>, coalesceKey?: string): void => {
        onChange({ ...base, ...patch }, coalesceKey);
    };

    return (
        <div className="ed-field-group">
            <div className="ed-field">
                <label className="ed-field__label" htmlFor="ed-node-background-type">Тип фона блока</label>
                <div className="ed-field__control">
                    <select
                        id="ed-node-background-type"
                        value={type}
                        disabled={!canEdit}
                        aria-describedby="ed-node-background-type-hint"
                        onChange={(event) => write({ type: event.target.value }, undefined)}
                    >
                        <option value="color">Однотонный</option>
                        <option value="gradient">Градиент</option>
                        <option value="image">Изображение</option>
                        <option value="pattern">Узор</option>
                    </select>
                </div>
                <p className="ed-field__hint" id="ed-node-background-type-hint">Фон блока не зависит от фона страницы. Правка любого поля ниже автоматически выбирает его тип.</p>
            </div>
            <Field
                label="Цвет фона блока"
                type="color"
                value={base.color}
                canEdit={canEdit}
                onChange={(next) => write({ type: 'color', color: next }, 'background:color')}
            />
            <Field
                label="Начальный цвет"
                type="color"
                value={base.gradientFrom}
                canEdit={canEdit}
                hint="Цвет в начале градиента или узора."
                onChange={(next) => write({ type: 'gradient', gradientFrom: next }, 'background:gradientFrom')}
            />
            <Field
                label="Конечный цвет"
                type="color"
                value={base.gradientTo}
                canEdit={canEdit}
                hint="Цвет в конце градиента или узора."
                onChange={(next) => write({ type: 'gradient', gradientTo: next }, 'background:gradientTo')}
            />
            <Field
                label="Угол градиента, °"
                type="number"
                value={String(base.angle)}
                canEdit={canEdit}
                hint="От 0 до 360. 90 — слева направо."
                onChange={(next) => write({ type: 'gradient', angle: Math.max(0, Math.min(360, Number(next) || 0)) }, 'background:angle')}
            />
            <Field
                label="URL изображения фона"
                type="url"
                value={base.imageUrl}
                canEdit={canEdit}
                mediaKey={canEdit ? 'props.background.imageUrl' : undefined}
                hint={URL_HINT}
                onChange={(next) => write({ type: 'image', imageUrl: next }, 'background:imageUrl')}
            />
            <Field
                label="Цвет затемнения"
                type="color"
                value={base.overlayColor}
                canEdit={canEdit}
                hint="Слой поверх изображения."
                onChange={(next) => write({ type: 'image', overlayColor: next }, 'background:overlayColor')}
            />
            <Field
                label="Прозрачность затемнения"
                type="number"
                value={String(base.overlayOpacity)}
                canEdit={canEdit}
                hint="От 0 до 1. Ноль отключает затемнение."
                onChange={(next) => write({ type: 'image', overlayOpacity: Math.max(0, Math.min(1, Number(next) || 0)) }, 'background:overlayOpacity')}
            />
            <button type="button" className="ed-btn ed-btn--tiny" disabled={!canEdit} onClick={() => onChange(undefined, undefined)}>
                Сбросить фон
            </button>
        </div>
    );
}

const MEDIA_SCALE_PRESETS = [25, 50, 75, 100];

function MediaScaleField({
    label,
    value,
    canEdit,
    hint,
    onChange,
}: {
    label: string;
    value: number;
    canEdit: boolean;
    hint?: string;
    onChange(value: number): void;
}) {
    const groupId = useId().replace(/:/g, '');

    return (
        <div className="ed-field ed-field--scale">
            <span className="ed-field__label" id={`${groupId}-label`}>{label}</span>
            <div className="ed-scale-group" role="group" aria-labelledby={`${groupId}-label`}>
                {MEDIA_SCALE_PRESETS.map((preset) => (
                    <button
                        key={preset}
                        type="button"
                        className={`ed-scale-btn${value === preset ? ' is-active' : ''}`}
                        aria-pressed={value === preset}
                        disabled={!canEdit}
                        onClick={() => onChange(preset)}
                    >
                        {preset}%
                    </button>
                ))}
            </div>
            <NumberField
                ariaLabel={`${label}, точное значение в процентах`}
                value={value}
                min={10}
                max={100}
                step={5}
                canEdit={canEdit}
                compact
                onCommit={(next) => onChange(next ?? 100)}
            />
            {hint ? <p className="ed-field__hint">{hint}</p> : null}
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

    const setProp = (key: string, value: unknown, coalesceKey?: string): void =>
        onUpdateNode(node.id, {
            props: { [key]: value },
            ...(coalesceKey ? { coalesceKey, coalesceAt: Date.now() } : {}),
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

    const updatePropField = (field: PropField, next: unknown): void => {
        const props: Record<string, unknown | undefined> = { [field.key]: next };
        if (field.key === 'html') {
            props.content = undefined;
            props.text = undefined;
        } else if (field.key === 'content' || field.key === 'text') {
            props.html = undefined;
        }
        onUpdateNode(node.id, {
            props,
            coalesceKey: `prop:${field.key}`,
            coalesceAt: Date.now(),
        });
    };

    const renderPropField = (field: PropField): ReactNode => {
        const raw = node.props[field.key];
        const hint = field.hint ?? FIELD_HINTS[field.key];
        const counterpartKey = field.key === 'html' ? 'content' : field.key === 'content' ? 'html' : null;
        const exclusiveHint = counterpartKey !== null && displayValue(node.props[counterpartKey]) !== ''
            ? 'Внимание: ввод очистит другое текстовое поле этого блока.'
            : '';
        if (field.kind === 'list') {
            return (
                <div key={field.key}>
                    <ListEditor
                        label={field.label}
                        listKey={field.key}
                        value={raw}
                        schema={itemSchema(node.type, field.key)}
                        nodeType={node.type}
                        canEdit={editable}
                        onChange={(next) => setProp(field.key, next, undefined)}
                    />
                    {hint ? <p className="ed-field__hint">{hint}</p> : null}
                </div>
            );
        }
        if (field.kind === 'variants') {
            return (
                <div key={field.key}>
                    <KeyValueEditor
                        label={field.label}
                        value={raw}
                        canEdit={editable}
                        mediaPathPrefix={`props.${field.key}`}
                        onChange={(next, nextCoalesceKey) => setProp(field.key, next, nextCoalesceKey)}
                    />
                </div>
            );
        }
        if (field.kind === 'background') {
            return (
                <div key={field.key}>
                    <BackgroundPropEditor value={raw} canEdit={editable} onChange={(next, coalesceKey) => setProp(field.key, next, coalesceKey)} />
                    {hint ? <p className="ed-field__hint">{hint}</p> : null}
                </div>
            );
        }
        if (field.kind === 'boolean') {
            return (
                <div key={field.key}>
                    <ToggleField label={field.label} checked={raw === true} disabled={!editable} onChange={(next) => setProp(field.key, next)} />
                    {hint ? <p className="ed-field__hint">{hint}</p> : null}
                </div>
            );
        }
        if (field.kind === 'enum') {
            return (
                <div className="ed-field" key={field.key}>
                    <label className="ed-field__label" htmlFor={`${idPrefix}-prop-${field.key}`}>{field.label}</label>
                    <select
                        id={`${idPrefix}-prop-${field.key}`}
                        aria-describedby={hint ? `${idPrefix}-prop-${field.key}-hint` : undefined}
                        value={displayValue(raw)}
                        disabled={!editable}
                        onChange={(event) => {
                            const next = event.target.value;
                            setProp(field.key, next === '' ? undefined : field.key === 'level' ? Number(next) : next);
                        }}
                    >
                        <option value="">—</option>
                        {(field.options ?? []).map((option) => (
                            <option key={option} value={option}>{optionLabel(field.key, option)}</option>
                        ))}
                    </select>
                    {hint ? <p className="ed-field__hint" id={`${idPrefix}-prop-${field.key}-hint`}>{hint}</p> : null}
                </div>
            );
        }

        if (field.kind === 'scale') {
            const current = numericValue(raw);
            const value = current === undefined ? 100 : Math.max(10, Math.min(100, current));

            return (
                <MediaScaleField
                    key={field.key}
                    label={field.label}
                    value={value}
                    canEdit={editable}
                    hint={hint}
                    onChange={(next) => updatePropField(field, next === 100 ? undefined : next)}
                />
            );
        }

        if (field.kind === 'number') {
            return (
                <NumberField
                    key={field.key}
                    label={field.label}
                    value={numericValue(raw)}
                    hint={hint}
                    canEdit={editable}
                    onCommit={(next) => updatePropField(field, next)}
                />
            );
        }

        return (
            <Field
                key={field.key}
                label={field.label}
                value={displayValue(raw)}
                type={field.kind === 'url' ? 'url' : field.kind === 'color' ? 'color' : 'text'}
                multiline={field.kind === 'multiline' || field.kind === 'html'}
                mediaKey={field.media && editable ? `props.${field.key}` : undefined}
                canEdit={editable}
                hint={exclusiveHint !== ''
                    ? [hint, exclusiveHint].filter(Boolean).join(' ')
                    : hint ?? (field.kind === 'url' ? URL_HINT : field.kind === 'html' ? HTML_HINT : undefined)}
                onChange={(next) => updatePropField(field, next === '' ? undefined : next)}
            />
        );
    };

    const renderContent = (): ReactNode => {
        const fields = PROP_FIELDS[node.type] ?? [];
        const known = new Set(fields.map((field) => field.key));
        const textContentTypes: NodeType[] = ['heading', 'text', 'quote', 'list', 'callout', 'card', 'accordion'];
        const legacyTextKey = textContentTypes.includes(node.type) && node.props.text !== undefined ? 'text' : null;
        const extras = Object.keys(node.props).filter((key) => !known.has(key) && key !== legacyTextKey);

        return (
            <>
                <Section title="Содержимое">
                    {fields.length === 0 && extras.length === 0 && legacyTextKey === null ? <p className="ed-empty">У этого блока нет контентных полей.</p> : null}
                    {fields.map(renderPropField)}
                    {legacyTextKey !== null ? (
                        <Field
                            label="Текст из старого документа"
                            value={displayValue(node.props[legacyTextKey])}
                            multiline
                            canEdit={editable}
                            hint="Изменение переносит значение в основное текстовое поле и сохраняет его."
                            onChange={(value) => onUpdateNode(node.id, {
                                props: { content: value === '' ? undefined : value, text: undefined },
                                coalesceKey: 'prop:content',
                                coalesceAt: Date.now(),
                            })}
                        />
                    ) : null}
                </Section>
                {extras.length > 0 ? (
                    <details className="ed-inspector-section">
                        <summary>Устаревшие данные (не являются параметрами)</summary>
                        <div className="ed-inspector-section__body">
                            <p className="ed-field__hint">Эти ключи не поддерживаются текущей версией документа и удалятся при сохранении. Перенесите нужное значение в поле выше.</p>
                            {extras.map((key) => (
                                <StaticField
                                    key={key}
                                    label={key}
                                    value={typeof node.props[key] === 'object' && node.props[key] !== null
                                        ? plainText(JSON.stringify(node.props[key]), 120)
                                        : displayValue(node.props[key])}
                                />
                            ))}
                        </div>
                    </details>
                ) : null}
            </>
        );
    };

    const renderStyle = (): ReactNode =>
        STYLE_GROUPS.map((group) => (
            <Section title={group.label} key={group.label}>
                {group.fields.map((field) => {
                    const raw = node.styles[field.key];
                    const styleHint = STYLE_HINTS[field.key];
                    const update = (value: StyleValue | undefined): void => setStyle(field.key, value);

                    if (field.kind === 'boolean') {
                        return (
                            <div key={field.key}>
                                <ToggleField label={field.label} checked={raw === true} disabled={!editable} onChange={(value) => update(value ? true : undefined)} />
                                {styleHint ? <p className="ed-field__hint">{styleHint}</p> : null}
                            </div>
                        );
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
                                        <option key={option} value={option}>{optionLabel(field.key, option)}</option>
                                    ))}
                                </select>
                                {styleHint ? <p className="ed-field__hint">{styleHint}</p> : null}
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
                                {styleHint ? <p className="ed-field__hint">{styleHint}</p> : null}
                            </div>
                        );
                    }
                    if (field.kind === 'number') {
                        return (
                            <NumberField
                                key={field.key}
                                label={field.label}
                                value={numericValue(raw)}
                                canEdit={editable}
                                onCommit={(next) => update(next)}
                                hint={styleHint}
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
                            hint={styleHint ?? URL_HINT}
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
                            {DEVICE_LABELS[breakpoint]}
                        </button>
                    ))}
                </div>
                <p className="ed-field__hint">Выбранное устройство: {DEVICE_LABELS[device]}. Пустое поле удаляет переопределение.</p>
                <ToggleField
                    label={`Скрыть на: ${DEVICE_LABELS[device]}`}
                    checked={values.hidden === true}
                    disabled={!editable}
                    onChange={(value) => setResponsive('hidden', value ? true : undefined)}
                />
                {numericKeys.map((key) => (
                    <NumberField
                        key={key}
                        label={RESPONSIVE_LABELS[key].label}
                        value={numericValue(values[key])}
                        hint={RESPONSIVE_LABELS[key].hint}
                        canEdit={editable}
                        onCommit={(next) => setResponsive(key, next)}
                    />
                ))}
                <div className="ed-field">
                    <label className="ed-field__label" htmlFor={`${idPrefix}-responsive-text-align`}>{RESPONSIVE_LABELS.textAlign.label}</label>
                    <select
                        id={`${idPrefix}-responsive-text-align`}
                        value={displayValue(values.textAlign)}
                        disabled={!editable}
                        onChange={(event) => setResponsive('textAlign', event.target.value === '' ? undefined : event.target.value)}
                    >
                        <option value="">—</option>
                        {ENUMS.textAlign.map((option) => (
                            <option key={option} value={option}>{optionLabel('textAlign', option)}</option>
                        ))}
                    </select>
                </div>
            </>
        );
    };

    const renderSettings = (): ReactNode => {
        const background = document.background;
        const readOnlyReason = canEdit ? null : 'режим чтения';
        const visibilityReason = readOnlyReason
            ?? (isRoot ? 'корневой слой нельзя скрыть' : node.locked ? 'сначала разблокируйте слой' : null);
        const lockReason = readOnlyReason ?? (isRoot ? 'корневой слой нельзя заблокировать' : null);

        return (
            <>
                <Section title="Слой">
                    <NameField
                        nodeId={node.id}
                        value={node.name}
                        disabled={!editable}
                        onCommit={(value) => onRename(node.id, value, coalesceFor(`name:${node.id}`))}
                    />
                    <ToggleField label="Видимый" checked={node.visible} disabled={visibilityReason !== null} disabledHint={visibilityReason ?? undefined} onChange={() => onToggleVisible(node.id)} />
                    <ToggleField label="Заблокирован" checked={node.locked} disabled={lockReason !== null} disabledHint={lockReason ?? undefined} onChange={() => onToggleLock(node.id)} />
                    <div className="ed-field">
                        <label className="ed-field__label" htmlFor={`${idPrefix}-node-id`}>ID</label>
                        <input id={`${idPrefix}-node-id`} value={node.id} readOnly />
                    </div>
                    <p className="ed-field__hint">Тип: {nodeTypeLabel(node.type)} · потомков: {node.children.length}</p>
                </Section>
                {isRoot ? (
                    <>
                        <Section title="SEO страницы">
                            <Field label="Заголовок вкладки" value={document.seo.title} canEdit={canEdit} hint="Виден в вкладке браузера и в результатах поиска." onChange={(value) => onSetSeo({ title: value }, coalesceFor('seo:title'))} />
                            <Field label="Описание для поиска" value={document.seo.description} multiline canEdit={canEdit} hint="Краткое описание страницы для поисковых систем." onChange={(value) => onSetSeo({ description: value }, coalesceFor('seo:description'))} />
                            <Field
                                label="OG изображение"
                                value={document.seo.ogImage ?? ''}
                                type="url"
                                canEdit={canEdit}
                                mediaKey={canEdit ? 'seo.ogImage' : undefined}
                                hint={URL_HINT}
                                onChange={(value) => onSetSeo({ ogImage: value === '' ? null : value }, coalesceFor('seo:ogImage'))}
                            />
                            <ToggleField label="Запретить индексацию" checked={document.seo.noindex} disabled={!canEdit} onChange={(value) => onSetSeo({ noindex: value })} />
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
                            <p className="ed-field__hint">Все поля доступны сразу; правка цвета, градиента или изображения сама выбирает нужный тип фона.</p>
                            <Field
                                label="Основной цвет"
                                value={background.color}
                                type="color"
                                canEdit={canEdit}
                                hint="Заливка всей страницы."
                                onChange={(value) => onSetBackground({ type: 'color', color: value }, coalesceFor('background:color'))}
                            />
                            <Field
                                label="Градиент: начальный цвет"
                                value={background.gradientFrom}
                                type="color"
                                canEdit={canEdit}
                                onChange={(value) => onSetBackground({ type: 'gradient', gradientFrom: value }, coalesceFor('background:gradientFrom'))}
                            />
                            <Field
                                label="Градиент: конечный цвет"
                                value={background.gradientTo}
                                type="color"
                                canEdit={canEdit}
                                onChange={(value) => onSetBackground({ type: 'gradient', gradientTo: value }, coalesceFor('background:gradientTo'))}
                            />
                            <NumberField
                                label="Угол градиента"
                                value={background.angle}
                                min={0}
                                max={360}
                                step={1}
                                hint="Угол в градусах: 0 — снизу вверх, 90 — слева направо."
                                canEdit={canEdit}
                                onCommit={(value) => onSetBackground({ type: 'gradient', angle: value ?? 135 }, coalesceFor('background:angle'))}
                            />
                            <Field
                                label="URL изображения"
                                value={background.imageUrl ?? ''}
                                type="url"
                                canEdit={canEdit}
                                mediaKey={canEdit ? 'background.imageUrl' : undefined}
                                hint={URL_HINT}
                                onChange={(value) => onSetBackground({ type: 'image', imageUrl: value === '' ? null : value }, coalesceFor('background:imageUrl'))}
                            />
                            <Field
                                label="Цвет затемнения"
                                value={background.overlayColor}
                                type="color"
                                canEdit={canEdit}
                                hint="Слой поверх изображения."
                                onChange={(value) => onSetBackground({ type: 'image', overlayColor: value }, coalesceFor('background:overlayColor'))}
                            />
                            <NumberField
                                label="Прозрачность затемнения"
                                value={background.overlayOpacity}
                                min={0}
                                max={1}
                                step={0.05}
                                hint="От 0 до 1; 0 — без затемнения, 1 — изображение не видно."
                                canEdit={canEdit}
                                onCommit={(value) => onSetBackground({ type: 'image', overlayOpacity: value ?? 0 }, coalesceFor('background:overlayOpacity'))}
                            />
                            <NumberField
                                label="Размытие фона, px"
                                value={background.blur}
                                min={0}
                                max={40}
                                step={1}
                                hint="От 0 до 40. Применяется к слою затемнения."
                                canEdit={canEdit}
                                onCommit={(value) => onSetBackground({ type: 'image', blur: value ?? 0 }, coalesceFor('background:blur'))}
                            />
                        </Section>
                        <Section title="Холст">
                            <NumberField label="Ширина холста, px" value={document.canvas.width} min={320} max={2400} step={1} hint="От 320 до 2400. На телефоне страница всё равно сужается до экрана." canEdit={canEdit} onCommit={(value) => onSetCanvas({ width: value ?? 1200 }, coalesceFor('canvas:width'))} />
                            <NumberField label="Минимальная высота, px" value={document.canvas.minHeight} min={320} max={12000} step={1} hint="От 320 до 12000; страница может быть длиннее." canEdit={canEdit} onCommit={(value) => onSetCanvas({ minHeight: value ?? 1600 }, coalesceFor('canvas:minHeight'))} />
                            <NumberField label="Шаг сетки, px" value={document.canvas.gridSize} min={4} max={128} step={1} hint="От 4 до 128; используется при включённой привязке к сетке." canEdit={canEdit} onCommit={(value) => onSetCanvas({ gridSize: value ?? 16 }, coalesceFor('canvas:gridSize'))} />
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
