@php
    $seo = is_array($seo ?? null) ? $seo : [];
    $catalogUrl = \Illuminate\Support\Facades\Route::has('catalog')
        ? route('catalog')
        : (\Illuminate\Support\Facades\Route::has('public.catalog')
            ? route('public.catalog')
            : url('/catalog'));
    $pageTitle = ! empty($seo['title']) && is_string($seo['title'])
        ? $seo['title']
        : 'Книга памяти: Символы Победы - цифровые страницы Южного университета (ИУБиП)';
    $pageDescription = ! empty($seo['description']) && is_string($seo['description'])
        ? $seo['description']
        : 'Страницы проекта «Книга памяти: Символы Победы» о Самбекских высотах, Знамени Победы и георгиевской ленте.';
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
    <meta name="theme-color" content="#7A2020">
    <link rel="icon" href="{{ asset('images/branding/university-logo.svg') }}" type="image/svg+xml">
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
    @else
        <meta property="og:image" content="{{ asset('images/victory/sambek-monument.jpg') }}">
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
                    <span class="tag tag--hero">Самбекские высоты</span>
                    <h1 class="hero__title" id="hero-title">Книга памяти: Символы Победы</h1>
                    <div class="hero__actions">
                        <a class="button button--primary" href="{{ $catalogUrl }}">Перейти в каталог</a>
                        <a class="button button--secondary" href="#symbols">Символы памяти</a>
                        <a class="button button--quiet" href="{{ route('admin.login') }}">Вход для администрации</a>
                    </div>
                </div>
                <div class="hero__visual">
                    <figure class="hero__photo">
                        <img src="{{ asset('images/victory/sambek-monument.jpg') }}"
                             alt="Памятник на мемориальном комплексе «Самбекские высоты»"
                             width="1600" height="1067" decoding="async" fetchpriority="high">
                        <figcaption>Мемориал «Самбекские высоты», Таганрог</figcaption>
                    </figure>
                    <img class="hero__ribbon" src="{{ asset('images/victory/st-george-ribbon.svg') }}"
                         alt="" width="724" height="1006" decoding="async">
                    <span class="hero__badge hero__badge--top">1941-1945</span>
                </div>
            </div>
        </section>

        <section class="section" aria-labelledby="stats-title">
            <div class="site-shell">
                <div class="section__head">
                    <h2 class="section__title" id="stats-title">Что опубликовано</h2>
                    <p class="section__lead">Количество страниц, просмотров и сканирований QR-кодов в каталоге.</p>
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

        <section class="section" aria-labelledby="featured-title">
            <div class="site-shell">
                <div class="section__head">
                    <h2 class="section__title" id="featured-title">Новые страницы</h2>
                    <p class="section__lead">Последние опубликованные материалы каталога.</p>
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
                        <h2>Опубликованных страниц пока нет</h2>
                        <p>После публикации материал появится здесь и в каталоге.</p>
                        <a class="button button--secondary" href="{{ $catalogUrl }}">Открыть каталог</a>
                    </div>
                @endif
            </div>
        </section>

        <section class="section section--tint" id="symbols" aria-labelledby="symbols-title">
            <div class="site-shell">
                <div class="section__head">
                    <h2 class="section__title" id="symbols-title">Символы памяти</h2>
                </div>
                <div class="symbols-grid">
                    <article class="symbol-card">
                        <div class="symbol-card__media symbol-card__media--ribbon">
                            <img src="{{ asset('images/victory/st-george-ribbon.svg') }}"
                                 alt="Георгиевская лента" width="724" height="1006" loading="lazy">
                        </div>
                        <h3>Георгиевская лента</h3>
                        <p>Чёрно-оранжевая лента ордена Святого Георгия, знак памяти о подвиге солдат.</p>
                    </article>
                    <article class="symbol-card">
                        <div class="symbol-card__media">
                            <img src="{{ asset('images/victory/victory-banner.jpg') }}"
                                 alt="Знамя Победы" width="1600" height="892" loading="lazy">
                        </div>
                        <h3>Знамя Победы</h3>
                        <p>Флаг 150-й стрелковой дивизии, водружённый над Рейхстагом в мае 1945 года.</p>
                    </article>
                    <article class="symbol-card">
                        <div class="symbol-card__media">
                            <img src="{{ asset('images/victory/sambek-monument.jpg') }}"
                                 alt="Мемориальный комплекс «Самбекские высоты»" width="1600" height="1067" loading="lazy">
                        </div>
                        <h3>Самбекские высоты</h3>
                        <p>Мемориальный комплекс у Таганрога на месте боёв Миусского фронта.</p>
                    </article>
                </div>
            </div>
        </section>
    </main>

    @include('public.partials.site-footer')
</body>
</html>
