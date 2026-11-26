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
                'description' => 'Пустая страница без блоков — свободный холст для собственного дизайна.',
                'mode' => 'sections',
                'title' => 'Пустая страница',
                'seo_description' => 'Чистая страница для создания собственного содержимого.',
                'preview_path' => '/images/designs/blank.svg',
                'background' => self::background('color', '#F7F9FC', ['angle' => 90, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 24, 'padding' => 32, 'minHeight' => 600],
                'children' => [],
            ],
            'info' => [
                'name' => 'Информационная страница',
                'category' => 'Базовые',
                'description' => 'Фото кампуса, заголовок, текст, выделенный блок и кнопка перехода.',
                'mode' => 'sections',
                'title' => 'Информация об университете',
                'seo_description' => 'Короткая информация о Южном университете (ИУБиП) и его образовательных возможностях.',
                'preview_path' => '/images/designs/info-hero.svg',
                'background' => self::background('color', '#EAF1FB', ['angle' => 100, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 20, 'padding' => 32, 'maxWidth' => 1200],
                'children' => [
                    self::node('info-hero', 'image', 'Фото кампуса', [
                        'src' => '/images/designs/info-hero.svg',
                        'alt' => 'Студенты Южного университета у главного корпуса',
                        'caption' => 'Южный университет (ИУБиП), Ростов-на-Дону',
                        'fit' => 'cover',
                        'radius' => 16,
                        'width' => 1200,
                        'height' => 480,
                        'variants' => [
                            '320' => '/images/designs/info-hero.svg',
                            '640' => '/images/designs/info-hero.svg',
                        ],
                    ], ['objectFit' => 'cover', 'borderRadius' => 16, 'maxWidth' => 1200]),
                    self::node('info-heading', 'heading', 'Заголовок', [
                        'content' => 'Южный университет: образование, наука и возможности',
                        'level' => 2,
                    ], ['fontSize' => 36, 'color' => '#0A4093', 'marginBottom' => 16]),
                    self::node('info-text', 'text', 'Текст', [
                        'html' => '<p>ИУБиП готовит специалистов для технологичного бизнеса: занятия ведут практики, а студенты получают доступ к лабораториям и проектной работе с первого курса.</p>',
                    ], ['fontSize' => 17, 'lineHeight' => 1.6, 'color' => '#334E68']),
                    self::node('info-callout', 'callout', 'Преимущества', [
                        'title' => 'Почему выбирают ИУБиП',
                        'content' => '<p>Малые группы, индивидуальный куратор и партнёрские проекты помогают быстро перейти от теории к реальной практике.</p>',
                        'tone' => 'info',
                    ], ['padding' => 20, 'borderRadius' => 12, 'backgroundColor' => '#EAF1FB']),
                    self::node('info-button', 'button', 'Кнопка', [
                        'label' => 'Узнать о направлениях',
                        'href' => '/catalog',
                        'variant' => 'primary',
                        'targetBlank' => false,
                    ], ['padding' => 12, 'borderRadius' => 8]),
                ],
            ],
            'contacts' => [
                'name' => 'Контакты и адрес',
                'category' => 'Контакты',
                'description' => 'Две карточки с телефоном и почтой, адрес и схема проезда к кампусу.',
                'mode' => 'sections',
                'title' => 'Контакты ИУБиП',
                'seo_description' => 'Телефон, электронная почта и адрес Южного университета (ИУБиП) в Ростове-на-Дону.',
                'preview_path' => '/images/designs/contacts.svg',
                'background' => self::background('color', '#E9EEF5', ['angle' => 110, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 24, 'padding' => 32, 'maxWidth' => 1000],
                'children' => [
                    self::node('contacts-heading', 'heading', 'Заголовок', [
                        'content' => 'Контакты и адрес',
                        'level' => 2,
                    ], ['fontSize' => 36, 'color' => '#0A4093']),
                    self::node('contacts-text', 'text', 'Текст', [
                        'html' => '<p>Приёмная комиссия работает по будням с 9:00 до 17:00. Позвоните или напишите — мы подскажем, как подать документы и добраться до кампуса.</p>',
                    ], ['fontSize' => 17, 'color' => '#334E68', 'lineHeight' => 1.6]),
                    self::node('contacts-card-phone', 'card', 'Карточка телефона', [
                        'title' => 'Приёмная комиссия',
                        'subtitle' => 'Телефон для справок',
                        'content' => '<p>Ежедневные консультации по поступлению и режиму работы университета.</p>',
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
                        'subtitle' => 'Запросы и запись на консультацию',
                        'content' => '<p>Ответим на вопросы о направлениях и сроках подачи документов в течение рабочего дня.</p>',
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
                        'title' => 'Как нас найти',
                    ], ['height' => 320, 'borderRadius' => 16]),
                ],
            ],
            'announcement' => [
                'name' => 'Объявление',
                'category' => 'Объявления',
                'description' => 'Анонс с градиентным фоном, датой, списком, предупреждением и кнопкой действия.',
                'mode' => 'sections',
                'title' => 'Объявление для абитуриентов',
                'seo_description' => 'Объявление о дне открытых дверей Южного университета: дата, программа и регистрация.',
                'preview_path' => '/images/designs/announcement.svg',
                'background' => self::background('gradient', '#FFFFFF', [
                    'gradientFrom' => '#0A4093',
                    'gradientTo' => '#3D5074',
                    'angle' => 135,
                    'overlayOpacity' => 0.1,
                ]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 18, 'padding' => 36, 'maxWidth' => 900],
                'children' => [
                    self::node('announcement-heading', 'heading', 'Заголовок анонса', [
                        'content' => 'День открытых дверей ИУБиП',
                        'level' => 2,
                    ], ['fontSize' => 40, 'color' => '#FFFFFF']),
                    self::node('announcement-text', 'text', 'Вступление', [
                        'html' => '<p>Приглашаем абитуриентов и родителей познакомиться с университетом, лабораториями и программами бакалавриата.</p>',
                    ], ['fontSize' => 18, 'color' => '#FFFFFF', 'lineHeight' => 1.6]),
                    self::node('announcement-card', 'card', 'Карточка события', [
                        'title' => '12 октября 2026 года',
                        'subtitle' => 'Главный корпус, Ростов-на-Дону',
                        'content' => '<p>Начало в 10:00. Регистрация у входа в главный корпус, возьмите паспорт и аттестат.</p>',
                        'href' => '/catalog',
                        'icon' => 'calendar',
                    ], ['padding' => 24, 'borderRadius' => 16, 'backgroundColor' => '#FFFFFF']),
                    self::node('announcement-list', 'list', 'Программа дня', [
                        'items' => [
                            ['text' => '10:00 — приветствие и знакомство с университетом'],
                            ['text' => '11:00 — экскурсия по лабораториям и мастерским'],
                            ['text' => '13:00 — консультации по направлениям и поступлению'],
                        ],
                        'ordered' => true,
                    ], ['fontSize' => 17, 'color' => '#FFFFFF']),
                    self::node('announcement-callout', 'callout', 'Важное сообщение', [
                        'title' => 'Внимание',
                        'content' => '<p>Число мест ограничено: запишитесь заранее, чтобы получить персональную консультацию.</p>',
                        'tone' => 'warning',
                    ], ['padding' => 18, 'borderRadius' => 12, 'backgroundColor' => '#FFFFFF']),
                    self::node('announcement-button', 'button', 'Кнопка регистрации', [
                        'label' => 'Зарегистрироваться',
                        'href' => '/catalog',
                        'variant' => 'primary',
                        'targetBlank' => false,
                    ]),
                ],
            ],
            'gallery' => [
                'name' => 'Галерея',
                'category' => 'Медиа',
                'description' => 'Галерея из четырёх изображений с подписями и кнопкой перехода к другим материалам.',
                'mode' => 'sections',
                'title' => 'Галерея кампуса',
                'seo_description' => 'Фотографии кампуса, учебных пространств и студенческой жизни Южного университета.',
                'preview_path' => '/images/designs/gallery-1.svg',
                'background' => self::background('color', '#F4F8FD', ['angle' => 120, 'overlayOpacity' => 0]),
                'root_styles' => ['display' => 'flex', 'flexDirection' => 'column', 'gap' => 20, 'padding' => 32, 'maxWidth' => 1200],
                'children' => [
                    self::node('gallery-heading', 'heading', 'Заголовок галереи', [
                        'content' => 'Фотографии кампуса и студенческой жизни',
                        'level' => 2,
                    ], ['fontSize' => 36, 'color' => '#0A4093']),
                    self::node('gallery-text', 'text', 'Описание галереи', [
                        'html' => '<p>Учебные аудитории, библиотека и пространство для проектной работы — посмотрите, как устроен кампус ИУБиП.</p>',
                    ], ['fontSize' => 17, 'color' => '#334E68', 'lineHeight' => 1.6]),
                    self::node('gallery-grid', 'gallery', 'Галерея изображений', [
                        'items' => [
                            ['src' => '/images/designs/gallery-1.svg', 'alt' => 'Главный корпус университета', 'caption' => 'Главный корпус'],
                            ['src' => '/images/designs/gallery-2.svg', 'alt' => 'Студенческая аудитория', 'caption' => 'Аудитория для занятий'],
                            ['src' => '/images/designs/gallery-3.svg', 'alt' => 'Библиотека и зона для чтения', 'caption' => 'Библиотека'],
                            ['src' => '/images/designs/gallery-4.svg', 'alt' => 'Пространство для проектной работы', 'caption' => 'Проектная мастерская'],
                        ],
                        'columns' => 2,
                        'caption' => 'Фотографии предоставлены пресс-службой университета',
                    ], ['gap' => 16]),
                    self::node('gallery-button', 'button', 'Кнопка', [
                        'label' => 'Смотреть все материалы',
                        'href' => '/catalog',
                        'variant' => 'secondary',
                        'targetBlank' => false,
                    ]),
                ],
            ],
            'academic' => [
                'name' => 'Направление обучения',
                'category' => 'Образование',
                'description' => 'Страница направления: hero-изображение, карточка программы, аккордеон и кнопка подачи документов.',
                'mode' => 'canvas',
                'title' => 'Направление подготовки',
                'seo_description' => 'Направление «Информационные системы и технологии» в Южном университете: программа, сроки и поступление.',
                'preview_path' => '/images/designs/academic-hero.svg',
                'background' => self::background('image', '#FFFFFF', [
                    'imageUrl' => '/images/designs/academic-hero.svg',
                    'overlayColor' => '#0A4093',
                    'overlayOpacity' => 0.25,
                    'angle' => 45,
                ]),
                'root_styles' => ['display' => 'grid', 'gridColumns' => 2, 'gap' => 24, 'padding' => 32],
                'children' => [
                    self::node('academic-hero', 'image', 'Hero-изображение', [
                        'src' => '/images/designs/academic-hero.svg',
                        'alt' => 'Студенты работают над проектом в лаборатории',
                        'caption' => 'Лаборатория информационных технологий ИУБиП',
                        'fit' => 'cover',
                        'radius' => 12,
                        'width' => 1200,
                        'height' => 520,
                        'variants' => ['640' => '/images/designs/academic-hero.svg'],
                    ], ['objectFit' => 'cover', 'borderRadius' => 12]),
                    self::node('academic-heading', 'heading', 'Заголовок направления', [
                        'content' => 'Информационные системы и технологии',
                        'level' => 2,
                    ], ['fontSize' => 38, 'color' => '#0A4093']),
                    self::node('academic-card', 'card', 'Карточка программы', [
                        'title' => 'Бакалавриат · 4 года',
                        'subtitle' => 'Очная форма, ИУБиП',
                        'content' => '<p>Программа объединяет математику, программирование и практику в командах: выпускники работают аналитиками, разработчиками и инженерами данных.</p>',
                        'icon' => 'book',
                    ], ['padding' => 24, 'borderRadius' => 16, 'backgroundColor' => '#FFFFFF']),
                    self::node('academic-accordion', 'accordion', 'Программа и поступление', [
                        'title' => 'Подробности о направлении',
                        'items' => [
                            ['title' => 'Чему учат', 'content' => '<p>Алгоритмы, базы данных, веб-разработка, анализ данных и командная проектная работа.</p>'],
                            ['title' => 'Как поступить', 'content' => '<p>Подайте документы через приёмную комиссию и уточните сроки у куратора направления.</p>'],
                            ['title' => 'После выпуска', 'content' => '<p>Выпускники продолжают обучение в магистратуре или работают в IT-командах университета и партнёров.</p>'],
                        ],
                    ], ['backgroundColor' => '#FFFFFF', 'borderRadius' => 12]),
                    self::node('academic-button', 'button', 'Кнопка подачи', [
                        'label' => 'Подать документы',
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
