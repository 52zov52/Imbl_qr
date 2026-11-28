@php
    $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;
@endphp
<aside class="admin-sidebar">
    <details class="admin-nav">
        <summary class="admin-nav__toggle">Меню раздела</summary>
        <div class="admin-nav__body">
            <a class="admin-nav__brand" href="{{ route('admin.dashboard') }}">
                <img class="admin-nav__mark" src="{{ asset('images/branding/university-logo.svg') }}"
                     alt="" width="38" height="24">
                <span class="admin-nav__brand-text">
                    <strong>Книга памяти: Символы Победы</strong>
                    <span>Админская панель</span>
                </span>
            </a>

            <nav class="admin-nav__links" aria-label="Административная навигация">
                <span class="admin-nav__group">Обзор</span>
                <a class="admin-nav__link" href="{{ route('admin.dashboard') }}"
                   @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                    <span class="admin-nav__dot" aria-hidden="true"></span>Рабочий стол
                </a>
                <a class="admin-nav__link" href="{{ route('admin.analytics.index') }}"
                   @if (request()->routeIs('admin.analytics.*')) aria-current="page" @endif>
                    <span class="admin-nav__dot" aria-hidden="true"></span>Аналитика
                </a>
                @if ($isSuperAdmin)
                    <a class="admin-nav__link" href="{{ route('admin.audit.index') }}"
                       @if (request()->routeIs('admin.audit.*')) aria-current="page" @endif>
                        <span class="admin-nav__dot" aria-hidden="true"></span>Журнал аудита
                    </a>
                    <a class="admin-nav__link" href="{{ route('admin.backups.index') }}"
                       @if (request()->routeIs('admin.backups.*')) aria-current="page" @endif>
                        <span class="admin-nav__dot" aria-hidden="true"></span>Резервные копии
                    </a>
                @endif

                <span class="admin-nav__group">Контент</span>
                <a class="admin-nav__link" href="{{ route('admin.pages.index') }}"
                   @if (request()->routeIs('admin.pages.*') || request()->routeIs('admin.pages.qr.*')) aria-current="page" @endif>
                    <span class="admin-nav__dot" aria-hidden="true"></span>Страницы
                </a>
                <a class="admin-nav__link" href="{{ route('admin.templates.index') }}"
                   @if (request()->routeIs('admin.templates.*')) aria-current="page" @endif>
                    <span class="admin-nav__dot" aria-hidden="true"></span>Шаблоны
                </a>
                <a class="admin-nav__link" href="{{ route('admin.media.index') }}"
                   @if (request()->routeIs('admin.media.*')) aria-current="page" @endif>
                    <span class="admin-nav__dot" aria-hidden="true"></span>Медиатека
                </a>

                @if ($isSuperAdmin)
                    <span class="admin-nav__group">Система</span>
                    <a class="admin-nav__link" href="{{ route('admin.users.index') }}"
                       @if (request()->routeIs('admin.users.*')) aria-current="page" @endif>
                        <span class="admin-nav__dot" aria-hidden="true"></span>Пользователи
                    </a>
                    <a class="admin-nav__link" href="{{ route('admin.settings.index') }}"
                       @if (request()->routeIs('admin.settings.*')) aria-current="page" @endif>
                        <span class="admin-nav__dot" aria-hidden="true"></span>Настройки
                    </a>
                @endif
            </nav>

            <div class="admin-nav__footer">
                Только для сотрудников университета.
            </div>
        </div>
    </details>
</aside>
