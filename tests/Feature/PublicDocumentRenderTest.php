<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Support\PageDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicDocumentRenderTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
     */
    public static function toolbarBlocks(): array
    {
        return [
            'heading' => [
                ['type' => 'heading', 'props' => ['content' => 'Заголовок курса', 'level' => 2]],
                ['<h2', 'Заголовок курса'],
            ],
            'text' => [
                ['type' => 'text', 'props' => ['content' => 'Описание направления']],
                ['node__text', 'Описание направления'],
            ],
            'quote' => [
                ['type' => 'quote', 'props' => ['content' => 'Цитата декана', 'cite' => 'И. И. Иванов']],
                ['<blockquote', 'Цитата декана', '<cite'],
            ],
            'list' => [
                ['type' => 'list', 'props' => ['items' => [['text' => 'Первый пункт'], ['text' => 'Второй пункт']]]],
                ['<ul', '<li>', 'Первый пункт'],
            ],
            'callout' => [
                ['type' => 'callout', 'props' => ['title' => 'Важно', 'content' => 'Начало занятий 1 сентября']],
                ['node__callout', 'Начало занятий 1 сентября'],
            ],
            'icon' => [
                ['type' => 'icon', 'props' => ['name' => 'star', 'size' => 24, 'color' => '#0A4093', 'label' => 'Звезда']],
                ['node__icon', 'color:#0A4093', 'Звезда'],
            ],
            'button' => [
                ['type' => 'button', 'props' => ['label' => 'Поступить', 'href' => '/p/abc123', 'variant' => 'primary']],
                ['button--primary', 'href="/p/abc123"', 'Поступить'],
            ],
            'image' => [
                ['type' => 'image', 'props' => ['src' => '/storage/campus.png', 'alt' => 'Корпус', 'caption' => 'Учебный корпус', 'width' => 1200, 'height' => 800]],
                ['<img', 'src="/storage/campus.png"', 'object-fit:cover', 'Учебный корпус'],
            ],
            'gallery' => [
                ['type' => 'gallery', 'props' => ['caption' => 'Фотогалерея', 'columns' => 2, 'items' => [['src' => '/storage/g1.webp', 'alt' => 'Зал', 'caption' => 'Актовый зал']]]],
                ['node__gallery', 'src="/storage/g1.webp"', 'Актовый зал', 'aria-label="Галерея изображений"'],
            ],
            'slider' => [
                ['type' => 'slider', 'props' => ['caption' => 'Слайды', 'slides' => [['src' => '/storage/s1.webp', 'alt' => 'Слайд']]]],
                ['node__slider', 'src="/storage/s1.webp"', 'role="region"'],
            ],
            'video' => [
                ['type' => 'video', 'props' => ['src' => '/storage/video/lecture.mp4', 'provider' => '', 'poster' => '/storage/video/poster.jpg', 'mimeType' => 'video/mp4']],
                ['<video controls', 'preload="none"', 'poster="/storage/video/poster.jpg"', 'type="video/mp4"'],
            ],
            'audio' => [
                ['type' => 'audio', 'props' => ['src' => '/storage/audio/lecture.mp3', 'caption' => 'Запись лекции']],
                ['<audio', 'controls', 'src="/storage/audio/lecture.mp3"', 'Запись лекции'],
            ],
            'document' => [
                ['type' => 'document', 'props' => ['src' => '/storage/docs/program.pdf', 'label' => 'Скачать программу']],
                ['href="/storage/docs/program.pdf"', 'Скачать программу'],
            ],
            'section' => [
                ['type' => 'section', 'props' => ['title' => 'Расписание'], 'children' => [['type' => 'text', 'props' => ['content' => 'Понедельник–пятница']]]],
                ['node--section', 'node__title', 'Понедельник–пятница'],
            ],
            'column' => [
                ['type' => 'column', 'props' => ['background' => ['type' => 'color', 'color' => '#F7F9FC']]],
                ['node--column', 'background-color:#F7F9FC'],
            ],
            'group' => [
                ['type' => 'group', 'props' => [], 'children' => [['type' => 'text', 'props' => ['content' => 'Сгруппированный текст']]]],
                ['node--group', 'Сгруппированный текст'],
            ],
            'card' => [
                ['type' => 'card', 'props' => ['title' => 'Кафедра', 'subtitle' => 'ИУБиП', 'content' => 'Описание кафедры', 'icon' => '★']],
                ['node__card', 'Кафедра', 'Описание кафедры'],
            ],
            'accordion' => [
                ['type' => 'accordion', 'props' => ['items' => [['title' => 'Вопрос', 'content' => 'Ответ на вопрос']]]],
                ['<details', '<summary>', 'Ответ на вопрос'],
            ],
            'divider' => [
                ['type' => 'divider', 'props' => ['orientation' => 'horizontal']],
                ['node__divider'],
            ],
            'spacer' => [
                ['type' => 'spacer', 'props' => ['height' => 32]],
                ['node__spacer', '--spacer-height:32px'],
            ],
            'map' => [
                ['type' => 'map', 'props' => ['address' => 'г. Ростов-на-Дону', 'src' => '/storage/map.html', 'title' => 'Карта кампуса']],
                ['<iframe', 'title="Карта кампуса"', 'г. Ростов-на-Дону'],
            ],
            'embed' => [
                ['type' => 'embed', 'props' => ['src' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Лекция', 'aspect' => '16 / 9']],
                ['youtube-nocookie.com/embed/dQw4w9WgXcQ', 'title="Лекция"', 'aspect-ratio:16/9'],
            ],
        ];
    }

    #[DataProvider('toolbarBlocks')]
    public function test_every_toolbar_block_renders_visible_markup(array $node, array $expectedFragments): void
    {
        $html = $this->renderNode($node);

        foreach ($expectedFragments as $fragment) {
            $this->assertStringContainsString($fragment, $html);
        }

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror=', $html);
    }

    public function test_published_page_renders_all_toolbar_blocks_without_unsafe_markup(): void
    {
        $blocks = array_column(self::toolbarBlocks(), 0);
        $document = PageDocument::normalize(['nodes' => $blocks, 'title' => 'Все блоки']);
        $page = Page::factory()->published()->create([
            'title' => 'Все блоки',
            'published_document' => $document,
        ]);

        $response = $this->get(route('public.page', $page->public_id));

        $response->assertOk();
        $response->assertSee('Заголовок курса');
        $response->assertSee('Начало занятий 1 сентября');
        $response->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);

        $html = (string) $response->getContent();
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('onerror=', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    public function test_local_video_with_empty_or_unknown_provider_emits_controls_sources_and_poster(): void
    {
        foreach (['', 'unknown'] as $provider) {
            $html = $this->renderNode([
                'type' => 'video',
                'props' => [
                    'src' => '/storage/video/lecture.mp4',
                    'provider' => $provider,
                    'poster' => '/storage/video/poster.jpg',
                    'mimeType' => 'video/mp4',
                    'variants' => [
                        'sd' => '/storage/video/lecture-sd.mp4',
                        'hd' => '/storage/video/lecture-hd.webm',
                    ],
                ],
            ]);

            $this->assertStringContainsString('<video controls preload="none"', $html);
            $this->assertStringContainsString('poster="/storage/video/poster.jpg"', $html);
            $this->assertStringContainsString('<source src="/storage/video/lecture.mp4" type="video/mp4"', $html);
            $this->assertStringContainsString('<source src="/storage/video/lecture-sd.mp4" type="video/mp4"', $html);
            $this->assertStringContainsString('<source src="/storage/video/lecture-hd.webm" type="video/webm"', $html);
        }
    }

    public function test_video_aspect_ratio_is_rendered_and_invalid_values_are_ignored(): void
    {
        $html = $this->renderNode([
            'type' => 'video',
            'props' => [
                'src' => '/storage/video/lecture.mp4',
                'provider' => 'local',
                'aspect' => '4/3',
            ],
        ]);

        $this->assertStringContainsString('style="--video-aspect:4/3"', $html);

        $invalid = $this->renderNode([
            'type' => 'video',
            'props' => [
                'src' => '/storage/video/lecture.mp4',
                'provider' => 'local',
                'aspect' => 'javascript:alert(1)',
            ],
        ]);

        $this->assertStringNotContainsString('--video-aspect', $invalid);
    }

    public function test_media_scale_controls_width_of_images_and_videos(): void
    {
        foreach (['image', 'video', 'gallery'] as $type) {
            $props = $type === 'image'
                ? ['src' => '/storage/campus.png', 'scale' => 50]
                : ($type === 'video'
                    ? ['src' => '/storage/video/lecture.mp4', 'provider' => 'local', 'scale' => 50]
                    : ['items' => [['src' => '/storage/campus.png']], 'scale' => 50]);

            $html = $this->renderNode(['type' => $type, 'props' => $props]);

            $this->assertStringContainsString('width:50%', $html, $type);
        }

        $invalid = $this->renderNode([
            'type' => 'video',
            'props' => [
                'src' => '/storage/video/lecture.mp4',
                'provider' => 'local',
                'scale' => 'javascript:alert(1)',
            ],
        ]);

        $this->assertStringNotContainsString('width:javascript', $invalid);
    }

    public function test_embed_uses_allowlisted_watch_urls_while_local_media_stays_local(): void
    {
        $embed = $this->renderNode([
            'type' => 'embed',
            'props' => ['src' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Лекция'],
        ]);
        $this->assertStringContainsString('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', $embed);
        $this->assertStringNotContainsString('watch?v=', $embed);

        foreach (['/images/campus/lecture.mp4', '/images/campus/lecture'] as $videoPath) {
            $video = $this->renderNode([
                'type' => 'video',
                'props' => ['src' => $videoPath, 'provider' => '', 'mimeType' => 'video/mp4'],
            ]);
            $this->assertStringContainsString('<video controls', $video);
            $this->assertStringContainsString('src="'.$videoPath.'"', $video);
        }
    }

    public function test_image_prop_fit_takes_priority_over_style_object_fit(): void
    {
        $html = $this->renderNode([
            'type' => 'image',
            'props' => [
                'src' => '/storage/campus.png',
                'alt' => 'Корпус',
                'fit' => 'cover',
                'variants' => [
                    'thumb' => '/storage/thumb.webp',
                    'sm' => '/storage/sm.webp',
                    'md' => '/storage/md.webp',
                    'lg' => '/storage/lg.webp',
                    '2x' => '/storage/2x.webp',
                ],
            ],
            'styles' => ['objectFit' => 'contain'],
        ]);

        $this->assertMatchesRegularExpression('/<img[^>]*style="[^"]*object-fit:cover/s', $html);
        $this->assertStringContainsString('node__image--cover', $html);
        $this->assertStringContainsString('/storage/thumb.webp 320w', $html);
        $this->assertStringContainsString('/storage/sm.webp 640w', $html);
        $this->assertStringContainsString('/storage/md.webp 1024w', $html);
        $this->assertStringContainsString('/storage/lg.webp 1600w', $html);
        $this->assertStringContainsString('/storage/2x.webp 2x', $html);
        $this->assertStringContainsString('sizes="', $html);
    }

    public function test_image_style_object_fit_is_used_when_prop_fit_is_absent(): void
    {
        $html = $this->renderNode([
            'type' => 'image',
            'props' => ['src' => '/storage/campus.png', 'alt' => 'Корпус'],
            'styles' => ['objectFit' => 'contain'],
        ]);

        $this->assertMatchesRegularExpression('/<img[^>]*style="[^"]*object-fit:contain/s', $html);
        $this->assertStringContainsString('node__image--contain', $html);
    }

    public function test_slider_prefers_items_and_uses_slides_only_as_a_fallback(): void
    {
        $withItems = $this->renderNode([
            'type' => 'slider',
            'props' => [
                'items' => [['src' => '/storage/primary.webp', 'alt' => 'Основной слайд']],
                'slides' => [['src' => '/storage/legacy.webp', 'alt' => 'Старый слайд']],
            ],
        ]);

        $this->assertStringContainsString('/storage/primary.webp', $withItems);
        $this->assertStringNotContainsString('/storage/legacy.webp', $withItems);

        $withFallback = $this->renderNode([
            'type' => 'slider',
            'props' => [
                'items' => [],
                'slides' => [['src' => '/storage/legacy.webp', 'alt' => 'Старый слайд']],
            ],
        ]);

        $this->assertStringContainsString('/storage/legacy.webp', $withFallback);
    }

    public function test_image_href_wraps_the_rendered_image_in_a_link(): void
    {
        $html = $this->renderNode([
            'type' => 'image',
            'props' => [
                'src' => '/storage/campus.png',
                'alt' => 'Корпус',
                'href' => 'https://example.org/campus',
            ],
        ]);

        $this->assertMatchesRegularExpression('/<figure[^>]*>\s*<a href="https:\/\/example\.org\/campus">\s*<img/s', $html);
    }

    public function test_image_loading_setting_controls_eager_and_lazy_attributes(): void
    {
        $eager = $this->renderNode([
            'type' => 'image',
            'props' => ['src' => '/storage/campus.png', 'alt' => 'Корпус', 'loading' => 'eager'],
        ]);
        $this->assertStringContainsString('loading="eager"', $eager);
        $this->assertStringContainsString('fetchpriority="high"', $eager);

        $lazy = $this->renderNode([
            'type' => 'image',
            'props' => ['src' => '/storage/campus.png', 'alt' => 'Корпус', 'loading' => 'lazy'],
        ]);
        $this->assertStringContainsString('loading="lazy"', $lazy);
        $this->assertStringNotContainsString('fetchpriority=', $lazy);
    }

    public function test_image_explicit_dimensions_render_as_fluid_width_and_ratio(): void
    {
        $html = $this->renderNode([
            'type' => 'image',
            'props' => [
                'src' => '/storage/campus.png',
                'alt' => 'Корпус',
                'width' => 640,
                'height' => 420,
            ],
        ]);

        $this->assertStringContainsString('width="640"', $html);
        $this->assertStringContainsString('height="420"', $html);
        $this->assertStringContainsString('width:min(100%,640px)', $html);
        $this->assertStringContainsString('aspect-ratio:640/420', $html);
        $this->assertStringContainsString('height:auto', $html);
        $this->assertStringNotContainsString('height:420px', $html);
        $this->assertStringContainsString('max-width:100%', $html);
    }

    public function test_image_renders_fractional_dpr_variants_in_srcset(): void
    {
        $html = $this->renderNode([
            'type' => 'image',
            'props' => [
                'src' => '/storage/campus.png',
                'variants' => [
                    '320' => '/storage/campus-320.webp',
                    '1.5x' => '/storage/campus-1_5x.webp',
                ],
            ],
        ]);

        $this->assertStringContainsString('/storage/campus-320.webp 320w', $html);
        $this->assertStringContainsString('/storage/campus-1_5x.webp 1.5x', $html);
    }

    public function test_gallery_and_slider_render_item_variants_with_gallery_sized_srcset(): void
    {
        foreach (['gallery', 'slider'] as $type) {
            $html = $this->renderNode([
                'type' => $type,
                'props' => [
                    'caption' => 'Подборка',
                    'columns' => 3,
                    'items' => [[
                        'src' => '/storage/one.jpg',
                        'alt' => 'Первое фото',
                        'variants' => ['thumb' => '/storage/one-320.webp', '1024' => '/storage/one-1024.webp'],
                    ]],
                ],
            ]);

            $this->assertStringContainsString('/storage/one-320.webp 320w', $html);
            $this->assertStringContainsString('/storage/one-1024.webp 1024w', $html);
            $this->assertStringContainsString('alt="Первое фото"', $html);
            $this->assertStringContainsString('sizes="(max-width: 639px) 100vw', $html);
            $this->assertStringContainsString('Подборка', $html);
        }
    }

    public function test_gallery_item_accepts_canonical_image_variant_keys(): void
    {
        $html = $this->renderNode([
            'type' => 'gallery',
            'props' => [
                'items' => [[
                    'src' => '/storage/one.jpg',
                    'imageVariants' => [
                        '320' => '/storage/one-320.webp',
                        '1.5x' => '/storage/one-1_5x.webp',
                    ],
                ]],
            ],
        ]);

        $this->assertStringContainsString('/storage/one-320.webp 320w', $html);
        $this->assertStringContainsString('/storage/one-1_5x.webp 1.5x', $html);
    }

    public function test_card_title_becomes_a_link_when_href_is_set(): void
    {
        $html = $this->renderNode([
            'type' => 'card',
            'props' => ['title' => 'Кафедра', 'href' => '/p/abc123'],
        ]);

        $this->assertStringContainsString('<a href="/p/abc123">Кафедра</a>', $html);
    }

    public function test_node_renders_background_image_border_style_shadow_and_icon_color(): void
    {
        $html = $this->renderNode([
            'type' => 'icon',
            'props' => ['name' => 'star', 'label' => 'Избранное', 'color' => '#F24944'],
            'styles' => [
                'backgroundImage' => 'https://example.org/bg.png',
                'borderWidth' => 2,
                'borderColor' => '#0A4093',
                'boxShadow' => true,
                'boxShadowColor' => '#3D5074',
            ],
        ]);

        $this->assertStringContainsString('background-image:url(', $html);
        $this->assertStringContainsString('https://example.org/bg.png', $html);
        $this->assertStringContainsString('border-width:2', $html);
        $this->assertStringContainsString('border-style:solid', $html);
        $this->assertStringContainsString('box-shadow:0 10px 30px #3D5074', $html);
        $this->assertStringContainsString('color:#F24944', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_mobile_overrides_are_scoped_to_mobile_in_css_and_do_not_leak_to_desktop(): void
    {
        $html = $this->renderNode([
            'type' => 'heading',
            'props' => ['content' => 'Адаптивный заголовок'],
            'responsive' => [
                'mobile' => ['fontSize' => 20, 'textAlign' => 'center', 'hidden' => true],
                'tablet' => ['fontSize' => 28],
                'desktop' => ['fontSize' => 32],
            ],
        ]);

        $this->assertStringContainsString('--node-mobile-font-size:20px', $html);
        $this->assertStringContainsString('--node-mobile-text-align:center', $html);
        $this->assertStringContainsString('node--mobile-font-size', $html);
        $this->assertStringContainsString('node--mobile-text-align', $html);
        $this->assertStringContainsString('node--hidden-mobile', $html);
        $this->assertStringContainsString('--node-desktop-font-size:32px', $html);
        $this->assertStringNotContainsString('--node-mobile-font-size:32px', $html);

        $css = (string) file_get_contents(resource_path('css/public.css'));
        $this->assertStringContainsString('@media (max-width: 639px)', $css);
        $this->assertMatchesRegularExpression(
            '/@media \(max-width: 639px\).*?\.node--mobile-font-size\s*\{\s*font-size:\s*clamp\(10px, var\(--node-mobile-font-size\), 6vw\)/s',
            $css,
        );
        $this->assertStringContainsString('@media (min-width: 640px)', $css);
    }

    public function test_images_render_with_fluid_width_and_kept_aspect_ratio(): void
    {
        $html = $this->renderNode([
            'type' => 'image',
            'props' => ['src' => '/storage/campus.png', 'alt' => 'Корпус', 'width' => 1200, 'height' => 800],
        ]);

        $this->assertStringContainsString('width:min(100%,1200px)', $html);
        $this->assertStringContainsString('aspect-ratio:1200/800', $html);
        $this->assertStringContainsString('height:auto', $html);
        $this->assertStringNotContainsString('height:800px', $html);
    }

    public function test_extreme_responsive_values_are_clamped_for_small_screens(): void
    {
        $html = $this->renderNode([
            'type' => 'heading',
            'props' => ['content' => 'Адаптивный заголовок'],
            'responsive' => [
                'mobile' => ['fontSize' => 12000, 'padding' => 12000, 'x' => 12000, 'w' => 12000],
            ],
        ]);

        $this->assertStringContainsString('--node-mobile-font-size:48px', $html);
        $this->assertStringContainsString('--node-mobile-padding:64px', $html);
        $this->assertStringContainsString('--node-mobile-x:320px', $html);
        $this->assertStringContainsString('--node-mobile-w:2400px', $html);
        $this->assertStringNotContainsString('12000px', $html);
    }

    public function test_published_css_keeps_fixed_pixel_snapshots_inside_small_screens(): void
    {
        $css = (string) file_get_contents(resource_path('css/public.css'));

        $this->assertStringContainsString('.node--styled {', $css);
        $this->assertStringContainsString('grid-template-columns: minmax(0, 1fr) !important;', $css);
        $this->assertStringContainsString('width: 100% !important;', $css);
        $this->assertStringContainsString('height: auto !important;', $css);
        $this->assertStringContainsString('repeat(auto-fit, minmax(min(100%, 150px), 1fr)) !important;', $css);
        $this->assertStringContainsString('clamp(-2rem, var(--node-mobile-x), 2rem) !important;', $css);
        $this->assertStringContainsString('position: relative !important;', $css);
    }

    public function test_document_background_blur_is_applied_to_the_overlay(): void
    {
        $document = PageDocument::empty();
        $document['background'] = [
            'type' => 'image',
            'color' => '#F7F9FC',
            'imageUrl' => '/storage/hero.jpg',
            'overlayColor' => '#0A4093',
            'overlayOpacity' => 0.4,
            'blur' => 8,
        ];
        $page = Page::factory()->published()->create([
            'title' => 'Фон с размытием',
            'published_document' => $document,
        ]);

        $response = $this->get(route('public.page', $page->public_id));

        $response->assertOk();
        $response->assertSee('document-surface__overlay', false);
        $response->assertSee('backdrop-filter:blur(8px)', false);
        $response->assertSee('/storage/hero.jpg', false);
    }

    public function test_document_gradient_and_color_backgrounds_are_kept(): void
    {
        $gradient = PageDocument::empty();
        $gradient['background']['type'] = 'gradient';
        $gradientPage = Page::factory()->published()->create([
            'title' => 'Градиент',
            'published_document' => $gradient,
        ]);

        $gradientResponse = $this->get(route('public.page', $gradientPage->public_id));
        $gradientResponse->assertOk();
        $gradientResponse->assertSee('linear-gradient(135deg,#7A2020,#3A1C18)', false);

        $color = PageDocument::empty();
        $color['background']['type'] = 'color';
        $colorPage = Page::factory()->published()->create([
            'title' => 'Однотонный фон',
            'published_document' => $color,
        ]);

        $colorResponse = $this->get(route('public.page', $colorPage->public_id));
        $colorResponse->assertOk();
        $colorResponse->assertSee('background-color:#FAF3E7', false);
    }

    public function test_media_library_serialized_asset_renders_without_url_surgery(): void
    {
        $imageHtml = $this->renderNode([
            'type' => 'image',
            'props' => [
                'src' => 'http://localhost/storage/media/image/campus.png',
                'alt' => 'Корпус',
                'variants' => [
                    320 => 'http://localhost/storage/media/image/campus-320.webp',
                    640 => 'http://localhost/storage/media/image/campus-640.webp',
                    'thumb' => 'http://localhost/storage/media/image/campus-320.webp',
                ],
            ],
        ]);

        $this->assertStringContainsString('src="http://localhost/storage/media/image/campus.png"', $imageHtml);
        $this->assertStringContainsString('http://localhost/storage/media/image/campus-320.webp 320w', $imageHtml);
        $this->assertStringContainsString('http://localhost/storage/media/image/campus-640.webp 640w', $imageHtml);

        $videoHtml = $this->renderNode([
            'type' => 'video',
            'props' => [
                'src' => 'http://localhost/storage/media/video/lecture.mp4',
                'poster' => 'http://localhost/storage/media/video/poster.jpg',
                'provider' => '',
                'mimeType' => 'video/mp4',
            ],
        ]);

        $this->assertStringContainsString('<video controls', $videoHtml);
        $this->assertStringContainsString('poster="http://localhost/storage/media/video/poster.jpg"', $videoHtml);
        $this->assertStringContainsString('type="video/mp4"', $videoHtml);
    }

    public function test_callout_tone_is_kept_on_the_public_markup(): void
    {
        $html = $this->renderNode([
            'type' => 'callout',
            'props' => ['title' => 'Внимание', 'content' => 'Проверка', 'tone' => 'danger'],
        ]);

        $this->assertStringContainsString('node__callout--danger', $html);
    }

    public function test_horizontal_divider_label_is_visible_on_the_public_page(): void
    {
        $html = $this->renderNode([
            'type' => 'divider',
            'props' => ['orientation' => 'horizontal', 'label' => 'Раздел'],
        ]);

        $this->assertStringContainsString('node__divider--labelled', $html);
        $this->assertStringContainsString('Раздел', $html);
    }

    public function test_list_renders_intro_and_items_together(): void
    {
        $html = $this->renderNode([
            'type' => 'list',
            'props' => [
                'content' => 'Вступление',
                'items' => [['text' => 'Пункт один'], ['text' => 'Пункт два']],
            ],
        ]);

        $this->assertStringContainsString('Вступление', $html);
        $this->assertStringContainsString('Пункт один', $html);
        $this->assertStringContainsString('Пункт два', $html);
    }

    public function test_accordion_renders_intro_and_items_together(): void
    {
        $html = $this->renderNode([
            'type' => 'accordion',
            'props' => [
                'title' => 'Общая информация',
                'content' => 'Введение',
                'items' => [['title' => 'Вопрос', 'content' => 'Ответ']],
            ],
        ]);

        $this->assertStringContainsString('Общая информация', $html);
        $this->assertStringContainsString('Введение', $html);
        $this->assertStringContainsString('Ответ', $html);
    }

    public function test_node_render_never_emits_script_or_event_handlers_from_hostile_props(): void
    {
        $document = PageDocument::normalize(['nodes' => [
            ['type' => 'heading', 'props' => ['html' => '<p>Заголовок<script>alert(1)</script></p>']],
            ['type' => 'text', 'props' => ['html' => '<p>Текст<img src="x" onerror="alert(2)"></p>']],
            ['type' => 'card', 'props' => ['content' => '<p>Карточка<script>alert(3)</script></p>']],
            ['type' => 'gallery', 'props' => ['items' => [['src' => 'javascript:alert(4)', 'html' => '<p>Подпись<script>alert(5)</script></p>']]]],
            ['type' => 'button', 'props' => ['label' => 'Кнопка', 'href' => 'javascript:alert(6)']],
            ['type' => 'image', 'props' => ['src' => 'javascript:alert(7)', 'alt' => '<script>alert(8)</script>']],
            ['type' => 'video', 'props' => ['src' => 'javascript:alert(9)', 'provider' => '']],
            ['type' => 'embed', 'props' => ['src' => 'javascript:alert(10)']],
        ]]);

        $html = '';
        foreach ($document['nodes'][0]['children'] as $node) {
            $html .= $this->renderNode($node);
        }

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror=', $html);
    }

    public function test_button_without_a_safe_url_is_a_disabled_element_not_a_dead_control(): void
    {
        $html = $this->renderNode([
            'type' => 'button',
            'props' => ['label' => 'Кнопка без адреса', 'href' => 'javascript:alert(1)'],
        ]);

        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertMatchesRegularExpression('/<span[^>]+aria-disabled="true"[^>]*>[^<]*Кнопка без адреса/s', $html);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function renderNode(array $node): string
    {
        $document = PageDocument::normalize(['nodes' => [$node]]);
        $normalized = $document['nodes'][0]['children'][0] ?? null;
        $this->assertNotNull($normalized);

        return view('public.partials.node', [
            'node' => $normalized,
            'renderState' => (object) ['imageCount' => 0],
            'isCanvas' => false,
        ])->render();
    }
}
