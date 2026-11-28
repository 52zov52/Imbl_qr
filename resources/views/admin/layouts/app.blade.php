<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#7A2020">
    <link rel="icon" href="{{ asset('images/branding/university-logo.svg') }}" type="image/svg+xml">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'Админка') - Книга памяти: Символы Победы</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/css/admin.css'])
    @stack('head')
</head>
<body class="admin-body">
    <a class="skip-link" href="#main-content">Перейти к содержимому</a>

    <div class="admin-shell">
        @include('admin.partials.nav')

        <div class="admin-main">
            <header class="admin-topbar">
                <div class="admin-topbar__title">
                    <h1>@yield('title', 'Админка')</h1>
                    <span class="admin-topbar__hint">Панель управления: Книга памяти: Символы Победы</span>
                </div>
                <div class="admin-topbar__actions">
                    <a class="btn btn--sm" href="{{ route('home') }}">На сайт</a>
                    <a class="btn btn--sm" href="{{ route('admin.password.edit') }}">Смена пароля</a>
                    <span class="admin-topbar__user">
                        <strong>{{ auth()->user()?->name }}</strong>
                        <span>{{ auth()->user()?->roleLabel() }}</span>
                    </span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button class="btn btn--sm btn--danger" type="submit">Выйти</button>
                    </form>
                </div>
            </header>

            <div aria-live="polite" aria-atomic="false">
                @include('admin.partials.flash')
            </div>

            <main id="main-content" class="admin-content">
                @yield('content')
            </main>

            <footer class="admin-footer">
                Книга памяти: Символы Победы · Южный университет (ИУБиП) · служебный раздел
            </footer>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
