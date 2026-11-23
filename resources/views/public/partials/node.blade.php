@php
    $node = is_array($node ?? null) ? $node : [];
    $renderState = $renderState ?? (object) ['imageCount' => 0];
    $isCanvas = $isCanvas ?? false;
    $type = (string) ($node['type'] ?? 'group');
    $props = is_array($node['props'] ?? null) ? $node['props'] : [];
    $styles = is_array($node['styles'] ?? null) ? $node['styles'] : [];

    $styleAttribute = static function (array $styles): string {
        $clean = \App\Support\StyleCompiler::normalize($styles);
        $parts = [];

        foreach ($clean as $property => $value) {
            if ($property === 'backgroundImage') {
                continue;
            }

            if ($property === 'boxShadow') {
                $parts[] = 'box-shadow:0 10px 30px rgba(10,64,147,.14)';
                continue;
            }

            if ($property === 'gridColumns') {
                $count = max(1, min(6, (int) $value));
                $parts[] = 'display:grid';
                $parts[] = 'grid-template-columns:repeat('.$count.',minmax(0,1fr))';
                continue;
            }

            if ($property === 'blur') {
                $parts[] = 'backdrop-filter:blur('.min(40, max(0, (float) $value)).'px)';
                continue;
            }

            if ($property === 'opacity') {
                $parts[] = 'opacity:'.max(0, min(1, (float) $value));
                continue;
            }

            $kebab = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $property));
            $safeValue = preg_replace('/[^0-9a-zA-Z\.\-\,\s\%\(\)\/]+/', '', (string) $value);
            if ($safeValue !== '') {
                $parts[] = $kebab.':'.$safeValue;
            }
        }

        return implode(';', $parts);
    };

    $fieldMap = [
        'x' => ['styleKey' => 'left', 'suffix' => 'x', 'unit' => 'px', 'enum' => false],
        'y' => ['styleKey' => 'top', 'suffix' => 'y', 'unit' => 'px', 'enum' => false],
        'w' => ['styleKey' => 'width', 'suffix' => 'w', 'unit' => 'px', 'enum' => false],
        'h' => ['styleKey' => 'height', 'suffix' => 'h', 'unit' => 'px', 'enum' => false],
        'fontSize' => ['styleKey' => 'fontSize', 'suffix' => 'font-size', 'unit' => 'px', 'enum' => false],
        'textAlign' => ['styleKey' => 'textAlign', 'suffix' => 'text-align', 'unit' => '', 'enum' => true],
        'padding' => ['styleKey' => 'padding', 'suffix' => 'padding', 'unit' => 'px', 'enum' => false],
        'width' => ['styleKey' => 'width', 'suffix' => 'width', 'unit' => 'px', 'enum' => false],
        'height' => ['styleKey' => 'height', 'suffix' => 'height', 'unit' => 'px', 'enum' => false],
    ];

    $responsiveValue = static function (string $key, mixed $value, array $meta): ?string {
        if ($meta['enum']) {
            return in_array((string) $value, ['left', 'center', 'right', 'justify'], true) ? (string) $value : null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return round(max(-5000, min(12000, (float) $value)), 2).$meta['unit'];
    };

    $responsiveAttributes = static function (array $node) use ($fieldMap, $responsiveValue): array {
        $vars = [];
        $classes = [];

        $mobile = is_array($node['responsive']['mobile'] ?? null) ? $node['responsive']['mobile'] : [];
        if (! empty($mobile['hidden'])) {
            $classes[] = 'node--hidden-mobile';
        }

        foreach (['tablet', 'desktop'] as $breakpoint) {
            $values = is_array($node['responsive'][$breakpoint] ?? null) ? $node['responsive'][$breakpoint] : [];
            if (! empty($values['hidden'])) {
                $classes[] = 'node--hidden-'.$breakpoint;
            }

            foreach ($fieldMap as $key => $meta) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $value = $responsiveValue($key, $values[$key], $meta);
                if ($value === null) {
                    continue;
                }

                $vars[] = '--node-'.$breakpoint.'-'.$meta['suffix'].':'.$value;
                $classes[] = 'node--'.$breakpoint.'-'.$meta['suffix'];
            }
        }

        return ['vars' => implode(';', $vars), 'classes' => implode(' ', $classes)];
    };

    $mobileStyles = [];
    $mobileValues = is_array($node['responsive']['mobile'] ?? null) ? $node['responsive']['mobile'] : [];
    foreach ($fieldMap as $key => $meta) {
        if (! array_key_exists($key, $mobileValues)) {
            continue;
        }
        $value = $responsiveValue($key, $mobileValues[$key], $meta);
        if ($value === null) {
            continue;
        }
        $mobileStyles[$meta['styleKey']] = $meta['enum'] ? $value : rtrim($value, 'px');
    }

    $responsive = $responsiveAttributes($node);
    $baseStyle = $styleAttribute(array_merge($styles, $mobileStyles));

    $backgroundStyle = static function (array $background): string {
        $background = \App\Support\PageDocument::normalizeBackground($background);
        if ($background['type'] === 'gradient' || $background['type'] === 'pattern') {
            $from = \App\Support\StyleCompiler::color((string) $background['gradientFrom']) ?? '#0A4093';
            $to = \App\Support\StyleCompiler::color((string) $background['gradientTo']) ?? '#F24944';

            return 'background-image:linear-gradient('.(int) $background['angle'].'deg,'.$from.','.$to.')';
        }

        if ($background['type'] === 'color') {
            return 'background-color:'.$background['color'];
        }

        return '';
    };

    $nodeBackground = ! empty($props['background']) && is_array($props['background'])
        ? \App\Support\PageDocument::normalizeBackground($props['background'])
        : null;
    $nodeBackgroundStyle = $nodeBackground !== null ? $backgroundStyle($nodeBackground) : '';

    $inlineStyle = implode(';', array_filter([$baseStyle, $responsive['vars'], $nodeBackgroundStyle], static fn (string $value): bool => $value !== ''));

    $classes = ['node', 'node--'.$type];
    if ($isCanvas) {
        $classes[] = 'node--canvas';
    }
    if ($responsive['classes'] !== '') {
        $classes[] = $responsive['classes'];
    }
    if ($inlineStyle !== '') {
        $classes[] = 'node--styled';
    }
    if ($nodeBackground !== null) {
        $classes[] = 'node--has-bg';
    }

    $resolveBody = static function (array $props): array {
        if (! empty($props['html']) && is_string($props['html'])) {
            return ['rich' => true, 'value' => $props['html']];
        }
        if (isset($props['content']) && is_string($props['content'])) {
            return ['rich' => false, 'value' => $props['content']];
        }

        return ['rich' => false, 'value' => ''];
    };

    $cleanUrl = static fn (mixed $value): ?string => is_string($value) ? \App\Support\SafeUrl::sanitize($value) : null;

    $srcsetFor = static function (array $props): string {
        $variants = [];
        foreach (['variants', 'imageVariants'] as $key) {
            if (! empty($props[$key]) && is_array($props[$key])) {
                $variants = $props[$key];
                break;
            }
        }

        $pairs = [];
        foreach ($variants as $variant => $url) {
            if (! is_string($url)) {
                continue;
            }
            $safe = \App\Support\SafeUrl::sanitize($url);
            if ($safe === null) {
                continue;
            }

            if ((is_int($variant) || (is_string($variant) && ctype_digit($variant))) && (int) $variant > 0) {
                $descriptor = (int) $variant.'w';
            } elseif (is_string($variant) && preg_match('/^\d+(?:\.\d+)?x$/', $variant)) {
                $descriptor = $variant;
            } else {
                continue;
            }

            $pairs[] = $safe.' '.$descriptor;
        }

        return implode(', ', $pairs);
    };

    $loadAttributes = function () use ($renderState): array {
        $isFirst = $renderState->imageCount === 0;
        $renderState->imageCount++;

        return $isFirst
            ? ['loading' => 'eager', 'fetchpriority' => 'high']
            : ['loading' => 'lazy'];
    };

    $fit = strtolower((string) ($props['fit'] ?? 'cover'));
    $fit = in_array($fit, ['contain', 'cover', 'fill', 'none', 'scale-down'], true) ? $fit : 'cover';
    $radius = max(0, min(64, (int) ($props['radius'] ?? 0)));
