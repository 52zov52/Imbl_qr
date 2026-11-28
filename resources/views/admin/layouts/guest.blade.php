<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#7A2020">
    <link rel="icon" href="{{ asset('images/branding/university-logo.svg') }}" type="image/svg+xml">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'Вход в админку') - Книга памяти: Символы Победы</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/css/admin.css'])
</head>
<body class="guest-body">
    <a class="skip-link" href="#main-content">Перейти к содержимому</a>

    <main id="main-content" class="guest-card">
        <img class="guest-card__logo" src="{{ asset('images/branding/university-logo.svg') }}"
             alt="Южный университет (ИУБиП)" width="64" height="40">
        <p class="guest-card__brand">Книга памяти: Символы Победы · служебный раздел</p>
        <h1>@yield('title', 'Вход в админку')</h1>
        @yield('content')
    </main>
</body>
</html>
