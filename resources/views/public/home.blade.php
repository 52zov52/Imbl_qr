@php
    $seo = is_array($seo ?? null) ? $seo : [];
    $catalogUrl = \Illuminate\Support\Facades\Route::has('catalog')
        ? route('catalog')
        : (\Illuminate\Support\Facades\Route::has('public.catalog')
            ? route('public.catalog')
            : url('/catalog'));
    $pageTitle = ! empty($seo['title']) && is_string($seo['title'])
        ? $seo['title']
        : 'QR-space — цифровые страницы Southern University (IMBL)';
    $pageDescription = ! empty($seo['description']) && is_string($seo['description'])
        ? $seo['description']
        : 'Каталог публичных страниц Южного университета (ИУБиП): QR-коды, описания и актуальная информация.';
    $ogImage = ! empty($seo['ogImage']) && is_string($seo['ogImage'])
        ? \App\Support\SafeUrl::sanitize($seo['ogImage'])
        : null;
    $noindex = ! empty($seo['noindex']);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A4093">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="{{ $noindex ? 'noindex,nofollow' : 'index,follow' }}">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ url('/') }}">
    @if ($ogImage !== null)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif

    @fonts
    @vite(['resources/css/app.css', 'resources/css/public.css'])
</head>
<body>
    @include('public.partials.site-header')

    <main id="main-content">
        <section class="hero" aria-labelledby="hero-title">
            <div class="site-shell hero__grid">
                <div class="hero__content">
                    <span class="eyebrow">ЮЖНЫЙ УНИВЕРСИТЕТ (ИУБиП)</span>
                    <h1 class="hero__title" id="hero-title">Страницы университета — всегда под рукой</h1>
                    <p class="hero__lead">
                        Отсканируйте QR-код или найдите нужную страницу в каталоге. Коротко, официально и без лишнего шума.
                    </p>
                    <div class="hero__actions">
                        <a class="button button--primary" href="{{ $catalogUrl }}">Перейти в каталог</a>
                        <a class="button button--secondary" href="#how-it-works">Как это работает</a>
                    </div>
                </div>

                <div class="hero__art" aria-hidden="true">
                    <span class="hero__art-label">Постоянный QR-код страницы</span>
                    <div class="hero__qr">
                        @foreach (range(1, 25) as $cell)
                            <span></span>
                        @endforeach
                    </div>
                    <div class="hero__art-footer">
                        <span>/q/{token}</span>
                        <span>→ /p/{public_id}</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="section" aria-labelledby="stats-title">
            <div class="site-shell">
                <div class="section__head">
                    <h2 class="section__title" id="stats-title">Каталог в цифрах</h2>
                    <p class="section__lead">Открытые страницы, просмотры и сканирования QR-кодов.</p>
                </div>
                <div class="stats">
                    <div class="stat">
                        <span class="stat__value">{{ number_format((int) ($stats['pages'] ?? 0), 0, ',', ' ') }}</span>
                        <span class="stat__label">страниц в каталоге</span>
                    </div>
                    <div class="stat">
                        <span class="stat__value">{{ number_format((int) ($stats['views'] ?? 0), 0, ',', ' ') }}</span>
                        <span class="stat__label">просмотров</span>
                    </div>
                    <div class="stat">
                        <span class="stat__value">{{ number_format((int) ($stats['scans'] ?? 0), 0, ',', ' ') }}</span>
                        <span class="stat__label">сканирований QR</span>
                    </div>
                </div>
            </div>
        </section>

        @if ($categories->isNotEmpty())
            <section class="section section--tint" aria-labelledby="categories-title">
                <div class="site-shell">
                    <div class="section__head">
                        <h2 class="section__title" id="categories-title">Категории</h2>
                        <p class="section__lead">Выберите раздел, чтобы увидеть страницы по теме.</p>
                    </div>
                    <div class="chips">
                        @foreach ($categories as $category)
                            <a class="chip" href="{{ $catalogUrl }}?category={{ rawurlencode($category->slug) }}">
                                {{ $category->name }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section class="section" aria-labelledby="featured-title">
            <div class="site-shell">
                <div class="section__head">
                    <h2 class="section__title" id="featured-title">Рекомендуемые страницы</h2>
                    <p class="section__lead">Материалы, которыми чаще всего делятся через QR-код.</p>
                </div>

                @if ($featuredPages->isNotEmpty())
                    <div class="card-grid">
                        @foreach ($featuredPages as $page)
                            <article class="page-card">
                                <div class="page-card__top">
                                    @if ($page->published_at)
                                        <span class="page-card__date">{{ $page->published_at->format('d.m.Y') }}</span>
                                    @endif
                                    @if ($page->views_count > 0)
                                        <span class="page-card__date">{{ number_format((int) $page->views_count, 0, ',', ' ') }} просмотров</span>
                                    @endif
                                </div>
                                <h3 class="page-card__title">
                                    <a href="{{ $page->publicUrl() }}">{{ $page->title }}</a>
                                </h3>
                                @if ($page->description)
                                    <p class="page-card__description">{{ \Illuminate\Support\Str::limit((string) $page->description, 150) }}</p>
                                @endif
                                @if ($page->categories->isNotEmpty())
                                    <div class="tag-row">
                                        @foreach ($page->categories as $category)
                                            <span class="tag">{{ $category->name }}</span>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="page-card__footer">
                                    <a class="page-card__link" href="{{ $page->publicUrl() }}">Открыть страницу →</a>
                                    <a class="page-card__qr" href="{{ $page->qrImageUrl() }}" aria-label="QR-код страницы «{{ $page->title }}»" download="qr-{{ $page->public_id }}.png">QR-код</a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="empty-state">
                        <span class="empty-state__icon" aria-hidden="true">▦</span>
                        <h2>Пока нет рекомендуемых страниц</h2>
                        <p>Загляните в каталог — там собраны все опубликованные материалы.</p>
                        <a class="button button--secondary" href="{{ $catalogUrl }}">Открыть каталог</a>
                    </div>
                @endif
            </div>
        </section>

        <section class="section section--tint" id="how-it-works" aria-labelledby="how-title">
            <div class="site-shell">
                <div class="section__head">
                    <h2 class="section__title" id="how-title">Как это работает</h2>
                    <p class="section__lead">Три шага от QR-кода до нужной информации.</p>
                </div>
                <div class="steps">
                    <div class="step">
                        <h3>Найдите страницу</h3>
                        <p>Воспользуйтесь каталогом, поиском или фильтрами по категориям и тегам.</p>
                    </div>
                    <div class="step">
                        <h3>Отсканируйте код</h3>
                        <p>QR-код ведёт на постоянный адрес страницы и не меняется при обновлении публикации.</p>
                    </div>
                    <div class="step">
                        <h3>Сохраните ссылку</h3>
                        <p>Кнопка копирования и печатная версия помогут использовать материал повторно.</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    @include('public.partials.site-footer')
</body>
</html>
