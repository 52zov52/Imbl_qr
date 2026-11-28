<?php

namespace App\Support;

final class PageDocument
{
    public const SCHEMA_VERSION = 1;

    public const MAX_NODES = 500;

    public const MAX_DEPTH = 12;

    public const MAX_VARIANTS = 20;

    private const TYPES = [
        'root', 'section', 'column', 'heading', 'text', 'quote', 'list', 'callout',
        'image', 'gallery', 'slider', 'video', 'audio', 'document', 'button',
        'card', 'accordion', 'divider', 'icon', 'spacer', 'map', 'embed', 'group',
    ];

    /** @var array<string, list<string>> */
    private const PROP_ALLOWLISTS = [
        'root' => ['background'],
        'section' => ['title', 'background'],
        'column' => ['background'],
        'group' => ['background'],
        'heading' => ['content', 'html', 'level'],
        'text' => ['content', 'html'],
        'quote' => ['content', 'html', 'cite'],
        'list' => ['content', 'html', 'items', 'ordered'],
        'callout' => ['title', 'content', 'html', 'tone'],
        'image' => ['src', 'imageUrl', 'alt', 'caption', 'fit', 'radius', 'width', 'height', 'loading', 'variants', 'imageVariants', 'href', 'scale'],
        'gallery' => ['items', 'columns', 'caption', 'scale'],
        'slider' => ['slides', 'items', 'caption', 'scale'],
        'video' => ['src', 'embedUrl', 'poster', 'provider', 'title', 'caption', 'variants', 'mimeType', 'aspect', 'scale'],
        'audio' => ['src', 'caption', 'controls'],
        'document' => ['src', 'label', 'caption', 'files'],
        'button' => ['label', 'text', 'href', 'url', 'variant', 'targetBlank', 'icon'],
        'card' => ['title', 'subtitle', 'content', 'html', 'href', 'icon', 'background'],
        'accordion' => ['title', 'content', 'html', 'items'],
        'divider' => ['orientation', 'label'],
        'icon' => ['name', 'size', 'color', 'label'],
        'spacer' => ['height'],
        'map' => ['address', 'src', 'title'],
        'embed' => ['src', 'embedUrl', 'title', 'aspect'],
    ];

    private const ITEM_KEYS = [
        'src', 'url', 'href', 'poster', 'imageUrl', 'alt', 'caption', 'title',
        'text', 'label', 'content', 'html', 'icon', 'description', 'fit',
        'radius', 'width', 'height', 'variants', 'imageVariants',
    ];

    private const URL_KEYS = ['href', 'url', 'src', 'poster', 'embedUrl', 'imageUrl'];

    private const VARIANT_WIDTHS = ['thumb' => 320, 'sm' => 640, 'md' => 1024, 'lg' => 1600];

    private const DANGEROUS_KEYS = ['__proto__', 'constructor', 'prototype'];

