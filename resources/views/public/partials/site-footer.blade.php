@php
    $catalogUrl = \Illuminate\Support\Facades\Route::has('catalog')
        ? route('catalog')
        : (\Illuminate\Support\Facades\Route::has('public.catalog')
            ? route('public.catalog')
            : url('/catalog'));
@endphp

<footer class="site-footer">
    <div class="site-shell site-footer__grid">
        <div>
            <div class="site-footer__title">Университет</div>
            <p class="site-footer__brand">
                SOUTHERN UNIVERSITY (IMBL)
                <span>ЮЖНЫЙ УНИВЕРСИТЕТ (ИУБиП)</span>
            </p>
        </div>
        <div>
            <div class="site-footer__title">Адрес</div>
            <address>344068, г. Ростов-на-Дону, проспект М. Нагибина, 33А/47</address>
        </div>
        <div>
            <div class="site-footer__title">Разделы</div>
            <nav class="site-footer__links" aria-label="Навигация в подвале">
                <a href="{{ url('/') }}">Главная</a>
                <a href="{{ $catalogUrl }}">Каталог страниц</a>
                <a href="{{ url('/') }}#how-it-works">Как это работает</a>
            </nav>
        </div>
    </div>
    <div class="site-shell site-footer__bottom">
        <span>© {{ date('Y') }} Southern University (IMBL)</span>
        <span>QR-space — цифровые страницы и QR-коды</span>
    </div>
</footer>
