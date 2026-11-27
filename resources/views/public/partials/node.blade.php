@php
    $node = is_array($node ?? null) ? $node : [];
    $renderState = $renderState ?? (object) ['imageCount' => 0];
    $isCanvas = $isCanvas ?? false;
    $type = (string) ($node['type'] ?? 'group');
    $props = is_array($node['props'] ?? null) ? $node['props'] : [];
    $styles = is_array($node['styles'] ?? null) ? $node['styles'] : [];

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

    // Per-field limits keep adaptive values usable on a phone even when an old
    // document contains an extreme number saved by an earlier editor version.
    $responsiveLimits = [
        'x' => [-320, 320],
        'y' => [-320, 320],
        'w' => [16, 2400],
        'h' => [16, 2400],
        'fontSize' => [10, 48],
        'padding' => [0, 64],
        'width' => [16, 2400],
        'height' => [16, 2400],
    ];

    $responsiveValue = static function (string $key, mixed $value, array $meta) use ($responsiveLimits): ?string {
        if ($meta['enum']) {
            return in_array((string) $value, ['left', 'center', 'right', 'justify'], true) ? (string) $value : null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        [$min, $max] = $responsiveLimits[$key] ?? [-5000, 12000];

        return round(max($min, min($max, (float) $value)), 2).$meta['unit'];
    };

    $responsiveAttributes = static function (array $node) use ($fieldMap, $responsiveValue): array {
        $vars = [];
        $classes = [];

        foreach (['mobile', 'tablet', 'desktop'] as $breakpoint) {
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

        return [
            'vars' => implode(';', array_values(array_unique($vars))),
            'classes' => implode(' ', array_values(array_unique($classes))),
        ];
    };

    $responsive = $responsiveAttributes($node);
    $baseStyle = \App\Support\StyleCompiler::css($styles);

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

    $srcsetFor = static function (array $source) use ($cleanUrl): string {
        $variants = [];
        foreach (['variants', 'imageVariants'] as $key) {
            if (! empty($source[$key]) && is_array($source[$key])) {
                $variants = $source[$key];
                break;
            }
        }

        $namedWidths = ['thumb' => 320, 'sm' => 640, 'md' => 1024, 'lg' => 1600];
        $pairs = [];
        foreach ($variants as $variant => $url) {
            $safe = $cleanUrl($url);
            if ($safe === null) {
                continue;
            }

            $name = strtolower((string) $variant);
            if (ctype_digit($name) && (int) $name > 0) {
                $descriptor = (int) $name.'w';
            } elseif (isset($namedWidths[$name])) {
                $descriptor = $namedWidths[$name].'w';
            } elseif (preg_match('/^\d+(?:\.\d+)?x$/', $name)) {
                $descriptor = $name;
            } else {
                continue;
            }

            $pairs[$descriptor] = $safe.' '.$descriptor;
        }

        ksort($pairs, SORT_NUMERIC);

        return implode(', ', $pairs);
    };

    $safeMime = static function (mixed $value): ?string {
        $mime = strtolower(trim(is_string($value) ? $value : ''));

        return preg_match('#^video/[a-z0-9][a-z0-9.+-]{0,20}$#', $mime) === 1 ? $mime : null;
    };

    $mimeForUrl = static function (string $url): ?string {
        $path = parse_url($url, PHP_URL_PATH);
        $extension = strtolower(pathinfo(is_string($path) ? $path : '', PATHINFO_EXTENSION));

        return match ($extension) {
            'mp4', 'm4v' => 'video/mp4',
            'webm' => 'video/webm',
            'ogv', 'ogg' => 'video/ogg',
            'mov' => 'video/quicktime',
            default => null,
        };
    };

    $loadingPreference = strtolower(trim((string) ($props['loading'] ?? '')));
    $loadAttributes = function () use ($renderState, $loadingPreference): array {
        $isFirst = $renderState->imageCount === 0;
        $renderState->imageCount++;

        if ($loadingPreference === 'eager' || $loadingPreference === 'lazy') {
            return $loadingPreference === 'eager'
                ? ['loading' => 'eager', 'fetchpriority' => 'high']
                : ['loading' => 'lazy'];
        }

        return $isFirst
            ? ['loading' => 'eager', 'fetchpriority' => 'high']
            : ['loading' => 'lazy'];
    };

    $fit = 'cover';
    foreach ([$props['fit'] ?? null, $styles['objectFit'] ?? null] as $candidate) {
        $candidateFit = strtolower(trim(is_string($candidate) ? $candidate : ''));
        if (in_array($candidateFit, ['contain', 'cover', 'fill', 'none', 'scale-down'], true)) {
            $fit = $candidateFit;
            break;
        }
    }

    $radius = max(0, min(64, (int) ($props['radius'] ?? 0)));
    $scaleCandidate = $props['scale'] ?? null;
    $mediaScale = is_numeric($scaleCandidate)
        ? max(10, min(100, (int) round((float) $scaleCandidate)))
        : null;
    $mediaScaleStyle = $mediaScale !== null ? 'width:'.$mediaScale.'%' : '';
    $sizesAttribute = ($type === 'gallery' || $type === 'slider')
        ? '(max-width: 639px) 100vw, (max-width: 1023px) 50vw, 33vw'
        : '(max-width: 639px) 100vw, 720px';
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
                $tone = strtolower(trim((string) ($props['tone'] ?? '')));
                if (! in_array($tone, ['info', 'success', 'warning', 'danger'], true)) {
                    $tone = 'info';
                }
            @endphp
            <aside class="node__callout node__callout--{{ $tone }}" role="note">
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
                $ordered = ! empty($props['ordered']);
            @endphp
            @if ($body['value'] !== '')
                <div class="node__text">
                    @if ($body['rich'])
                        {!! $body['value'] !!}
                    @else
                        {{ $body['value'] }}
                    @endif
                </div>
            @endif
            @if (! empty($props['items']) && is_array($props['items']))
                <{{ $ordered ? 'ol' : 'ul' }} class="node__text">
                    @foreach ($props['items'] as $item)
                        @php
                            $item = is_array($item) ? $item : [];
                            $itemBody = $resolveBody($item);
                        @endphp
                        <li>
                            @if ($itemBody['rich'])
                                {!! $itemBody['value'] !!}
                            @else
                                {{ $itemBody['value'] !== '' ? $itemBody['value'] : (string) ($item['text'] ?? $item['label'] ?? '') }}
                            @endif
                        </li>
                    @endforeach
                </{{ $ordered ? 'ol' : 'ul' }}>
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
                    $imageHref = $cleanUrl($props['href'] ?? null);
                    $load = $loadAttributes();
                    $imageStyle = 'object-fit:'.$fit
                        .($radius > 0 ? ';border-radius:'.$radius.'px' : '')
                        .($imageWidth !== null ? ';width:min(100%,'.$imageWidth.'px)' : '')
                        .($imageWidth !== null && $imageHeight !== null ? ';aspect-ratio:'.$imageWidth.'/'.$imageHeight : '')
                        .';height:auto;max-width:100%';
                @endphp
                <figure class="node__image node__image--{{ $fit }}"@if ($mediaScaleStyle !== '') style="{{ $mediaScaleStyle }}"@endif>
                    @if ($imageHref !== null)
                        <a href="{{ $imageHref }}">
                    @endif
                        <img src="{{ $imageSrc }}"
                             @if ($imageSrcset !== '') srcset="{{ $imageSrcset }}" @endif
                             sizes="{{ $sizesAttribute }}"
                             alt="{{ (string) ($props['alt'] ?? '') }}"
                             @if ($imageWidth !== null) width="{{ $imageWidth }}" @endif
                             @if ($imageHeight !== null) height="{{ $imageHeight }}" @endif
                             loading="{{ $load['loading'] }}"
                             @if (isset($load['fetchpriority'])) fetchpriority="{{ $load['fetchpriority'] }}" @endif
                             decoding="async"
                             style="{{ $imageStyle }}"
                             class="@if ($radius > 0) is-rounded @endif">
                    @if ($imageHref !== null)
                        </a>
                    @endif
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
                $galleryColumns = isset($props['columns']) && is_numeric($props['columns'])
                    ? max(1, min(6, (int) $props['columns']))
                    : null;
                $galleryStyleParts = [];
                if ($mediaScaleStyle !== '') {
                    $galleryStyleParts[] = $mediaScaleStyle;
                }
                if ($galleryColumns !== null && $type !== 'slider') {
                    $galleryStyleParts[] = 'grid-template-columns:repeat('.$galleryColumns.',minmax(0,1fr))';
                }
                $galleryStyle = implode(';', $galleryStyleParts);
            @endphp
            @if ($galleryItems !== [])
                <div class="node__gallery @if ($type === 'slider') node__slider @endif"
                     @if ($galleryStyle !== '') style="{{ $galleryStyle }}" @endif
                     @if ($type === 'slider') role="region" aria-label="Галерея изображений" tabindex="0" @else role="group" aria-label="Галерея изображений" @endif>
                    @foreach ($galleryItems as $item)
                        @php
                            $item = is_array($item) ? $item : [];
                            $itemSrc = $cleanUrl($item['src'] ?? $item['url'] ?? $item['imageUrl'] ?? null);
                        @endphp
                        @if ($itemSrc !== null)
                            @php
                                $load = $loadAttributes();
                                $itemFit = $fit;
                                $candidateItemFit = strtolower(trim(is_string($item['fit'] ?? null) ? $item['fit'] : ''));
                                if (in_array($candidateItemFit, ['contain', 'cover', 'fill', 'none', 'scale-down'], true)) {
                                    $itemFit = $candidateItemFit;
                                }
                                $itemRadius = isset($item['radius']) && is_numeric($item['radius'])
                                    ? max(0, min(64, (int) $item['radius']))
                                    : $radius;
                                $itemStyle = 'object-fit:'.$itemFit.($itemRadius > 0 ? ';border-radius:'.$itemRadius.'px' : '');
                                $itemSrcset = $srcsetFor($item);
                            @endphp
                            <figure class="node__gallery-item node__gallery-item--{{ $itemFit }}">
                                <img src="{{ $itemSrc }}"
                                     @if ($itemSrcset !== '') srcset="{{ $itemSrcset }}" @endif
                                     sizes="{{ $sizesAttribute }}"
                                     alt="{{ (string) ($item['alt'] ?? '') }}"
                                     loading="{{ $load['loading'] }}"
                                     @if (isset($load['fetchpriority'])) fetchpriority="{{ $load['fetchpriority'] }}" @endif
                                     decoding="async"
                                     style="{{ $itemStyle }}"
                                     class="@if ($itemRadius > 0) is-rounded @endif">
                                @if (! empty($item['caption']) && is_string($item['caption']))
                                    <figcaption class="node__caption">{{ $item['caption'] }}</figcaption>
                                @endif
                            </figure>
                        @endif
                    @endforeach
                </div>
                @if (! empty($props['caption']) && is_string($props['caption']))
                    <p class="node__caption">{{ $props['caption'] }}</p>
                @endif
            @endif
        @elseif ($type === 'video')
            @php
                $provider = strtolower(trim((string) ($props['provider'] ?? '')));
                $rawVideoSrc = is_string($props['src'] ?? null) ? $props['src'] : null;
                $rawVideoEmbed = is_string($props['embedUrl'] ?? null) ? $props['embedUrl'] : null;
                $embedProviders = ['youtube', 'youtube-nocookie', 'youtu.be', 'vimeo', 'rutube', 'vk', 'embed'];

                $videoEmbedUrl = null;
                foreach (array_values(array_filter([$rawVideoEmbed, $rawVideoSrc], static fn ($value): bool => is_string($value) && $value !== '')) as $candidate) {
                    $converted = \App\Support\SafeUrl::embedUrl($candidate);
                    if ($converted !== null) {
                        $videoEmbedUrl = $converted;
                        break;
                    }
                }

                $videoPath = $rawVideoSrc !== null ? (string) (parse_url($rawVideoSrc, PHP_URL_PATH) ?? $rawVideoSrc) : '';
                $hasVideoExtension = preg_match('/\.(mp4|m4v|webm|ogv|ogg|mov)(?:[?#]|$)/i', $videoPath) === 1;
                $isLocalPath = $rawVideoSrc !== null && preg_match('~^/(?:storage|images)/~', $rawVideoSrc) === 1;
                $isExplicitEmbedProvider = in_array($provider, $embedProviders, true);
                $useLocalVideo = $rawVideoSrc !== null
                    && ! $isExplicitEmbedProvider
                    && ($provider === 'local' || $provider === '' || $hasVideoExtension || $isLocalPath);
                $localVideoSrc = $videoEmbedUrl === null && $useLocalVideo ? $cleanUrl($rawVideoSrc) : null;

                $poster = $cleanUrl($props['poster'] ?? null);
                $mediaTitle = ! empty($props['title']) && is_string($props['title']) ? $props['title'] : 'Видео';
                $aspectCandidate = trim(is_string($props['aspect'] ?? null) ? $props['aspect'] : '');
                $videoAspect = preg_match('/^\d{1,2}\s*\/\s*\d{1,2}$/', $aspectCandidate) === 1
                    ? preg_replace('/\s+/', '', $aspectCandidate)
                    : null;
                $videoSources = [];
                if ($localVideoSrc !== null) {
                    $seenSources = [];
                    $sourceCandidates = [[$localVideoSrc, $safeMime($props['mimeType'] ?? null) ?? $mimeForUrl($localVideoSrc)]];
                    $videoVariants = is_array($props['variants'] ?? null) ? $props['variants'] : [];
                    foreach (['sd', 'hd'] as $variantName) {
                        if (! isset($videoVariants[$variantName])) {
                            continue;
                        }

                        $variantSrc = $cleanUrl($videoVariants[$variantName]);
                        if ($variantSrc !== null) {
                            $sourceCandidates[] = [$variantSrc, $mimeForUrl($variantSrc) ?? $mimeForUrl($localVideoSrc)];
                        }
                    }

                    foreach ($sourceCandidates as [$sourceSrc, $sourceType]) {
                        if (isset($seenSources[$sourceSrc])) {
                            continue;
                        }
                        $seenSources[$sourceSrc] = true;
                        $videoSources[] = ['src' => $sourceSrc, 'type' => $sourceType];
                    }
                }
            @endphp
            @if ($videoEmbedUrl !== null || $localVideoSrc !== null)
                @php
                    $videoStyleParts = [];
                    if ($videoAspect !== null) {
                        $videoStyleParts[] = '--video-aspect:'.$videoAspect;
                    }
                    if ($mediaScaleStyle !== '') {
                        $videoStyleParts[] = $mediaScaleStyle;
                    }
                    $videoStyle = implode(';', $videoStyleParts);
                @endphp
                <div class="node__video"@if ($videoStyle !== '') style="{{ $videoStyle }}"@endif>
                    @if ($videoEmbedUrl !== null)
                        <iframe src="{{ $videoEmbedUrl }}"
                                title="{{ $mediaTitle }}"
                                loading="lazy"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowfullscreen
                                referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    @else
                        <video controls preload="none"@if ($poster !== null) poster="{{ $poster }}"@endif>
                            @foreach ($videoSources as $source)
                                <source src="{{ $source['src'] }}"@if ($source['type'] !== null) type="{{ $source['type'] }}"@endif>
                            @endforeach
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
                $audioControls = array_key_exists('controls', $props) ? (bool) $props['controls'] : true;
            @endphp
            @if ($audioSrc !== null)
                <div class="node__audio">
                    <audio preload="none" src="{{ $audioSrc }}" @if ($audioControls) controls @endif></audio>
                    @if (! empty($props['caption']) && is_string($props['caption']))
                        <p class="node__caption">{{ $props['caption'] }}</p>
                    @endif
                </div>
            @endif
        @elseif ($type === 'document')
            @php
                $documentSrc = $cleanUrl($props['src'] ?? null);
                $documentLabel = ! empty($props['label']) && is_string($props['label']) ? $props['label'] : 'Скачать документ';
                $documentFiles = is_array($props['files'] ?? null) ? $props['files'] : [];
            @endphp
            <div class="node__document">
                @if ($documentSrc !== null)
                    <a class="button button--secondary" href="{{ $documentSrc }}" target="_blank" rel="noopener noreferrer">{{ $documentLabel }}</a>
                @endif
                @foreach ($documentFiles as $file)
                    @php
                        $file = is_array($file) ? $file : [];
                        $fileHref = $cleanUrl($file['src'] ?? $file['url'] ?? $file['href'] ?? null);
                        $fileLabel = ! empty($file['label']) && is_string($file['label'])
                            ? $file['label']
                            : ((string) ($file['title'] ?? $file['text'] ?? 'Скачать файл'));
                    @endphp
                    @if ($fileHref !== null)
                        <a class="button button--ghost" href="{{ $fileHref }}" target="_blank" rel="noopener noreferrer">{{ $fileLabel }}</a>
                    @endif
                @endforeach
                @if ($documentSrc === null && $documentFiles === [])
                    <span class="node__caption">{{ $documentLabel }}</span>
                @endif
                @if (! empty($props['caption']) && is_string($props['caption']))
                    <span class="node__caption">{{ $props['caption'] }}</span>
                @endif
            </div>
        @elseif ($type === 'button')
            @php
                $buttonHref = $cleanUrl($props['href'] ?? $props['url'] ?? null);
                $buttonLabel = ! empty($props['label']) && is_string($props['label'])
                    ? $props['label']
                    : ((string) ($props['text'] ?? 'Подробнее'));
                $variant = strtolower((string) ($props['variant'] ?? 'primary'));
                $variant = in_array($variant, ['primary', 'secondary', 'accent', 'ghost'], true) ? $variant : 'primary';
                $targetBlank = ! empty($props['targetBlank']);
            @endphp
            <div class="node__button-wrap">
                @if ($buttonHref !== null)
                    <a class="button button--{{ $variant }} node__button"
                       href="{{ $buttonHref }}"
                       @if ($targetBlank) target="_blank" rel="noopener noreferrer" @endif>
                        @if (! empty($props['icon']) && is_string($props['icon']))<span aria-hidden="true">{{ $props['icon'] }}</span>@endif
                        {{ $buttonLabel }}
                    </a>
                @else
                    <span class="button button--{{ $variant }} node__button node__button--disabled" aria-disabled="true">
                        @if (! empty($props['icon']) && is_string($props['icon']))<span aria-hidden="true">{{ $props['icon'] }}</span>@endif
                        {{ $buttonLabel }}
                    </span>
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
                @if (! empty($props['subtitle']) && is_string($props['subtitle']))
                    <p class="node__caption">{{ $props['subtitle'] }}</p>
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
            @if ($accordionBody['value'] !== '' || (! empty($props['items']) && is_array($props['items'])))
                <div class="node__accordion">
                    @if ($accordionBody['value'] !== '')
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
                    @endif
                    @if (! empty($props['items']) && is_array($props['items']))
                        @foreach ($props['items'] as $item)
                            @if (is_array($item))
                                @php $itemBody = $resolveBody($item); @endphp
                                <details class="node__accordion-item">
                                    <summary>{{ (string) ($item['title'] ?? '') }}</summary>
                                    <div class="node__accordion-body">
                                        @if ($itemBody['rich'])
                                            {!! $itemBody['value'] !!}
                                        @else
                                            {{ $itemBody['value'] }}
                                        @endif
                                    </div>
                                </details>
                            @endif
                        @endforeach
                    @endif
                </div>
            @endif
        @elseif ($type === 'divider')
            @php
                $orientation = strtolower((string) ($props['orientation'] ?? 'horizontal'));
                $dividerLabel = ! empty($props['label']) && is_string($props['label']) ? $props['label'] : '';
            @endphp
            @if ($orientation === 'vertical')
                <div class="node__divider node__divider--vertical" role="separator" aria-orientation="vertical"></div>
            @elseif ($dividerLabel !== '')
                <div class="node__divider node__divider--labelled" role="separator" aria-orientation="horizontal">
                    <span>{{ $dividerLabel }}</span>
                </div>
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
                $iconSize = max(12, min(72, (int) ($props['size'] ?? 24)));
                $iconSizeClass = $iconSize <= 24 ? ' node__icon--small' : ($iconSize >= 48 ? ' node__icon--large' : '');
                $iconColor = \App\Support\StyleCompiler::color((string) ($props['color'] ?? ''));
                $iconStyle = $iconColor !== null ? 'color:'.$iconColor.';font-size:'.$iconSize.'px' : 'font-size:'.$iconSize.'px';
                $iconLabel = ! empty($props['label']) && is_string($props['label']) ? $props['label'] : ((string) ($props['name'] ?? 'Иконка'));
            @endphp
            <span class="node__icon{{ $iconSizeClass }}" style="{{ $iconStyle }}" aria-hidden="true">{{ $glyph }}</span>
            <span class="sr-only">{{ $iconLabel }}</span>
        @elseif ($type === 'spacer')
            @php
                $spacerHeight = max(4, min(400, (int) ($props['height'] ?? 32)));
            @endphp
            <div class="node__spacer" style="--spacer-height:{{ $spacerHeight }}px" aria-hidden="true"></div>
        @elseif ($type === 'map')
            @php
                $mapSrc = $cleanUrl($props['src'] ?? null);
                $mapAddress = ! empty($props['address']) && is_string($props['address']) ? $props['address'] : '';
                $mapTitle = ! empty($props['title']) && is_string($props['title'])
                    ? $props['title']
                    : ($mapAddress !== '' ? 'Карта: '.$mapAddress : 'Карта проезда');
            @endphp
            @if ($mapSrc !== null)
                <div class="node__map">
                    <iframe src="{{ $mapSrc }}"
                            title="{{ $mapTitle }}"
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
                $embedSrc = null;
                foreach (['embedUrl', 'src'] as $embedKey) {
                    $candidate = is_string($props[$embedKey] ?? null) ? $props[$embedKey] : null;
                    if ($candidate === null) {
                        continue;
                    }

                    $converted = \App\Support\SafeUrl::embedUrl($candidate);
                    if ($converted !== null) {
                        $embedSrc = $converted;
                        break;
                    }

                    $safeCandidate = $cleanUrl($candidate);
                    if ($safeCandidate !== null
                        && \App\Support\SafeUrl::isEmbedHost($safeCandidate)
                        && preg_match('~/(embed|video_ext)(/|\?)~i', (string) (parse_url($safeCandidate, PHP_URL_PATH) ?? '')) === 1) {
                        $embedSrc = $safeCandidate;
                        break;
                    }
                }

                if ($embedSrc !== null && ! \App\Support\SafeUrl::isEmbedHost($embedSrc)) {
                    $embedSrc = null;
                }

                $embedTitle = ! empty($props['title']) && is_string($props['title']) ? $props['title'] : 'Встроенный материал';
                $aspect = trim(is_string($props['aspect'] ?? null) ? $props['aspect'] : '');
                $embedStyle = preg_match('/^\d{1,2}\s*\/\s*\d{1,2}$/', $aspect) === 1
                    ? 'aspect-ratio:'.str_replace(' ', '', $aspect)
                    : '';
            @endphp
            @if ($embedSrc !== null)
                <div class="node__embed">
                    <iframe src="{{ $embedSrc }}"
                            title="{{ $embedTitle }}"
                            @if ($embedStyle !== '') style="{{ $embedStyle }}" @endif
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
