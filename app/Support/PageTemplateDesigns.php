<?php

namespace App\Support;

/**
 * System designs offered when a page is created. Every design is a complete,
 * already normalized PageDocument; a page copies the snapshot on creation.
 */
final class PageTemplateDesigns
{
    /** @var list<string> */
    public const SLUGS = ['blank', 'info', 'contacts', 'announcement', 'gallery', 'academic'];

    /**
     * @return array<string, array{slug: string, name: string, category: string, description: string, mode: string, preview_path: string, sort_order: int, document: array<string, mixed>}>
     */
    public static function all(): array
    {
        $definitions = [];

        foreach (self::SLUGS as $index => $slug) {
            $definition = self::definition($slug);
            $title = (string) $definition['title'];
            $document = PageDocument::empty((string) $definition['mode'], $title);
            $document['background'] = $definition['background'];
            $document['seo'] = [
                'title' => $title,
                'description' => (string) $definition['seo_description'],
                'ogImage' => null,
                'noindex' => false,
            ];
            $document['nodes'][0]['styles'] = $definition['root_styles'];
            $document['nodes'][0]['children'] = $definition['children'];

            $definitions[$slug] = [
                'slug' => $slug,
                'name' => (string) $definition['name'],
                'category' => (string) $definition['category'],
                'description' => (string) $definition['description'],
                'mode' => (string) $definition['mode'],
                'preview_path' => (string) $definition['preview_path'],
                'sort_order' => $index + 1,
                'document' => PageDocument::normalize($document),
            ];
        }

        return $definitions;
    }

    /** @return array<string, mixed> */
    public static function document(string $slug): array
    {
        return self::all()[$slug]['document'] ?? PageDocument::empty();
    }

