<?php

namespace App\Support;

final class PageDocument
{
    public const SCHEMA_VERSION = 1;

    public const MAX_NODES = 500;

    public const MAX_DEPTH = 12;

    private const TYPES = [
        'root', 'section', 'column', 'heading', 'text', 'quote', 'list', 'callout',
        'image', 'gallery', 'slider', 'video', 'audio', 'document', 'button',
        'card', 'accordion', 'divider', 'icon', 'spacer', 'map', 'embed', 'group',
    ];

    private const TEXT_TYPES = ['heading', 'text', 'quote', 'callout', 'button', 'card', 'accordion', 'list'];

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
                'children' => [],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    public static function defaultBackground(): array
    {
        return [
            'type' => 'color',
            'color' => '#F7F9FC',
            'gradientFrom' => '#0A4093',
            'gradientTo' => '#F24944',
            'angle' => 135,
            'imageUrl' => null,
            'overlayColor' => '#0A4093',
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
            $result['nodes'] = [$normalizedNodes[0]];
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
        $result = [];
        foreach ($props as $key => $value) {
            if (! is_string($key) || in_array(strtolower($key), self::DANGEROUS_KEYS, true)) {
                continue;
            }

            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $key)) {
                continue;
            }

            $result[$key] = match ($key) {
                'html', 'content' => in_array($type, self::TEXT_TYPES, true)
                    ? RichTextSanitizer::clean(is_string($value) ? $value : '')
                    : mb_substr(self::stringValue($value), 0, 2000),
                'href', 'url', 'src', 'poster', 'embedUrl', 'imageUrl' => SafeUrl::sanitize(is_string($value) ? $value : null),
                'background' => self::normalizeBackground(is_array($value) ? $value : []),
                'items', 'slides', 'files' => self::normalizeItems(is_array($value) ? $value : []),
                default => self::normalizeScalar($value),
            };
        }

        return $result;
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

                $normalized[$key] = in_array($key, ['src', 'url', 'href', 'poster'], true)
                    ? SafeUrl::sanitize(is_string($value) ? $value : null)
                    : self::normalizeScalar($value);
            }
            $result[] = $normalized;
        }

        return $result;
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
            $clean = [];
            foreach ($values as $key => $value) {
                if (! in_array($key, $allowed, true)) {
                    continue;
                }

                $clean[$key] = $key === 'hidden'
                    ? (bool) $value
                    : (in_array($key, ['textAlign'], true) ? (string) $value : self::clampNumber($value, -5000, 12000));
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