@endphp

@if (($node['visible'] ?? true))
    <div class="{{ implode(' ', $classes) }}" @if (! empty($node['id'])) id="{{ $node['id'] }}" @endif @if ($inlineStyle !== '') style="{{ $inlineStyle }}" @endif>
        @if ($nodeBackground !== null && $nodeBackground['type'] === 'image' && $nodeBackground['imageUrl'])
            <img class="node__bg-image" src="{{ $nodeBackground['imageUrl'] }}" alt="" aria-hidden="true" loading="lazy" decoding="async">
            @if ($nodeBackground['overlayOpacity'] > 0)
                <span class="node__bg-overlay"
                      style="background-color:{{ $nodeBackground['overlayColor'] }};opacity:{{ (float) $nodeBackground['overlayOpacity'] }}"
                      aria-hidden="true"></span>
            @endif
        @endif

        @if ($type === 'heading')
            @php
                $level = (int) ($props['level'] ?? 2);
                $level = in_array($level, [2, 3, 4], true) ? $level : 2;
                $body = $resolveBody($props);
            @endphp
            <h{{ $level }} class="node__heading">
                @if ($body['rich'])
                    {!! $body['value'] !!}
                @else
                    {{ $body['value'] }}
                @endif
            </h{{ $level }}>
        @elseif ($type === 'text')
            @php
                $body = $resolveBody($props);
            @endphp
            <div class="node__text">
                @if ($body['rich'])
                    {!! $body['value'] !!}
                @else
                    {{ $body['value'] }}
                @endif
            </div>
        @elseif ($type === 'quote')
            @php
                $body = $resolveBody($props);
            @endphp
            <blockquote class="node__quote">
                @if ($body['rich'])
                    {!! $body['value'] !!}
                @else
                    {{ $body['value'] }}
                @endif
                @if (! empty($props['cite']) && is_string($props['cite']))
                    <cite class="node__cite">{{ $props['cite'] }}</cite>
                @endif
            </blockquote>
        @elseif ($type === 'callout')
            @php
                $body = $resolveBody($props);
            @endphp
            <aside class="node__callout" role="note">
                @if (! empty($props['title']) && is_string($props['title']))
                    <strong class="node__callout-title">{{ $props['title'] }}</strong>
                @endif
                @if ($body['rich'])
                    {!! $body['value'] !!}
                @else
                    {{ $body['value'] }}
                @endif
            </aside>
        @elseif ($type === 'list')
            @php
                $body = $resolveBody($props);
            @endphp
            @if ($body['value'] !== '')
                <div class="node__text">
                    @if ($body['rich'])
                        {!! $body['value'] !!}
                    @else
                        {{ $body['value'] }}
                    @endif
                </div>
            @elseif (! empty($props['items']) && is_array($props['items']))
                <ul class="node__text">
                    @foreach ($props['items'] as $item)
                        <li>{{ is_scalar($item) ? (string) $item : (string) ($item['text'] ?? $item['label'] ?? '') }}</li>
                    @endforeach
                </ul>
            @endif
        @elseif ($type === 'image')
            @php
                $imageSrc = $cleanUrl($props['src'] ?? $props['imageUrl'] ?? null);
            @endphp
            @if ($imageSrc !== null)
                @php
                    $imageSrcset = $srcsetFor($props);
                    $imageWidth = isset($props['width']) && is_numeric($props['width']) ? max(1, min(4000, (int) $props['width'])) : null;
                    $imageHeight = isset($props['height']) && is_numeric($props['height']) ? max(1, min(4000, (int) $props['height'])) : null;
                    $load = $loadAttributes();
                @endphp
                <figure class="node__image node__image--{{ $fit }}">
                    <img src="{{ $imageSrc }}"
                         @if ($imageSrcset !== '') srcset="{{ $imageSrcset }}" @endif
                         sizes="(max-width: 640px) 100vw, 720px"
                         alt="{{ (string) ($props['alt'] ?? '') }}"
                         @if ($imageWidth !== null) width="{{ $imageWidth }}" @endif
                         @if ($imageHeight !== null) height="{{ $imageHeight }}" @endif
                         loading="{{ $load['loading'] }}"
                         @if (isset($load['fetchpriority'])) fetchpriority="{{ $load['fetchpriority'] }}" @endif
                         decoding="async"
                         class="@if ($radius > 0) is-rounded @endif">
                    @if (! empty($props['caption']) && is_string($props['caption']))
                        <figcaption class="node__caption">{{ $props['caption'] }}</figcaption>
                    @endif
                </figure>
            @endif
        @elseif ($type === 'gallery' || $type === 'slider')
            @php
                $galleryItems = ! empty($props['items']) && is_array($props['items'])
                    ? $props['items']
                    : (is_array($props['slides'] ?? null) ? $props['slides'] : []);
            @endphp
            @if ($galleryItems !== [])
                <div class="node__gallery @if ($type === 'slider') node__slider @endif"
                     @if ($type === 'slider') role="region" aria-label="Галерея изображений" tabindex="0" @else role="group" aria-label="Галерея изображений" @endif>
                    @foreach ($galleryItems as $item)
                        @php
                            $item = is_array($item) ? $item : [];
                            $itemSrc = $cleanUrl($item['src'] ?? $item['url'] ?? null);
                        @endphp
                        @if ($itemSrc !== null)
                            @php
                                $load = $loadAttributes();
                            @endphp
                            <figure class="node__gallery-item node__gallery-item--{{ $fit }}">
                                <img src="{{ $itemSrc }}"
                                     alt="{{ (string) ($item['alt'] ?? '') }}"
                                     loading="{{ $load['loading'] }}"
                                     @if (isset($load['fetchpriority'])) fetchpriority="{{ $load['fetchpriority'] }}" @endif
                                     decoding="async"
                                     class="@if ($radius > 0) is-rounded @endif">
                                @if (! empty($item['caption']) && is_string($item['caption']))
                                    <figcaption class="node__caption">{{ $item['caption'] }}</figcaption>
                                @endif
                            </figure>
                        @endif
                    @endforeach
                </div>
            @endif
        @elseif ($type === 'video')
            @php
                $provider = strtolower((string) ($props['provider'] ?? 'local'));
                $embedUrl = null;
                if (! empty($props['embedUrl']) && is_string($props['embedUrl']) && \App\Support\SafeUrl::isEmbedHost($props['embedUrl'])) {
                    $embedUrl = $cleanUrl($props['embedUrl']);
                }
                if ($embedUrl === null && ! empty($props['src']) && is_string($props['src']) && $provider !== 'local') {
                    $embedUrl = \App\Support\SafeUrl::embedUrl($props['src']);
                }
                $localVideoSrc = $provider === 'local' ? $cleanUrl($props['src'] ?? null) : null;
                $poster = $cleanUrl($props['poster'] ?? null);
                $mediaTitle = ! empty($props['title']) && is_string($props['title']) ? $props['title'] : 'Видео';
            @endphp
            @if ($embedUrl !== null || $localVideoSrc !== null)
                <div class="node__video">
                    @if ($embedUrl !== null)
                        <iframe src="{{ $embedUrl }}"
                                title="{{ $mediaTitle }}"
                                loading="lazy"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowfullscreen
                                referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    @else
                        <video controls preload="none" @if ($poster !== null) poster="{{ $poster }}" @endif>
                            <source src="{{ $localVideoSrc }}">
                            Ваш браузер не поддерживает воспроизведение видео.
                        </video>
                    @endif
                    @if (! empty($props['caption']) && is_string($props['caption']))
                        <p class="node__caption">{{ $props['caption'] }}</p>
                    @endif
                </div>
            @endif
        @elseif ($type === 'audio')
            @php
                $audioSrc = $cleanUrl($props['src'] ?? null);
            @endphp
            @if ($audioSrc !== null)
                <div class="node__audio">
                    <audio controls preload="none" src="{{ $audioSrc }}"></audio>
                    @if (! empty($props['caption']) && is_string($props['caption']))
                        <p class="node__caption">{{ $props['caption'] }}</p>
                    @endif
                </div>
            @endif
        @elseif ($type === 'document')
            @php
                $documentSrc = $cleanUrl($props['src'] ?? null);
                $documentLabel = ! empty($props['label']) && is_string($props['label']) ? $props['label'] : 'Скачать документ';
            @endphp
            <div class="node__document">
                @if ($documentSrc !== null)
                    <a class="button button--secondary" href="{{ $documentSrc }}" target="_blank" rel="noopener noreferrer">{{ $documentLabel }}</a>
                @else
                    <span class="node__caption">{{ $documentLabel }}</span>
                @endif
            </div>
        @elseif ($type === 'button')
            @php
                $buttonHref = $cleanUrl($props['href'] ?? null);
                $buttonLabel = ! empty($props['label']) && is_string($props['label'])
                    ? $props['label']
                    : ((string) ($props['text'] ?? 'Подробнее'));
                $variant = strtolower((string) ($props['variant'] ?? 'primary'));
                $variant = in_array($variant, ['primary', 'secondary', 'ghost'], true) ? $variant : 'primary';
                $targetBlank = ! empty($props['targetBlank']);
            @endphp
            <div class="node__button-wrap">
                @if ($buttonHref !== null)
                    <a class="button button--{{ $variant }} node__button"
                       href="{{ $buttonHref }}"
                       @if ($targetBlank) target="_blank" rel="noopener noreferrer" @endif>
                        {{ $buttonLabel }}
                    </a>
                @else
                    <button class="button button--{{ $variant }}" type="button">{{ $buttonLabel }}</button>
                @endif
            </div>
        @elseif ($type === 'card')
            @php
                $cardBody = $resolveBody($props);
                $cardHref = $cleanUrl($props['href'] ?? null);
                $cardTitle = ! empty($props['title']) && is_string($props['title']) ? $props['title'] : '';
                $cardIcon = ! empty($props['icon']) && is_string($props['icon']) ? $props['icon'] : '';
            @endphp
            <div class="node__card">
                @if ($cardIcon !== '')
                    <span class="node__card-icon" aria-hidden="true">{{ $cardIcon }}</span>
                @endif
                @if ($cardTitle !== '')
                    <h3 class="node__card-title">
                        @if ($cardHref !== null)
                            <a href="{{ $cardHref }}">{{ $cardTitle }}</a>
                        @else
                            {{ $cardTitle }}
                        @endif
                    </h3>
                @endif
                @if ($cardBody['value'] !== '')
                    <div class="node__card-body">
                        @if ($cardBody['rich'])
                            {!! $cardBody['value'] !!}
                        @else
                            {{ $cardBody['value'] }}
                        @endif
                    </div>
                @endif
            </div>
        @elseif ($type === 'accordion')
            @php
                $accordionBody = $resolveBody($props);
            @endphp
            @if ($accordionBody['value'] !== '')
                <div class="node__accordion">
                    <details class="node__accordion-item">
                        <summary>{{ ! empty($props['title']) && is_string($props['title']) ? $props['title'] : 'Подробнее' }}</summary>
                        <div class="node__accordion-body">
                            @if ($accordionBody['rich'])
                                {!! $accordionBody['value'] !!}
                            @else
                                {{ $accordionBody['value'] }}
                            @endif
                        </div>
                    </details>
                </div>
            @elseif (! empty($props['items']) && is_array($props['items']))
                <div class="node__accordion">
                    @foreach ($props['items'] as $item)
                        @if (is_array($item))
                            <details class="node__accordion-item">
                                <summary>{{ (string) ($item['title'] ?? '') }}</summary>
                                <div class="node__accordion-body">{{ (string) ($item['content'] ?? '') }}</div>
                            </details>
                        @endif
                    @endforeach
                </div>
            @endif
        @elseif ($type === 'divider')
            @php
                $orientation = strtolower((string) ($props['orientation'] ?? 'horizontal'));
            @endphp
            @if ($orientation === 'vertical')
                <div class="node__divider node__divider--vertical" role="separator" aria-orientation="vertical"></div>
            @else
                <hr class="node__divider">
            @endif
        @elseif ($type === 'icon')
            @php
                $iconName = strtolower((string) ($props['name'] ?? 'info'));
                $glyphs = [
                    'arrow' => '→', 'arrow-right' => '→', 'arrow-left' => '←', 'check' => '✓',
                    'star' => '★', 'info' => 'i', 'quote' => '❝', 'play' => '▶',
                    'mail' => '✉', 'phone' => '☎', 'print' => '⎙', 'qr' => '▦',
                ];
                $glyph = $glyphs[$iconName] ?? '•';
                $iconSize = (int) ($props['size'] ?? 24);
                $iconSizeClass = $iconSize <= 24 ? ' node__icon--small' : ($iconSize >= 48 ? ' node__icon--large' : '');
            @endphp
            <span class="node__icon{{ $iconSizeClass }}" aria-hidden="true">{{ $glyph }}</span>
            <span class="sr-only">{{ (string) ($props['name'] ?? 'Иконка') }}</span>
        @elseif ($type === 'spacer')
            @php
                $spacerHeight = max(4, min(400, (int) ($props['height'] ?? 32)));
            @endphp
            <div class="node__spacer" style="--spacer-height:{{ $spacerHeight }}px" aria-hidden="true"></div>
        @elseif ($type === 'map')
            @php
                $mapSrc = $cleanUrl($props['src'] ?? null);
                $mapAddress = ! empty($props['address']) && is_string($props['address']) ? $props['address'] : '';
            @endphp
            @if ($mapSrc !== null)
                <div class="node__map">
                    <iframe src="{{ $mapSrc }}"
                            title="{{ $mapAddress !== '' ? 'Карта: '.$mapAddress : 'Карта проезда' }}"
                            loading="lazy"
                            referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    @if ($mapAddress !== '')
                        <p class="node__map-address">{{ $mapAddress }}</p>
                    @endif
                </div>
            @elseif ($mapAddress !== '')
                <p class="node__map-address">{{ $mapAddress }}</p>
            @endif
        @elseif ($type === 'embed')
            @php
                $embedSrc = $cleanUrl($props['src'] ?? null);
                if ($embedSrc !== null && ! \App\Support\SafeUrl::isEmbedHost($embedSrc)) {
                    $embedSrc = null;
                }
                $embedTitle = ! empty($props['title']) && is_string($props['title']) ? $props['title'] : 'Встроенный материал';
            @endphp
            @if ($embedSrc !== null)
                <div class="node__embed">
                    <iframe src="{{ $embedSrc }}"
                            title="{{ $embedTitle }}"
                            loading="lazy"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                            referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            @endif
        @elseif ($type === 'section' && ! empty($props['title']) && is_string($props['title']))
            <h2 class="node__title">{{ $props['title'] }}</h2>
        @endif

        @if (! empty($node['children']) && is_array($node['children']))
            <div class="node__children">
                @foreach ($node['children'] as $child)
                    @include('public.partials.node', ['node' => $child, 'renderState' => $renderState, 'isCanvas' => $isCanvas])
                @endforeach
            </div>
        @endif
    </div>
@endif
