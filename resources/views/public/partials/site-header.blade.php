@php
    $catalogUrl = \Illuminate\Support\Facades\Route::has('catalog')
        ? route('catalog')
        : (\Illuminate\Support\Facades\Route::has('public.catalog')
            ? route('public.catalog')
            : url('/catalog'));
    $currentPath = trim(request()->path(), '/');
@endphp

<a class="skip-link" href="#main-content">Перейти к содержимому</a>

<header class="site-header">
    <div class="site-header__top">
        <div class="site-shell site-header__top-inner">
            <span>Книга памяти: Символы Победы</span>
            <span>Ростов-на-Дону</span>
        </div>
    </div>
    <div class="site-shell site-header__inner">
        <a class="brand" href="{{ url('/') }}" aria-label="Книга памяти: Символы Победы, на главную">
            <img class="brand__mark" src="{{ asset('images/branding/university-logo.svg') }}"
                 alt="" width="46" height="28">
            <span class="brand__text">
                <span class="brand__title">КНИГА ПАМЯТИ: СИМВОЛЫ ПОБЕДЫ</span>
                <span class="brand__subtitle">ЮЖНЫЙ УНИВЕРСИТЕТ (ИУБиП)</span>
            </span>
        </a>

        <nav class="site-nav" aria-label="Основная навигация">
            <a href="{{ url('/') }}"
               class="site-nav__link {{ $currentPath === '' ? 'is-active' : '' }}"
               @if ($currentPath === '') aria-current="page" @endif>
                Главная
            </a>
            <a href="{{ $catalogUrl }}"
               class="site-nav__link {{ $currentPath === 'catalog' || str_starts_with($currentPath, 'p/') ? 'is-active' : '' }}"
               @if ($currentPath === 'catalog' || str_starts_with($currentPath, 'p/')) aria-current="page" @endif>
                Каталог страниц
            </a>
        </nav>
    </div>
</header>