    /**
     * @return array<string, mixed>
     */
    private static function definition(string $slug): array
    {
        return match ($slug) {
            'blank' => [
                'name' => 'Пустая страница',
                'category' => 'Базовые',
                'description' => 'Пустая страница без блоков: администратор добавляет материалы вручную.',
                'mode' => 'sections',
                'title' => 'Новая страница памяти',
                'seo_description' => 'Страница проекта «Книга памяти: Символы Победы», подготовленная к заполнению.',
                'preview_path' => '/images/designs/blank.svg',
                'background' => self::background('color', '#F7F3EC', ['angle' => 90, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 24, 'padding' => 32, 'minHeight' => 600],
                'children' => [],
            ],
            'info' => [
                'name' => 'О мемориале',
                'category' => 'Базовые',
                'description' => 'Фото Самбекских высот, заголовок, текст о мемориале и кнопка перехода в каталог.',
                'mode' => 'sections',
                'title' => 'Самбекские высоты',
                'seo_description' => 'Материал о мемориальном комплексе «Самбекские высоты» в проекте «Книга памяти: Символы Победы».',
                'preview_path' => '/images/designs/info-hero.svg',
                'background' => self::background('color', '#FAF3E7', ['angle' => 100, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 20, 'padding' => 32, 'maxWidth' => 1200],
                'children' => [
                    self::node('info-hero', 'image', 'Фото мемориала', [
                        'src' => '/images/victory/sambek-monument.jpg',
                        'alt' => 'Памятник на мемориальном комплексе «Самбекские высоты»',
                        'caption' => 'Мемориал «Самбекские высоты», Таганрог',
                        'fit' => 'cover',
                        'radius' => 16,
                        'width' => 1200,
                        'height' => 480,
                        'variants' => [
                            '320' => '/images/victory/sambek-monument.jpg',
                            '640' => '/images/victory/sambek-monument.jpg',
                        ],
                    ], ['objectFit' => 'cover', 'borderRadius' => 16, 'maxWidth' => 1200]),
                    self::node('info-heading', 'heading', 'Заголовок', [
                        'content' => 'Мемориальный комплекс «Самбекские высоты»',
                        'level' => 2,
                    ], ['fontSize' => 36, 'color' => '#7A2020', 'marginBottom' => 16]),
                    self::node('info-text', 'text', 'Текст', [
                        'html' => '<p>Мемориал в Таганрогском районе Ростовской области посвящён боям Миусского фронта и людям, погибшим в 1941-1945 годах.</p>',
                    ], ['fontSize' => 17, 'lineHeight' => 1.6, 'color' => '#4A3A32']),
                    self::node('info-callout', 'callout', 'Что сохранено', [
                        'title' => 'Память о боях за Ростов',
                        'content' => '<p>Памятники и экспозиция рассказывают о сражениях на Миус-фронте и о солдатах, чьи имена сохранены на мемориале.</p>',
                        'tone' => 'info',
                    ], ['padding' => 20, 'borderRadius' => 12, 'backgroundColor' => '#F1E7D8']),
                    self::node('info-button', 'button', 'Кнопка', [
                        'label' => 'Открыть каталог',
                        'href' => '/catalog',
                        'variant' => 'primary',
                        'targetBlank' => false,
                    ], ['padding' => 12, 'borderRadius' => 8]),
                ],
            ],
            'contacts' => [
                'name' => 'Контакты проекта',
                'category' => 'Контакты',
                'description' => 'Телефон и почта для вопросов о страницах проекта, адрес Южного университета.',
                'mode' => 'sections',
                'title' => 'Контакты проекта памяти',
                'seo_description' => 'Телефон, электронная почта и адрес Южного университета (ИУБиП), кто отвечает за страницы проекта «Книга памяти: Символы Победы».',
                'preview_path' => '/images/designs/contacts.svg',
                'background' => self::background('color', '#F1E7D8', ['angle' => 110, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 24, 'padding' => 32, 'maxWidth' => 1000],
                'children' => [
                    self::node('contacts-heading', 'heading', 'Заголовок', [
                        'content' => 'Контакты и адрес',
                        'level' => 2,
                    ], ['fontSize' => 36, 'color' => '#7A2020']),
                    self::node('contacts-text', 'text', 'Текст', [
                        'html' => '<p>По вопросам страниц проекта «Книга памяти: Символы Победы» обращайтесь в приёмную комиссию Южного университета (ИУБиП) по будням с 9:00 до 17:00.</p>',
                    ], ['fontSize' => 17, 'color' => '#4A3A32', 'lineHeight' => 1.6]),
                    self::node('contacts-card-phone', 'card', 'Карточка телефона', [
                        'title' => 'Справки по проекту',
                        'subtitle' => 'Телефон приёмной комиссии',
                        'content' => '<p>Консультации по доступу к страницам и работе каталога.</p>',
                        'icon' => 'phone',
                    ], ['padding' => 24, 'borderRadius' => 16, 'backgroundColor' => '#FFFFFF', 'boxShadow' => true], [
                        self::node('contacts-phone-button', 'button', 'Позвонить', [
                            'label' => '+7 (863) 200-00-33',
                            'href' => 'tel:+78632000033',
                            'variant' => 'secondary',
                            'targetBlank' => false,
                        ]),
                    ]),
                    self::node('contacts-card-mail', 'card', 'Карточка почты', [
                        'title' => 'Электронная почта',
                        'subtitle' => 'Вопросы о содержании страниц',
                        'content' => '<p>Присылайте запросы об уточнении фактов и исправлении неточностей.</p>',
                        'icon' => 'mail',
                    ], ['padding' => 24, 'borderRadius' => 16, 'backgroundColor' => '#FFFFFF', 'boxShadow' => true], [
                        self::node('contacts-mail-button', 'button', 'Написать', [
                            'label' => 'info@iubip.ru',
                            'href' => 'mailto:info@iubip.ru',
                            'variant' => 'secondary',
                            'targetBlank' => false,
                        ]),
                    ]),
                    self::node('contacts-map', 'map', 'Схема проезда', [
                        'address' => '344068, г. Ростов-на-Дону, проспект М. Нагибина, 33А/47',
                        'src' => '/images/designs/contacts.svg',
                        'title' => 'Адрес университета',
                    ], ['height' => 320, 'borderRadius' => 16]),
                ],
            ],
            'announcement' => [
                'name' => 'Анонс экскурсии',
                'category' => 'Объявления',
                'description' => 'Анонс экскурсии по мемориалу: дата, программа, важное сообщение и кнопка действия.',
                'mode' => 'sections',
                'title' => 'Экскурсия по Самбекским высотам',
                'seo_description' => 'Анонс экскурсии по мемориальному комплексу «Самбекские высоты»: дата, программа и уточнение деталей.',
                'preview_path' => '/images/designs/announcement.svg',
                'background' => self::background('gradient', '#FFFFFF', [
                    'gradientFrom' => '#7A2020',
                    'gradientTo' => '#3A1C18',
                    'angle' => 135,
                    'overlayOpacity' => 0.1,
                ]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 18, 'padding' => 36, 'maxWidth' => 900],
                'children' => [
                    self::node('announcement-heading', 'heading', 'Заголовок анонса', [
                        'content' => 'Экскурсия по мемориалу',
                        'level' => 2,
                    ], ['fontSize' => 40, 'color' => '#FFFFFF']),
                    self::node('announcement-text', 'text', 'Вступление', [
                        'html' => '<p>Экскурсия по мемориальному комплексу «Самбекские высоты»: памятники, экспозиция и история боёв Миусского фронта.</p>',
                    ], ['fontSize' => 18, 'color' => '#FFFFFF', 'lineHeight' => 1.6]),
                    self::node('announcement-card', 'card', 'Карточка события', [
                        'title' => '9 мая',
                        'subtitle' => 'Самбекские высоты, Таганрогский район',
                        'content' => '<p>Время сбора и точка встречи уточняются у организатора экскурсии.</p>',
                        'href' => '/catalog',
                        'icon' => 'calendar',
                    ], ['padding' => 24, 'borderRadius' => 16, 'backgroundColor' => '#FFFFFF']),
                    self::node('announcement-list', 'list', 'Программа', [
                        'items' => [
                            ['text' => 'Обзор мемориального комплекса и его истории'],
                            ['text' => 'Осмотр памятников и экспозиции'],
                            ['text' => 'Вопросы и ответы у информационного стенда'],
                        ],
                        'ordered' => true,
                    ], ['fontSize' => 17, 'color' => '#FFFFFF']),
                    self::node('announcement-callout', 'callout', 'Важное сообщение', [
                        'title' => 'Уточните детали',
                        'content' => '<p>Перед публикацией проверьте дату, время сбора и контакт организатора.</p>',
                        'tone' => 'warning',
                    ], ['padding' => 18, 'borderRadius' => 12, 'backgroundColor' => '#FFFFFF']),
                    self::node('announcement-button', 'button', 'Кнопка перехода', [
                        'label' => 'Открыть каталог',
                        'href' => '/catalog',
                        'variant' => 'primary',
                        'targetBlank' => false,
                    ]),
                ],
            ],
            'gallery' => [
                'name' => 'Галерея символов',
                'category' => 'Медиа',
                'description' => 'Галерея с изображениями мемориала и Знамени Победы, подписями и кнопкой перехода к материалам.',
                'mode' => 'sections',
                'title' => 'Галерея символов памяти',
                'seo_description' => 'Изображения Самбекских высот и Знамени Победы в проекте «Книга памяти: Символы Победы».',
                'preview_path' => '/images/designs/gallery-1.svg',
                'background' => self::background('color', '#F6EEE2', ['angle' => 120, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 20, 'padding' => 32, 'maxWidth' => 1200],
                'children' => [
                    self::node('gallery-heading', 'heading', 'Заголовок галереи', [
                        'content' => 'Символы памяти в изображениях',
                        'level' => 2,
                    ], ['fontSize' => 36, 'color' => '#7A2020']),
                    self::node('gallery-text', 'text', 'Описание галереи', [
                        'html' => '<p>Мемориал на Самбекских высотах и Знамя Победы: два изображения, с которых начинается оформление проекта.</p>',
                    ], ['fontSize' => 17, 'color' => '#4A3A32', 'lineHeight' => 1.6]),
                    self::node('gallery-grid', 'gallery', 'Галерея изображений', [
                        'items' => [
                            ['src' => '/images/victory/sambek-monument.jpg', 'alt' => 'Памятник на мемориальном комплексе «Самбекские высоты»', 'caption' => 'Самбекские высоты'],
                            ['src' => '/images/victory/victory-banner.jpg', 'alt' => 'Знамя Победы', 'caption' => 'Знамя Победы'],
                        ],
                        'columns' => 2,
                        'caption' => 'Изображения: Wikimedia Commons, общественное достояние и CC0',
                    ], ['gap' => 16]),
                    self::node('gallery-button', 'button', 'Кнопка', [
                        'label' => 'Открыть каталог',
                        'href' => '/catalog',
                        'variant' => 'secondary',
                        'targetBlank' => false,
                    ]),
                ],
            ],
            'academic' => [
                'name' => 'Символ Победы',
                'category' => 'Символы',
                'description' => 'Страница о Знамени Победы: изображение, карточка факта, аккордеон и кнопка перехода в каталог.',
                'mode' => 'canvas',
                'title' => 'Знамя Победы',
                'seo_description' => 'Знамя Победы: история флага 150-й стрелковой дивизии, водружённого над Рейхстагом в мае 1945 года.',
                'preview_path' => '/images/designs/academic-hero.svg',
                'background' => self::background('image', '#FFFFFF', [
                    'imageUrl' => '/images/victory/victory-banner.jpg',
                    'overlayColor' => '#3A1C18',
                    'overlayOpacity' => 0.25,
                    'angle' => 45,
                ]),
                'root_styles' => ['display' => 'grid', 'gridColumns' => 2, 'gap' => 24, 'padding' => 32],
                'children' => [
                    self::node('academic-hero', 'image', 'Изображение знамени', [
                        'src' => '/images/victory/victory-banner.jpg',
                        'alt' => 'Знамя Победы',
                        'caption' => 'Знамя Победы, май 1945 года',
                        'fit' => 'cover',
                        'radius' => 12,
                        'width' => 1200,
                        'height' => 520,
                        'variants' => ['640' => '/images/victory/victory-banner.jpg'],
                    ], ['objectFit' => 'cover', 'borderRadius' => 12]),
                    self::node('academic-heading', 'heading', 'Заголовок символа', [
                        'content' => 'Знамя Победы',
                        'level' => 2,
                    ], ['fontSize' => 38, 'color' => '#7A2020']),
                    self::node('academic-card', 'card', 'Карточка факта', [
                        'title' => 'Флаг 150-й стрелковой дивизии',
                        'subtitle' => 'Май 1945 года',
                        'content' => '<p>Знамя было водружено над Рейхстагом в Берлине и стало символом окончания Великой Отечественной войны.</p>',
                        'icon' => 'book',
                    ], ['padding' => 24, 'borderRadius' => 16, 'backgroundColor' => '#FFFFFF']),
                    self::node('academic-accordion', 'accordion', 'Подробности', [
                        'title' => 'Что важно знать',
                        'items' => [
                            ['title' => 'Что изображено', 'content' => '<p>Красное полотнище с эмблемой и надписью, водружённое над Рейхстагом.</p>'],
                            ['title' => 'Где хранится', 'content' => '<p>Об оригинале знамени и его истории рассказывают экспозиции военных музеев.</p>'],
                            ['title' => 'Почему важно', 'content' => '<p>Знамя стало символом победы и памяти о войне 1941-1945 годов.</p>'],
                        ],
                    ], ['backgroundColor' => '#FFFFFF', 'borderRadius' => 12]),
                    self::node('academic-button', 'button', 'Кнопка перехода', [
                        'label' => 'Открыть каталог',
                        'href' => '/catalog',
                        'variant' => 'primary',
                        'targetBlank' => false,
                    ]),
                ],
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private static function background(string $type, string $color, array $overrides = []): array
    {
        return array_merge(PageDocument::defaultBackground(), [
            'type' => $type,
            'color' => $color,
            'overlayOpacity' => 0,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $styles
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function node(string $id, string $type, string $name, array $props, array $styles = [], array $children = []): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'name' => $name,
            'visible' => true,
            'locked' => false,
            'styles' => $styles,
            'props' => $props,
            'responsive' => [],
            'children' => $children,
        ];
    }
}
