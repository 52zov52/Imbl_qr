<?php

namespace Tests\Unit;

use App\Support\PageDocument;
use App\Support\RichTextSanitizer;
use App\Support\SafeUrl;
use App\Support\StyleCompiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageDocumentTest extends TestCase
{
    public function test_normalize_strips_scripts_and_keeps_allowed_rich_text(): void
    {
        $html = '<p>Привет <strong>мир</strong><script>alert(1)</script><img src="x" onerror="alert(2)"></p>';

        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'text',
                'props' => ['html' => $html],
            ]],
        ]);

        $cleaned = $document['nodes'][0]['children'][0]['props']['html'];
        $this->assertStringContainsString('<strong>мир</strong>', $cleaned);
        $this->assertStringNotContainsString('<script', $cleaned);
        $this->assertStringNotContainsString('onerror', $cleaned);
        $this->assertStringNotContainsString('<img', $cleaned);
    }

    public function test_normalize_keeps_html_and_plain_text_mutually_exclusive(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'text',
                'props' => ['html' => '<p>Расширенный текст</p>', 'content' => 'Обычный текст'],
            ]],
        ]);

        $props = $document['nodes'][0]['children'][0]['props'];
        $this->assertArrayNotHasKey('content', $props);
        $this->assertStringContainsString('Расширенный текст', $props['html']);
    }

    public function test_normalize_keeps_plain_text_when_html_has_no_visible_content(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'text',
                'props' => ['html' => '<p><br></p>', 'content' => 'Обычный текст'],
            ]],
        ]);

        $props = $document['nodes'][0]['children'][0]['props'];
        $this->assertArrayNotHasKey('html', $props);
        $this->assertSame('Обычный текст', $props['content']);
    }

    public function test_normalize_drops_unsafe_urls_and_styles_but_keeps_safe_values(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'button',
                'props' => [
                    'label' => 'Открыть',
                    'href' => 'javascript:alert(1)',
                ],
                'styles' => [
                    'color' => '#0A4093',
                    'backgroundImage' => 'url(javascript:alert(1))',
                    'position' => 'absolute',
                    'padding' => 'calc(100% - 1px)',
                    'fontFamily' => 'Geometria',
                ],
            ]],
        ]);

        $node = $document['nodes'][0]['children'][0];
        $this->assertNull($node['props']['href']);
        $this->assertSame('#0A4093', $node['styles']['color']);
        $this->assertSame('absolute', $node['styles']['position']);
        $this->assertArrayNotHasKey('backgroundImage', $node['styles']);
        $this->assertArrayNotHasKey('padding', $node['styles']);
        $this->assertSame('Geometria', $node['styles']['fontFamily']);
    }

    public function test_normalize_wraps_flat_blocks_in_a_root_and_caps_node_count(): void
    {
        $blocks = [];
        for ($index = 0; $index < 600; $index++) {
            $blocks[] = ['type' => 'heading', 'props' => ['content' => 'Заголовок '.$index]];
        }

        $document = PageDocument::normalize(['nodes' => $blocks]);

        $this->assertSame('root', $document['nodes'][0]['type']);
        $this->assertSame(PageDocument::MAX_NODES + 1, PageDocument::nodeCount($document));
        $this->assertSame(PageDocument::SCHEMA_VERSION, $document['version']);
    }

    public function test_normalize_keeps_only_supported_responsive_keys(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'heading',
                'responsive' => [
                    'mobile' => ['fontSize' => 20, 'hidden' => true, 'behavior' => 'alert(1)'],
                    'unknown' => ['fontSize' => 99],
                ],
            ]],
        ]);

        $responsive = $document['nodes'][0]['children'][0]['responsive'];
        $this->assertSame(['fontSize' => 20.0, 'hidden' => true], $responsive['mobile']);
        $this->assertArrayNotHasKey('unknown', $responsive);
        $this->assertArrayNotHasKey('behavior', $responsive['mobile']);
    }

    /** @return array<string, array{0: ?string, 1: ?string}> */
    public static function urlCases(): array
    {
        return [
            'https' => ['https://example.ru/page', 'https://example.ru/page'],
            'relative' => ['/p/abc123', '/p/abc123'],
            'mailto' => ['mailto:info@example.ru', 'mailto:info@example.ru'],
            'javascript' => ['javascript:alert(1)', null],
            'protocol relative' => ['//example.ru/x', null],
            'ip address' => ['http://127.0.0.1/admin', null],
            'local host' => ['http://internal.local', null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('urlCases')]
    public function test_safe_url_allows_only_allowlisted_destinations(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, SafeUrl::sanitize($input));
    }

    public function test_safe_url_embeds_only_allowlisted_video_hosts(): void
    {
        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            SafeUrl::embedUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ'),
        );
        $this->assertNull(SafeUrl::embedUrl('https://example.ru/video'));
    }

    public function test_normalize_converts_watch_urls_to_canonical_embed_urls(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [
                ['type' => 'video', 'props' => ['embedUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']],
                ['type' => 'embed', 'props' => ['src' => 'https://vimeo.com/123456789']],
            ],
        ]);

        $nodes = $document['nodes'][0]['children'];

        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $nodes[0]['props']['embedUrl']);
        $this->assertSame('https://player.vimeo.com/video/123456789', $nodes[1]['props']['src']);
    }

    public function test_normalize_keeps_local_video_urls_unchanged(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'video',
                'props' => ['src' => '/storage/media/video/lecture.mp4', 'provider' => 'local'],
            ]],
        ]);

        $this->assertSame('/storage/media/video/lecture.mp4', $document['nodes'][0]['children'][0]['props']['src']);
    }

    public function test_normalize_keeps_only_safe_video_aspect_ratios(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'video',
                'props' => [
                    'src' => '/storage/media/video/lecture.mp4',
                    'aspect' => '4 / 3',
                ],
            ], [
                'type' => 'video',
                'props' => [
                    'src' => '/storage/media/video/lecture.mp4',
                    'aspect' => 'javascript:alert(1)',
                ],
            ]],
        ]);

        $children = $document['nodes'][0]['children'];

        $this->assertSame('4 / 3', $children[0]['props']['aspect']);
        $this->assertNull($children[1]['props']['aspect']);
    }

    public function test_normalize_clamps_media_scale_and_drops_invalid_values(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'image',
                'props' => ['src' => '/storage/campus.png', 'scale' => 140],
            ], [
                'type' => 'video',
                'props' => ['src' => '/storage/video/lecture.mp4', 'scale' => 'javascript:alert(1)'],
            ]],
        ]);

        $children = $document['nodes'][0]['children'];

        $this->assertSame(100, $children[0]['props']['scale']);
        $this->assertNull($children[1]['props']['scale']);
    }

    public function test_rich_text_sanitizer_adds_safe_link_attributes(): void
    {
        $cleaned = RichTextSanitizer::clean('<a href="https://example.ru" onclick="alert(1)">Ссылка</a>');

        $this->assertStringContainsString('href="https://example.ru"', $cleaned);
        $this->assertStringContainsString('rel="noopener noreferrer"', $cleaned);
        $this->assertStringNotContainsString('onclick', $cleaned);
    }

    public function test_style_compiler_emits_only_whitelisted_declarations(): void
    {
        $css = StyleCompiler::css([
            'color' => '#0A4093',
            'backgroundImage' => 'https://example.ru/bg.png',
            'position' => 'absolute',
            'fontFamily' => 'Arial',
            'unknown' => 'expression(alert(1))',
        ]);

        $this->assertStringContainsString('color:#0A4093', $css);
        $this->assertStringContainsString('background-image:url("https://example.ru/bg.png")', $css);
        $this->assertStringContainsString('position:absolute', $css);
        $this->assertStringContainsString('font-family:Arial', $css);
        $this->assertStringNotContainsString('unknown', $css);
        $this->assertStringNotContainsString('expression', $css);
    }

    public function test_style_compiler_rejects_colors_outside_the_safe_grammar(): void
    {
        $normalized = StyleCompiler::normalize([
            'color' => 'red; background:url(javascript:alert(1))',
            'backgroundColor' => 'rgba(10, 64, 147, 0.5)',
        ]);

        $this->assertArrayNotHasKey('color', $normalized);
        $this->assertSame('rgba(10, 64, 147, 0.5)', $normalized['backgroundColor']);
    }

    public function test_normalize_applies_an_explicit_prop_allowlist_per_type(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [
                [
                    'type' => 'image',
                    'props' => [
                        'src' => '/storage/photo.jpg',
                        'alt' => 'Фото',
                        'title' => 'Не разрешено для image',
                        'onClick' => 'alert(1)',
                    ],
                ],
                [
                    'type' => 'heading',
                    'props' => ['content' => 'Заголовок', 'src' => '/storage/photo.jpg', 'level' => 3],
                ],
            ],
        ]);

        $imageProps = $document['nodes'][0]['children'][0]['props'];
        $headingProps = $document['nodes'][0]['children'][1]['props'];

        $this->assertSame('/storage/photo.jpg', $imageProps['src']);
        $this->assertSame('Фото', $imageProps['alt']);
        $this->assertArrayNotHasKey('title', $imageProps);
        $this->assertArrayNotHasKey('onClick', $imageProps);
        $this->assertSame('Заголовок', $headingProps['content']);
        $this->assertSame(3, $headingProps['level']);
        $this->assertArrayNotHasKey('src', $headingProps);
    }

    public function test_normalize_sanitizes_html_and_content_in_non_text_types_and_items(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [
                [
                    'type' => 'card',
                    'props' => [
                        'title' => 'Карточка',
                        'content' => '<p>Текст<script>alert(1)</script><img src="x" onerror="alert(2)"></p>',
                    ],
                ],
                [
                    'type' => 'gallery',
                    'props' => [
                        'items' => [[
                            'src' => 'javascript:alert(3)',
                            'html' => '<p>Подпись<script>alert(4)</script></p>',
                            'content' => '<b onclick="alert(5)">Выделение</b>',
                            'description' => '<script>alert(6)</script>',
                            'unexpected' => 'alert(7)',
                        ]],
                    ],
                ],
            ],
        ]);

        $cardContent = $document['nodes'][0]['children'][0]['props']['content'];
        $item = $document['nodes'][0]['children'][1]['props']['items'][0];

        $this->assertStringContainsString('Текст', $cardContent);
        $this->assertStringNotContainsString('<script', $cardContent);
        $this->assertStringNotContainsString('onerror', $cardContent);
        $this->assertNull($item['src']);
        $this->assertStringContainsString('Подпись', $item['html']);
        $this->assertStringNotContainsString('<script', $item['html']);
        $this->assertStringContainsString('Выделение', $item['content']);
        $this->assertStringNotContainsString('onclick', $item['content']);
        $this->assertArrayNotHasKey('unexpected', $item);
    }

    public function test_normalize_keeps_fractional_dpr_variants(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'image',
                'props' => [
                    'src' => '/storage/campus.png',
                    'variants' => [
                        '1.5x' => '/storage/campus-1_5x.png',
                        '2x' => '/storage/campus-2x.png',
                        'javascript:alert(1)' => '/storage/unsafe.png',
                    ],
                ],
            ]],
        ]);

        $this->assertSame([
            '1.5x' => '/storage/campus-1_5x.png',
            '2x' => '/storage/campus-2x.png',
        ], $document['nodes'][0]['children'][0]['props']['variants']);
    }

    public function test_normalize_is_idempotent_for_rich_text_variants_and_items(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'gallery',
                'props' => [
                    'items' => [[
                        'src' => '/storage/one.jpg',
                        'html' => '<p>Подпись <strong>жирная</strong></p>',
                        'variants' => ['thumb' => '/storage/one-320.webp', 'hd' => '/storage/one-hd.webp'],
                    ]],
                ],
            ]],
        ]);

        $this->assertSame($document, PageDocument::normalize($document));
        $this->assertArrayHasKey('320', $document['nodes'][0]['children'][0]['props']['items'][0]['variants']);
    }

    public function test_style_compiler_adds_a_default_border_style_and_honors_explicit_values(): void
    {
        $default = StyleCompiler::css(['borderWidth' => 2]);
        $explicit = StyleCompiler::css(['borderWidth' => 2, 'borderStyle' => 'dashed']);
        $invalid = StyleCompiler::css(['borderStyle' => 'wavy']);

        $this->assertStringContainsString('border-style:solid', $default);
        $this->assertStringContainsString('border-style:dashed', $explicit);
        $this->assertStringNotContainsString('border-style', $invalid);
    }

    public function test_safe_url_converts_canonical_embed_urls(): void
    {
        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            SafeUrl::embedUrl('https://www.youtube.com/embed/dQw4w9WgXcQ'),
        );
        $this->assertSame(
            'https://player.vimeo.com/video/123456789',
            SafeUrl::embedUrl('https://vimeo.com/123456789'),
        );
    }

    public function test_normalize_rejects_malformed_item_keys_and_sanitizes_item_urls(): void
    {
        $document = PageDocument::normalize([
            'nodes' => [[
                'type' => 'slider',
                'props' => ['slides' => [[
                    'src' => '/storage/slide.png',
                    'imageUrl' => 'javascript:alert(1)',
                    '0bad' => 'drop',
                    'data-x' => 'drop',
                    'onload' => 'drop',
                    'variants' => [
                        'thumb' => 'javascript:alert(2)',
                        '640' => '/storage/slide-640.png',
                    ],
                ]]],
            ]],
        ]);

        $slide = $document['nodes'][0]['children'][0]['props']['slides'][0];

        $this->assertSame(['src', 'imageUrl', 'variants'], array_keys($slide));
        $this->assertNull($slide['imageUrl']);
        $this->assertSame(['640' => '/storage/slide-640.png'], $slide['variants']);
    }

    public function test_normalize_allows_background_on_all_container_types(): void
    {
        $background = ['type' => 'color', 'color' => '#0A4093'];
        $document = PageDocument::normalize(['nodes' => [
            ['type' => 'section', 'props' => ['background' => $background]],
            ['type' => 'column', 'props' => ['background' => $background]],
            ['type' => 'group', 'props' => ['background' => $background]],
        ]]);
        $rootDocument = PageDocument::normalize(['nodes' => [
            ['type' => 'root', 'props' => ['background' => $background]],
        ]]);

        $this->assertCount(3, $document['nodes'][0]['children']);
        foreach ($document['nodes'][0]['children'] as $container) {
            $this->assertSame('#0A4093', $container['props']['background']['color']);
        }
        $this->assertSame('#0A4093', $rootDocument['nodes'][0]['props']['background']['color']);
    }

    public function test_style_compiler_honors_box_shadow_color(): void
    {
        $css = StyleCompiler::css([
            'boxShadow' => true,
            'boxShadowColor' => '#F24944',
        ]);

        $this->assertStringContainsString('box-shadow:0 10px 30px #F24944', $css);
    }

    public function test_style_compiler_rejects_css_injection_in_background_image(): void
    {
        $normalized = StyleCompiler::normalize([
            'backgroundImage' => 'https://example.org/bg.png"); color:red; background-image:url(javascript:alert(1))',
        ]);

        $this->assertArrayNotHasKey('backgroundImage', $normalized);
    }
}
