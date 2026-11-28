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
            <div class="site-footer__title">Проект</div>
            <p class="site-footer__brand">
                КНИГА ПАМЯТИ: СИМВОЛЫ ПОБЕДЫ
                <span>Южный университет (ИУБиП)</span>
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
                <a href="{{ url('/') }}#symbols">Символы памяти</a>
            </nav>
        </div>
    </div>
    <div class="site-shell site-footer__bottom">
        <span>© {{ date('Y') }} Южный университет (ИУБиП)</span>
        <span>Каталог QR-страниц Южного университета (ИУБиП)</span>
        <span>Иллюстрации: Wikimedia Commons, общественное достояние и CC0</span>
    </div>
</footer>