    /** @return array<string, mixed> */
    public static function empty(string $mode = 'sections', string $title = 'Новая страница'): array
    {
        return [
            'version' => self::SCHEMA_VERSION,
            'mode' => in_array($mode, ['canvas', 'sections'], true) ? $mode : 'sections',
            'title' => mb_substr($title, 0, 200),
            'background' => self::defaultBackground(),
            'canvas' => ['width' => 1200, 'minHeight' => 1600, 'gridSize' => 16, 'snapToGrid' => false],
            'seo' => ['title' => $title, 'description' => '', 'ogImage' => null, 'noindex' => false],
            'nodes' => [[
                'id' => 'root',
                'type' => 'root',
                'name' => 'Страница',
                'visible' => true,
                'locked' => false,
                'styles' => [],
                'props' => [],
                'responsive' => [
                    'desktop' => [],
                    'tablet' => [],
                    'mobile' => [],
                ],
                'children' => [],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    public static function defaultBackground(): array
    {
        return [
            'type' => 'color',
            'color' => '#FAF3E7',
            'gradientFrom' => '#7A2020',
            'gradientTo' => '#3A1C18',
            'angle' => 135,
            'imageUrl' => null,
            'overlayColor' => '#3A1C18',
            'overlayOpacity' => 0.15,
            'blur' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function normalize(mixed $document): array
    {
        if (! is_array($document)) {
            return self::empty();
        }

        $mode = ($document['mode'] ?? 'sections') === 'canvas' ? 'canvas' : 'sections';
        $result = self::empty($mode, is_string($document['title'] ?? null) ? (string) $document['title'] : 'Новая страница');
        $result['background'] = self::normalizeBackground(is_array($document['background'] ?? null) ? $document['background'] : []);
        $result['seo'] = self::normalizeSeo(is_array($document['seo'] ?? null) ? $document['seo'] : []);

        $canvas = is_array($document['canvas'] ?? null) ? $document['canvas'] : [];
        $result['canvas'] = [
            'width' => self::clampNumber($canvas['width'] ?? 1200, 320, 2400),
            'minHeight' => self::clampNumber($canvas['minHeight'] ?? 1600, 320, 12000),
            'gridSize' => self::clampNumber($canvas['gridSize'] ?? 16, 4, 128),
            'snapToGrid' => (bool) ($canvas['snapToGrid'] ?? false),
        ];

        $nodes = $document['nodes'] ?? $document['sections'] ?? [];
        if (! is_array($nodes)) {
            $nodes = [];
        }

        $counter = ['count' => 0];
        $normalizedNodes = self::normalizeNodes($nodes, $counter);

        if ($normalizedNodes === [] || ($normalizedNodes[0]['type'] ?? null) !== 'root') {
            $root = $result['nodes'][0];
            $root['children'] = $normalizedNodes;
            $result['nodes'] = [$root];
        } else {
            $root = $normalizedNodes[0];
            $siblings = array_slice($normalizedNodes, 1);
            if ($siblings !== []) {
                $root['children'] = array_merge($root['children'], $siblings);
            }
            $result['nodes'] = [$root];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $background
     * @return array<string, mixed>
     */
    public static function normalizeBackground(array $background): array
    {
        $defaults = self::defaultBackground();
        $type = (string) ($background['type'] ?? 'color');
        $defaults['type'] = in_array($type, ['color', 'gradient', 'image', 'pattern'], true) ? $type : 'color';
        $defaults['color'] = StyleCompiler::color((string) ($background['color'] ?? $defaults['color'])) ?? $defaults['color'];
        $defaults['gradientFrom'] = StyleCompiler::color((string) ($background['gradientFrom'] ?? $defaults['gradientFrom'])) ?? $defaults['gradientFrom'];
        $defaults['gradientTo'] = StyleCompiler::color((string) ($background['gradientTo'] ?? $defaults['gradientTo'])) ?? $defaults['gradientTo'];
        $defaults['angle'] = self::clampNumber($background['angle'] ?? 135, 0, 360);
        $defaults['imageUrl'] = SafeUrl::sanitize(is_string($background['imageUrl'] ?? null) ? $background['imageUrl'] : null);
        $defaults['overlayColor'] = StyleCompiler::color((string) ($background['overlayColor'] ?? $defaults['overlayColor'])) ?? $defaults['overlayColor'];
        $defaults['overlayOpacity'] = max(0, min(1, (float) ($background['overlayOpacity'] ?? 0.15)));
        $defaults['blur'] = max(0, min(40, (float) ($background['blur'] ?? 0)));

        return $defaults;
    }

    /** @return array<string, mixed> */
    public static function backgroundCss(array $background, string $prefix = ''): string
    {
        $background = self::normalizeBackground($background);
        $css = [];

        if ($background['type'] === 'gradient' || $background['type'] === 'pattern') {
            $css[] = 'background-image:linear-gradient('.$background['angle'].'deg,'.$background['gradientFrom'].','.$background['gradientTo'].')';
        } elseif ($background['type'] === 'image' && $background['imageUrl']) {
            $css[] = 'background-image:url("'.e((string) $background['imageUrl'], false).'")';
            $css[] = 'background-size:cover';
            $css[] = 'background-position:center';
        } else {
            $css[] = 'background-color:'.$background['color'];
        }

        if ($background['overlayOpacity'] > 0 && ($background['type'] === 'image' || $background['type'] === 'gradient')) {
            $css[] = 'position:relative';
        }

        if ($prefix !== '') {
            return implode(';', array_map(fn (string $rule): string => $prefix.'{'.$rule.'}', $css));
        }

        return implode(';', $css);
    }

    /**
     * @param  array{count: int}  $counter
     * @return array<int, array<string, mixed>>
     */
    private static function normalizeNodes(mixed $nodes, array &$counter, int $depth = 0): array
    {
        if (! is_array($nodes) || $depth > self::MAX_DEPTH) {
            return [];
        }

        $result = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || $counter['count'] >= self::MAX_NODES) {
                continue;
            }

            $type = (string) ($node['type'] ?? '');
            if (! in_array($type, self::TYPES, true)) {
                continue;
            }

            $id = self::safeId($node['id'] ?? null);
            $counter['count']++;

            $children = self::normalizeNodes($node['children'] ?? [], $counter, $depth + 1);

            $result[] = [
                'id' => $id,
                'type' => $type,
                'name' => mb_substr(self::stringValue($node['name'] ?? $type), 0, 120),
                'visible' => (bool) ($node['visible'] ?? true),
                'locked' => (bool) ($node['locked'] ?? false),
                'styles' => StyleCompiler::normalize(is_array($node['styles'] ?? null) ? $node['styles'] : []),
                'props' => self::normalizeProps($type, is_array($node['props'] ?? null) ? $node['props'] : []),
                'responsive' => self::normalizeResponsive(is_array($node['responsive'] ?? null) ? $node['responsive'] : []),
                'children' => $children,
            ];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private static function normalizeProps(string $type, array $props): array
    {
        $allowed = self::PROP_ALLOWLISTS[$type] ?? [];
        $result = [];
        foreach ($props as $key => $value) {
            if (! is_string($key) || in_array(strtolower($key), self::DANGEROUS_KEYS, true)) {
                continue;
            }

            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $key) || ! in_array($key, $allowed, true)) {
                continue;
            }

            $result[$key] = match (true) {
                $key === 'html' || $key === 'content' => RichTextSanitizer::clean(self::stringValue($value)),
                in_array($key, self::URL_KEYS, true) => self::normalizeUrl($type, $key, $value),
                $key === 'background' => self::normalizeBackground(is_array($value) ? $value : []),
                $key === 'items' || $key === 'slides' || $key === 'files' => self::normalizeItems(is_array($value) ? $value : []),
                $key === 'variants' || $key === 'imageVariants' => self::normalizeVariantMap($value),
                $key === 'aspect' => self::normalizeAspect($value),
                $key === 'scale' => self::normalizeScale($value),
                default => self::normalizeScalar($value),
            };
        }

        if (isset($result['html']) && is_string($result['html']) && trim(strip_tags($result['html'])) !== '') {
            unset($result['content']);
        } elseif (isset($result['content']) && is_string($result['content']) && trim(strip_tags($result['content'])) !== '') {
            unset($result['html']);
        }

        return $result;
    }

    private static function normalizeUrl(string $type, string $key, mixed $value): ?string
    {
        $url = SafeUrl::sanitize(is_string($value) ? $value : null);
        if ($url === null || ! in_array($type, ['video', 'embed'], true) || ! in_array($key, ['src', 'embedUrl'], true)) {
            return $url;
        }

        return SafeUrl::embedUrl($url) ?? $url;
    }

    /** @return array<int, array<string, mixed>> */
    private static function normalizeItems(array $items): array
    {
        $result = [];
        foreach (array_slice($items, 0, 100) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $normalized = [];
            foreach ($item as $key => $value) {
                if (! is_string($key) || in_array(strtolower($key), self::DANGEROUS_KEYS, true)) {
                    continue;
                }

                if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $key) || ! in_array($key, self::ITEM_KEYS, true)) {
                    continue;
                }

                $normalized[$key] = match (true) {
                    $key === 'html' || $key === 'content' => RichTextSanitizer::clean(self::stringValue($value)),
                    in_array($key, self::URL_KEYS, true) => SafeUrl::sanitize(is_string($value) ? $value : null),
                    $key === 'variants' || $key === 'imageVariants' => self::normalizeVariantMap($value),
                    default => self::normalizeScalar($value),
                };
            }
            $result[] = $normalized;
        }

        return $result;
    }

    /**
     * Variant keys are canonicalized to width descriptors where possible; sd/hd
     * video variants keep their names so the renderer can emit extra sources.
     *
     * @return array<string, string>
     */
    private static function normalizeVariantMap(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $result = [];
        foreach (array_slice($value, 0, self::MAX_VARIANTS, true) as $key => $url) {
            $safeUrl = SafeUrl::sanitize(is_string($url) ? $url : null);
            if ($safeUrl === null) {
                continue;
            }

            $name = strtolower((string) $key);
            if (ctype_digit($name)) {
                $descriptor = (string) (int) $name;
            } else {
                $descriptor = self::VARIANT_WIDTHS[$name] ?? $name;
            }

            if (preg_match('/^[a-z0-9_]{1,20}$/', $descriptor) !== 1
                && preg_match('/^\d+(?:\.\d+)?x$/', $descriptor) !== 1) {
                continue;
            }

            $result[$descriptor] = $safeUrl;
        }

        return $result;
    }

    private static function normalizeAspect(mixed $value): ?string
    {
        $aspect = trim(self::stringValue($value));

        return preg_match('/^\d{1,2}\s*\/\s*\d{1,2}$/', $aspect) === 1 ? $aspect : null;
    }

    private static function normalizeScale(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        return max(10, min(100, (int) round((float) $value)));
    }

    private static function normalizeScalar(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_substr($value, 0, 10000);
        }

        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            return $value;
        }

        if (is_array($value)) {
            $result = [];
            foreach (array_slice($value, 0, 100, true) as $key => $item) {
                if (in_array(strtolower((string) $key), self::DANGEROUS_KEYS, true)) {
                    continue;
                }
                $result[$key] = self::normalizeScalar($item);
            }

            return $result;
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> */
    private static function normalizeResponsive(array $responsive): array
    {
        $result = [];
        foreach (['desktop', 'tablet', 'mobile'] as $breakpoint) {
            $values = $responsive[$breakpoint] ?? [];
            if (! is_array($values)) {
                continue;
            }

            $allowed = ['x', 'y', 'w', 'h', 'hidden', 'fontSize', 'textAlign', 'padding', 'width', 'height'];
            $limits = [
                'x' => [-320, 320],
                'y' => [-320, 320],
                'w' => [16, 2400],
                'h' => [16, 2400],
                'fontSize' => [10, 48],
                'padding' => [0, 64],
                'width' => [16, 2400],
                'height' => [16, 2400],
            ];
            $clean = [];
            foreach ($values as $key => $value) {
                if (! in_array($key, $allowed, true)) {
                    continue;
                }

                if ($key === 'hidden') {
                    $clean[$key] = (bool) $value;

                    continue;
                }

                if ($key === 'textAlign') {
                    $clean[$key] = (string) $value;

                    continue;
                }

                [$min, $max] = $limits[$key] ?? [-5000, 12000];
                $clean[$key] = self::clampNumber($value, $min, $max);
            }
            $result[$breakpoint] = $clean;
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private static function normalizeSeo(array $seo): array
    {
        return [
            'title' => mb_substr(self::stringValue($seo['title'] ?? ''), 0, 200),
            'description' => mb_substr(self::stringValue($seo['description'] ?? ''), 0, 500),
            'ogImage' => SafeUrl::sanitize(is_string($seo['ogImage'] ?? null) ? $seo['ogImage'] : null),
            'noindex' => (bool) ($seo['noindex'] ?? false),
        ];
    }

    /** @param array<string, mixed> $document */
    public static function plainText(array $document): string
    {
        $text = [];
        $walk = function (array $nodes) use (&$walk, &$text): void {
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }

                $props = is_array($node['props'] ?? null) ? $node['props'] : [];
                foreach (['html', 'content', 'caption', 'alt', 'title', 'text'] as $key) {
                    if (isset($props[$key]) && is_string($props[$key])) {
                        $text[] = strip_tags($props[$key]);
                    }
                }

                if (isset($node['name']) && is_string($node['name'])) {
                    $text[] = $node['name'];
                }

                $walk(is_array($node['children'] ?? null) ? $node['children'] : []);
            }
        };

        $walk(is_array($document['nodes'] ?? null) ? $document['nodes'] : []);

        return mb_substr(implode(' ', $text), 0, 20000);
    }

    /** @param array<string, mixed> $document */
    public static function nodeCount(array $document): int
    {
        $count = 0;
        $walk = function (array $nodes) use (&$walk, &$count): void {
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $count++;
                $walk(is_array($node['children'] ?? null) ? $node['children'] : []);
            }
        };
        $walk(is_array($document['nodes'] ?? null) ? $document['nodes'] : []);

        return $count;
    }

    private static function safeId(mixed $value): string
    {
        if (is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value)) {
            return $value;
        }

        return 'el-'.bin2hex(random_bytes(6));
    }

    private static function stringValue(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function clampNumber(mixed $value, float $min, float $max): float
    {
        $number = is_numeric($value) ? (float) $value : $min;

        return round(max($min, min($max, $number)), 2);
    }
}
