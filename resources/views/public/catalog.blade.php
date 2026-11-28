@php
    $seo = is_array($seo ?? null) ? $seo : [];
    $filters = is_array($filters ?? null) ? $filters : [];
    $catalogUrl = \Illuminate\Support\Facades\Route::has('catalog')
        ? route('catalog')
        : (\Illuminate\Support\Facades\Route::has('public.catalog')
            ? route('public.catalog')
            : url('/catalog'));
    $pageTitle = ! empty($seo['title']) && is_string($seo['title']) ? $seo['title'] : 'Каталог страниц - Книга памяти: Символы Победы';
    $pageDescription = ! empty($seo['description']) && is_string($seo['description'])
        ? $seo['description']
        : 'Поиск страниц проекта «Книга памяти: Символы Победы» по названию, категории и тегу.';
    $ogImage = ! empty($seo['ogImage']) && is_string($seo['ogImage'])
        ? \App\Support\SafeUrl::sanitize($seo['ogImage'])
        : null;
    $noindex = ! empty($seo['noindex']);
    $hasFilters = ! empty($filters['q']) || ! empty($filters['category']) || ! empty($filters['tag']);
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
    <meta name="robots" content="{{ $hasFilters || $noindex ? 'noindex,follow' : 'index,follow' }}">
    <link rel="canonical" href="{{ $catalogUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ $catalogUrl }}">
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
    @include('public.partials.flash')

    <main id="main-content">
        <section class="catalog-head" aria-labelledby="catalog-title">
            <div class="site-shell">
                <span class="eyebrow">КНИГА ПАМЯТИ: СИМВОЛЫ ПОБЕДЫ</span>
                <h1 class="catalog-head__title" id="catalog-title">Каталог страниц</h1>
                <p class="section__lead">Поиск по названию, категории и тегу поможет найти страницу мемориала или символа.</p>
            </div>
        </section>

        <div class="site-shell">
            <form class="filters" method="GET" action="{{ $catalogUrl }}" role="search" aria-label="Фильтры каталога">
                <div class="field filters__search">
                    <label class="field__label" for="filter-q">Поиск</label>
                    <input class="field__control"
                           id="filter-q"
                           type="search"
                           name="q"
                           value="{{ $filters['q'] ?? '' }}"
                           placeholder="Название или описание"
                           autocomplete="off">
                </div>
                <div class="field">
                    <label class="field__label" for="filter-category">Категория</label>
                    <select class="field__control" id="filter-category" name="category">
                        <option value="">Все категории</option>
                        @foreach ($categories as $categoryOption)
                            <option value="{{ $categoryOption->slug }}"
                                    @if ((string) ($filters['category'] ?? '') === (string) $categoryOption->slug) selected @endif>
                                {{ $categoryOption->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label class="field__label" for="filter-tag">Тег</label>
                    <select class="field__control" id="filter-tag" name="tag">
                        <option value="">Все теги</option>
                        @foreach ($tags as $tagOption)
                            <option value="{{ $tagOption->slug }}"
                                    @if ((string) ($filters['tag'] ?? '') === (string) $tagOption->slug) selected @endif>
                                {{ $tagOption->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="filters__actions">
                    <button class="button button--primary" type="submit">Применить</button>
                    @if ($hasFilters)
                        <a class="filters__reset" href="{{ $catalogUrl }}">Сбросить</a>
                    @endif
                </div>
            </form>

            <div class="catalog-toolbar">
                <span>Найдено: {{ number_format($pages->total(), 0, ',', ' ') }}</span>
                @if ($category || $tag)
                    <div class="catalog-toolbar__active">
                        <span>Фильтр:</span>
                        @if ($category)
                            <span class="tag">{{ $category->name }}</span>
                        @endif
                        @if ($tag)
                            <span class="tag">{{ $tag->name }}</span>
                        @endif
                    </div>
                @endif
            </div>

            @if ($pages->isNotEmpty())
                <div class="card-grid">
                    @foreach ($pages as $page)
                        <article class="page-card">
                            <div class="page-card__top">
                                @if ($page->published_at)
                                    <span class="page-card__date">{{ $page->published_at->format('d.m.Y') }}</span>
                                @endif
                                @if ($page->views_count > 0)
                                    <span class="page-card__date">{{ number_format((int) $page->views_count, 0, ',', ' ') }} просмотров</span>
                                @endif
                            </div>
                            <h2 class="page-card__title">
                                <a href="{{ $page->publicUrl() }}">{{ $page->title }}</a>
                            </h2>
                            @if ($page->description)
                                <p class="page-card__description">{{ \Illuminate\Support\Str::limit((string) $page->description, 170) }}</p>
                            @endif
                            @if ($page->categories->isNotEmpty())
                                <div class="tag-row">
                                    @foreach ($page->categories as $pageCategory)
                                        <span class="tag">{{ $pageCategory->name }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @if ($page->tags->isNotEmpty())
                                <div class="tag-row">
                                    @foreach ($page->tags as $pageTag)
                                        <a class="tag" href="{{ $catalogUrl }}?tag={{ rawurlencode($pageTag->slug) }}">{{ $pageTag->name }}</a>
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

                <div class="public-pagination">
                    {!! $pages->onEachSide(1)->links('pagination::tailwind') !!}
                </div>
            @else
                <div class="empty-state">
                    <span class="empty-state__icon" aria-hidden="true">⌕</span>
                    <h2>Страницы не найдены</h2>
                    <p>Измените запрос или сбросьте фильтры, чтобы увидеть весь каталог.</p>
                    <a class="button button--secondary" href="{{ $catalogUrl }}">Сбросить фильтры</a>
                </div>
            @endif
        </div>
    </main>

    @include('public.partials.site-footer')
</body>
</html>
