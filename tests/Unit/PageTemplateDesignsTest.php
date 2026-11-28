<?php

namespace Tests\Unit;

use App\Support\PageDocument;
use App\Support\PageTemplateDesigns;
use App\Support\SafeUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTemplateDesignsTest extends TestCase
{
    /** @var list<string> */
    private const ALLOWED_TYPES = [
        'root', 'section', 'column', 'heading', 'text', 'quote', 'list', 'callout',
        'image', 'gallery', 'slider', 'video', 'audio', 'document', 'button',
        'card', 'accordion', 'divider', 'icon', 'spacer', 'map', 'embed', 'group',
    ];

    /** @var list<string> */
    private const ENVELOPE_KEYS = [
        'children', 'id', 'locked', 'name', 'props', 'responsive', 'styles', 'type', 'visible',
    ];

    /** @return array<string, array{0: string}> */
    public static function designSlugs(): array
    {
        return [
            'blank' => ['blank'],
            'info' => ['info'],
            'contacts' => ['contacts'],
            'announcement' => ['announcement'],
            'gallery' => ['gallery'],
            'academic' => ['academic'],
        ];
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function expectedNodeCounts(): array
    {
        return [
            'blank' => ['blank', 1],
            'info' => ['info', 6],
            'contacts' => ['contacts', 8],
            'announcement' => ['announcement', 7],
            'gallery' => ['gallery', 5],
            'academic' => ['academic', 6],
        ];
    }

    #[DataProvider('designSlugs')]
    public function test_each_design_is_an_idempotently_normalized_document(string $slug): void
    {
        $document = PageTemplateDesigns::document($slug);

        $this->assertSame($document, PageDocument::normalize($document));
        $this->assertSame(PageDocument::SCHEMA_VERSION, $document['version']);
        $this->assertSame('root', $document['nodes'][0]['type']);
        $this->assertNotEmpty($document['title']);
        $this->assertArrayHasKey('seo', $document);
        $this->assertArrayHasKey('background', $document);
    }

    public function test_catalog_contains_exactly_six_stable_designs_with_russian_metadata(): void
    {
        $definitions = PageTemplateDesigns::all();

        $this->assertSame(
            ['blank', 'info', 'contacts', 'announcement', 'gallery', 'academic'],
            array_keys($definitions),
        );

        foreach ($definitions as $slug => $definition) {
            $this->assertSame($slug, $definition['slug']);
            foreach (['name', 'category', 'description'] as $field) {
                $value = (string) $definition[$field];
                $this->assertNotSame('', trim($value));
                $this->assertMatchesRegularExpression('/[А-Яа-яЁё]/u', $value);
            }
            $this->assertNotEmpty($definition['preview_path']);
        }
    }

    #[DataProvider('designSlugs')]
    public function test_design_uses_only_supported_blocks_with_unique_ids_and_valid_headings(string $slug): void
    {
        $document = PageTemplateDesigns::document($slug);
        $ids = [];
        $headingCount = 0;

        $walk = function (array $nodes) use (&$walk, &$ids, &$headingCount): void {
            foreach ($nodes as $node) {
                $this->assertContains($node['type'], self::ALLOWED_TYPES);
                $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{1,64}$/', $node['id']);
                $this->assertNotContains($node['id'], $ids);
                $ids[] = $node['id'];

                $keys = array_keys($node);
                sort($keys);
                $this->assertSame(self::ENVELOPE_KEYS, $keys);

                if ($node['type'] === 'heading') {
                    $this->assertContains($node['props']['level'] ?? null, [2, 3, 4]);
                    $headingCount++;
                }

                $walk($node['children']);
            }
        };
        $walk($document['nodes']);

        if ($slug === 'blank') {
            $this->assertSame(0, $headingCount);
        } else {
            $this->assertGreaterThan(0, $headingCount);
        }
    }

    #[DataProvider('designSlugs')]
    public function test_design_contains_only_safe_urls(string $slug): void
    {
        $urls = [];
        $this->collectUrls(PageTemplateDesigns::document($slug), $urls);

        if ($slug === 'blank') {
            $this->assertSame([], $urls);
        } else {
            $this->assertNotEmpty($urls);
        }

        foreach ($urls as $url) {
            $this->assertStringStartsNotWith('//', $url);
            $this->assertTrue(
                str_starts_with($url, '/') || str_starts_with($url, 'tel:') || str_starts_with($url, 'mailto:'),
                'Unsafe design URL: '.$url,
            );
            $this->assertSame($url, SafeUrl::sanitize($url));
        }
    }

    public function test_every_design_has_real_content_and_a_distinct_background(): void
    {
        $backgrounds = [];

        foreach (PageTemplateDesigns::all() as $slug => $definition) {
            $document = PageTemplateDesigns::document($slug);
            $text = mb_strtolower(PageDocument::plainText($document));

            $this->assertNotSame('', trim($text));
            $this->assertStringNotContainsString('опишите', $text);
            $this->assertStringNotContainsString('placeholder', $text);
            $this->assertStringNotContainsString('lorem', $text);
            $backgrounds[$slug] = json_encode($document['background'], JSON_THROW_ON_ERROR);
        }

        $this->assertCount(6, array_unique(array_values($backgrounds)));
    }

    public function test_bundled_svg_placeholders_exist_and_have_no_external_references(): void
    {
        $paths = [];

        foreach (PageTemplateDesigns::all() as $definition) {
            $paths[] = (string) $definition['preview_path'];
            $urls = [];
            $this->collectUrls(PageTemplateDesigns::document($definition['slug']), $urls);
            foreach ($urls as $url) {
                if (str_ends_with($url, '.svg')) {
                    $paths[] = $url;
                }
            }
        }

        $paths = array_values(array_unique($paths));
        $this->assertNotEmpty($paths);

        $publicRoot = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'public';
        foreach ($paths as $path) {
            $absolutePath = $publicRoot.str_replace('/', DIRECTORY_SEPARATOR, $path);
            $this->assertFileExists($absolutePath);
            $svg = (string) file_get_contents($absolutePath);
            $this->assertStringStartsWith('<svg', ltrim($svg));

            $svg = str_replace('xmlns="http://www.w3.org/2000/svg"', '', $svg);
            foreach (['<script', 'onload=', 'onerror=', '<foreignobject', 'http://', 'https://', '<image', 'xlink:href', 'url('] as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $svg);
            }
        }
    }

    #[DataProvider('expectedNodeCounts')]
    public function test_design_has_the_expected_node_count(string $slug, int $count): void
    {
        $document = PageTemplateDesigns::document($slug);

        $this->assertSame($count, PageDocument::nodeCount($document));
    }

    public function test_designs_use_memorial_assets_and_concrete_copy(): void
    {
        $serialized = json_encode(PageTemplateDesigns::all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($serialized);

        foreach (['/images/victory/sambek-monument.jpg', '/images/victory/victory-banner.jpg'] as $asset) {
            $this->assertStringContainsString($asset, $serialized);
        }

        foreach (['Информационные системы и технологии', 'Южный университет: образование', 'День открытых дверей', 'Галерея кампуса'] as $cliche) {
            $this->assertStringNotContainsString($cliche, $serialized);
        }
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  list<string>  $urls
     */
    private function collectUrls(mixed $value, array &$urls): void
    {
        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $item) {
            if (in_array($key, ['href', 'src', 'poster', 'imageUrl', 'embedUrl', 'url'], true) && is_string($item)) {
                $urls[] = $item;
            }
            if ($key === 'variants' && is_array($item)) {
                foreach ($item as $variantUrl) {
                    if (is_string($variantUrl)) {
                        $urls[] = $variantUrl;
                    }
                }
            }
            $this->collectUrls($item, $urls);
        }
    }
}
