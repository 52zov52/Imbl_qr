<?php

namespace App\Support;

final class StyleCompiler
{
    private const NUMERIC_PROPERTIES = [
        'width', 'height', 'minHeight', 'maxWidth', 'padding', 'paddingTop', 'paddingRight',
        'paddingBottom', 'paddingLeft', 'margin', 'marginTop', 'marginRight', 'marginBottom',
        'marginLeft', 'gap', 'rowGap', 'columnGap', 'borderRadius', 'borderWidth', 'fontSize',
        'lineHeight', 'letterSpacing', 'opacity', 'top', 'right', 'bottom', 'left', 'flex',
        'flexGrow', 'flexShrink', 'gridColumns', 'objectPositionX', 'objectPositionY', 'blur',
    ];

    private const ENUM_PROPERTIES = [
        'display' => ['block', 'flex', 'grid', 'inline-flex', 'inline-block', 'none'],
        'flexDirection' => ['row', 'row-reverse', 'column', 'column-reverse'],
        'flexWrap' => ['wrap', 'nowrap'],
        'alignItems' => ['flex-start', 'center', 'flex-end', 'stretch', 'baseline'],
        'justifyContent' => ['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly'],
        'textAlign' => ['left', 'center', 'right', 'justify'],
        'fontWeight' => ['300', '400', '500', '600', '700', '800', '900'],
        'fontStyle' => ['normal', 'italic'],
        'textDecoration' => ['none', 'underline', 'line-through'],
        'overflow' => ['visible', 'hidden', 'auto', 'scroll'],
        'position' => ['static', 'relative', 'absolute'],
        'backgroundSize' => ['auto', 'cover', 'contain'],
        'backgroundRepeat' => ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'],
        'backgroundPosition' => ['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'],
        'objectFit' => ['contain', 'cover', 'fill', 'none', 'scale-down'],
        'borderStyle' => ['solid', 'dashed', 'dotted', 'none'],
    ];

    private const COLOR_PROPERTIES = [
        'color', 'backgroundColor', 'borderColor', 'boxShadowColor', 'overlayColor',
    ];

    private const FONTS = [
        'Geometria', 'Inter', 'Instrument Sans', 'Arial', 'Georgia', 'Times New Roman',
        'Verdana', 'Tahoma', 'Courier New', 'system-ui',
    ];

    /** @param array<string, mixed> $styles */
    public static function normalize(array $styles): array
    {
        $result = [];
        foreach ($styles as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $key)) {
                continue;
            }

            if (in_array($key, self::NUMERIC_PROPERTIES, true)) {
                $normalized = self::normalizeNumeric($value);
                if ($normalized !== null) {
                    $result[$key] = $normalized;
                }

                continue;
            }

            if (isset(self::ENUM_PROPERTIES[$key])) {
                if (in_array((string) $value, self::ENUM_PROPERTIES[$key], true)) {
                    $result[$key] = (string) $value;
                }

                continue;
            }

            if (in_array($key, self::COLOR_PROPERTIES, true)) {
                $color = self::color((string) $value);
                if ($color !== null) {
                    $result[$key] = $color;
                }

                continue;
            }

            if ($key === 'fontFamily') {
                $font = (string) $value;
                if (in_array($font, self::FONTS, true)) {
                    $result[$key] = $font;
                }

                continue;
            }

            if ($key === 'boxShadow' && filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                $result[$key] = true;
            }

            if ($key === 'backgroundImage' && is_string($value)) {
                $url = SafeUrl::sanitize($value);
                if ($url !== null && preg_match('/[\s"\'()\\\\;]/u', $url) === 0) {
                    $result[$key] = $url;
                }
            }
        }

        return $result;
    }

    /** @param array<string, mixed> $styles */
    public static function css(array $styles, array $responsive = [], string $breakpoint = 'desktop'): string
    {
        $merged = self::normalize($styles);
        $override = self::normalize($responsive[$breakpoint] ?? []);
        $merged = array_merge($merged, $override);

        if (array_key_exists('borderWidth', $merged) && ! array_key_exists('borderStyle', $merged)) {
            $merged['borderStyle'] = 'solid';
        }

        $css = [];
        foreach ($merged as $key => $value) {
            if ($key === 'boxShadowColor') {
                continue;
            }

            if ($key === 'boxShadow') {
                $shadowColor = isset($merged['boxShadowColor'])
                    ? (string) $merged['boxShadowColor']
                    : 'rgba(10,64,147,.14)';
                $css[] = 'box-shadow:0 10px 30px '.$shadowColor;

                continue;
            }

            if ($key === 'backgroundImage') {
                $css[] = 'background-image:url("'.e((string) $value, false).'")';

                continue;
            }

            if ($key === 'gridColumns') {
                $count = max(1, min(6, (int) $value));
                $css[] = 'display:grid';
                $css[] = 'grid-template-columns:repeat('.$count.',minmax(0,1fr))';

                continue;
            }

            if ($key === 'blur') {
                $css[] = 'backdrop-filter:blur('.min(40, max(0, (float) $value)).'px)';

                continue;
            }

            if ($key === 'opacity') {
                $css[] = 'opacity:'.max(0, min(1, (float) $value));

                continue;
            }

            $css[] = self::kebab($key).':'.self::escapeValue((string) $value);
        }

        return implode(';', $css);
    }

    public static function color(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $value)) {
            return $value;
        }

        if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/', $value)) {
            return $value;
        }

        $named = ['white', 'black', 'transparent', 'currentColor', 'inherit'];
        if (in_array(strtolower($value), $named, true)) {
            return strtolower($value);
        }

        return null;
    }

    private static function normalizeNumeric(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return (string) (round($number, 2) + 0);
    }

    private static function escapeValue(string $value): string
    {
        return preg_replace('/[^0-9a-zA-Z#\.\-\,\s\%\(\)\/]+/', '', $value) ?? '';
    }

    private static function kebab(string $value): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $value));
    }
}
