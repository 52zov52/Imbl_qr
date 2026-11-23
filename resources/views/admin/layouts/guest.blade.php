<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A4093">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'Вход в админку') — QR-space</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/css/admin.css'])
</head>
<body class="guest-body">
    <a class="skip-link" href="#main-content">Перейти к содержимому</a>

    <main id="main-content" class="guest-card">
        <p class="guest-card__brand">QR-space · служебный раздел</p>
        <h1>@yield('title', 'Вход в админку')</h1>
        @yield('content')
    </main>
</body>
</html>
