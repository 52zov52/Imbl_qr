@php
    $isPreview = (bool) ($isPreview ?? false);
    $document = is_array($document ?? null) ? $document : [];
    $documentSeo = is_array($document['seo'] ?? null) ? $document['seo'] : [];
    $mode = ($document['mode'] ?? 'sections') === 'canvas' ? 'canvas' : 'sections';
    $canvas = is_array($document['canvas'] ?? null) ? $document['canvas'] : [];
    $canvasWidth = max(320, min(2400, (int) ($canvas['width'] ?? 1200)));
    $canvasHeight = max(320, min(12000, (int) ($canvas['minHeight'] ?? 1600)));
    $background = \App\Support\PageDocument::normalizeBackground(is_array($document['background'] ?? null) ? $document['background'] : []);
    $documentNodes = is_array($document['nodes'] ?? null) ? $document['nodes'] : [];
    $renderState = (object) ['imageCount' => 0];

    $pageTitle = ! empty($documentSeo['title']) && is_string($documentSeo['title'])
        ? $documentSeo['title']
        : $page->title;
    $pageDescription = ! empty($documentSeo['description']) && is_string($documentSeo['description'])
        ? $documentSeo['description']
        : ((string) ($page->description ?? '') !== '' ? (string) $page->description : 'Страница проекта «Книга памяти: Символы Победы», Южный университет (ИУБиП).');
    $ogImage = ! empty($documentSeo['ogImage']) && is_string($documentSeo['ogImage'])
        ? \App\Support\SafeUrl::sanitize($documentSeo['ogImage'])
        : null;
    $noindex = $isPreview || ! empty($documentSeo['noindex']) || ($page->indexable ?? true) === false;
    $canonicalUrl = $isPreview ? null : $page->publicUrl();
    $copyUrl = $page->publicUrl();

    $surfaceStyles = [];
    if ($mode === 'canvas') {
        $surfaceStyles[] = '--doc-canvas-width:'.$canvasWidth.'px';
        $surfaceStyles[] = '--doc-canvas-height:'.$canvasHeight.'px';
    }
    if ($background['type'] === 'gradient' || $background['type'] === 'pattern') {
        $gradientFrom = \App\Support\StyleCompiler::color((string) $background['gradientFrom']) ?? '#7A2020';
        $gradientTo = \App\Support\StyleCompiler::color((string) $background['gradientTo']) ?? '#3A1C18';
        $surfaceStyles[] = 'background-image:linear-gradient('.(int) $background['angle'].'deg,'.$gradientFrom.','.$gradientTo.')';
    } elseif ($background['type'] === 'color') {
        $surfaceStyles[] = 'background-color:'.$background['color'];
    }
    $surfaceStyle = implode(';', $surfaceStyles);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#7A2020">
    <link rel="icon" href="{{ asset('images/branding/university-logo.svg') }}" type="image/svg+xml">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="{{ $noindex ? 'noindex,nofollow' : 'index,follow' }}">
    @if ($canonicalUrl !== null)
        <link rel="canonical" href="{{ $canonicalUrl }}">
    @endif
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    @if ($canonicalUrl !== null)
        <meta property="og:url" content="{{ $canonicalUrl }}">
    @endif
    @if ($ogImage !== null)
        <meta property="og:image" content="{{ $ogImage }}">
    @else
        <meta property="og:image" content="{{ asset('images/victory/sambek-monument.jpg') }}">
    @endif

    @fonts
    @vite(['resources/css/app.css', 'resources/css/public.css'])
