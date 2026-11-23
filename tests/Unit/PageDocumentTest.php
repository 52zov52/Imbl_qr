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
}