</head>
<body class="{{ $isPreview ? 'is-preview' : '' }}" @if ($isPreview) data-track="false" @endif>
    @if ($isPreview)
        <div class="preview-bar" role="status">
            <span>Предпросмотр черновика</span>
            <span>· изменения не опубликованы, индексация отключена</span>
        </div>
    @endif

    @include('public.partials.site-header')
    @include('public.partials.flash')

    <main id="main-content">
        <section class="page-hero" aria-labelledby="page-title">
            <div class="site-shell page-hero__inner">
                <span class="eyebrow">{{ $isPreview ? 'Черновик' : 'Опубликованная страница' }}</span>
                <h1 class="page-hero__title" id="page-title">{{ $page->title }}</h1>
                @if ($page->description)
                    <p class="page-hero__lead">{{ $page->description }}</p>
                @endif
                <div class="page-hero__meta">
                    @if ($page->published_at)
                        <span>Опубликовано {{ $page->published_at->format('d.m.Y') }}</span>
                    @endif
                    <span>{{ number_format((int) ($page->views_count ?? 0), 0, ',', ' ') }} просмотров</span>
                    <span>{{ number_format((int) ($page->scans_count ?? 0), 0, ',', ' ') }} сканирований</span>
                </div>
                @if ($page->categories->isNotEmpty() || $page->tags->isNotEmpty())
                    <div class="tag-row">
                        @foreach ($page->categories as $category)
                            <span class="tag">{{ $category->name }}</span>
                        @endforeach
                        @foreach ($page->tags as $tag)
                            <span class="tag">#{{ $tag->name }}</span>
                        @endforeach
                    </div>
                @endif
                <div class="page-hero__actions">
                    <button class="button button--secondary" type="button" data-copy-link data-copy-url="{{ $copyUrl }}" aria-describedby="copy-status">
                        <span data-copy-label>Скопировать ссылку</span>
                    </button>
                    <span class="copy-status" id="copy-status" role="status" aria-live="polite"></span>
                    <button class="button button--ghost" type="button" data-print>Печать</button>
                </div>
            </div>
        </section>

        <div class="site-shell page-layout">
            <div class="page-layout__body">
                <section class="document-surface {{ $mode === 'canvas' ? 'is-canvas' : 'is-sections' }}"
                         @if ($surfaceStyle !== '') style="{{ $surfaceStyle }}" @endif
                         aria-label="Содержимое страницы">
                    @if ($background['type'] === 'image' && $background['imageUrl'])
                        <img class="document-surface__bg" src="{{ $background['imageUrl'] }}" alt="" aria-hidden="true" decoding="async">
                        @if ($background['overlayOpacity'] > 0)
                            <span class="document-surface__overlay"
                                  style="background-color:{{ $background['overlayColor'] }};opacity:{{ (float) $background['overlayOpacity'] }}@if ($background['blur'] > 0);backdrop-filter:blur({{ (int) $background['blur'] }}px)@endif"
                                  aria-hidden="true"></span>
                        @endif
                    @endif

                    <div class="document-surface__content">
                        @if ($documentNodes === [])
                            <p class="document-empty">Содержимое страницы пока пусто.</p>
                        @else
                            @foreach ($documentNodes as $node)
                                @include('public.partials.node', ['node' => $node, 'renderState' => $renderState, 'isCanvas' => $mode === 'canvas'])
                            @endforeach
                        @endif
                    </div>
                </section>
            </div>

            <aside class="page-aside" aria-label="Дополнительная информация">
                <div class="aside-card qr-card">
                    <h2>QR-код страницы</h2>
                    <a class="qr-card__frame" href="{{ $page->qrImageUrl() }}" aria-label="Открыть QR-код страницы «{{ $page->title }}»">
                        <img src="{{ $page->qrImageUrl() }}" alt="QR-код страницы «{{ $page->title }}»" width="190" height="190" loading="lazy" decoding="async">
                    </a>
                    <p>Код ведёт на постоянный адрес и не меняется при публикации.</p>
                    <a class="button button--ghost" href="{{ $page->qrImageUrl() }}" download="qr-{{ $page->public_id }}.png">Скачать QR-код</a>
                </div>

                @if ($relatedPages->isNotEmpty())
                    <div class="aside-card">
                        <h2>Похожие страницы</h2>
                        <div class="related-list">
                            @foreach ($relatedPages as $relatedPage)
                                <a class="related-link" href="{{ $relatedPage->publicUrl() }}">{{ $relatedPage->title }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="aside-card">
                    <h2>Поделиться</h2>
                    <p class="node__caption">Постоянная ссылка на страницу:</p>
                    <p class="node__caption" style="overflow-wrap: anywhere;">{{ $copyUrl }}</p>
                </div>
            </aside>
        </div>
    </main>

    @include('public.partials.site-footer')

    <script>
        (() => {
            const copyButton = document.querySelector('[data-copy-link]');
            const copyStatus = document.getElementById('copy-status');
            const copyLabel = copyButton ? copyButton.querySelector('[data-copy-label]') : null;
            const printButton = document.querySelector('[data-print]');

            if (copyButton) {
                copyButton.addEventListener('click', async () => {
                    const url = copyButton.dataset.copyUrl || '';
                    try {
                        if (!navigator.clipboard || !navigator.clipboard.writeText) {
                            throw new Error('Clipboard API unavailable');
                        }
                        await navigator.clipboard.writeText(url);
                        if (copyLabel) {
                            copyLabel.textContent = 'Скопировано';
                        }
                        if (copyStatus) {
                            copyStatus.textContent = 'Ссылка скопирована';
                        }
                        window.setTimeout(() => {
                            if (copyLabel) {
                                copyLabel.textContent = 'Скопировать ссылку';
                            }
                        }, 2200);
                    } catch (error) {
                        if (copyStatus) {
                            copyStatus.textContent = 'Не удалось скопировать ссылку. Выделите адрес вручную.';
                        }
                    }
                });
            }

            if (printButton) {
                printButton.addEventListener('click', () => window.print());
            }
        })();
    </script>
</body>
</html>
