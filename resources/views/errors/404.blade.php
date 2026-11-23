@extends('admin.layouts.guest')

@section('title', '404 — не найдено')

@section('content')
    <p class="muted small">Код ошибки: 404</p>
    <p>Запрошенная страница или раздел не найден. Возможно, адрес устарел или объект был удалён.</p>
    <div class="guest-card__form">
        <a class="btn btn--primary btn--block" href="{{ route('admin.dashboard') }}">На рабочий стол</a>
        <a class="btn btn--block" href="{{ route('home') }}">На главный сайт</a>
    </div>
@endsection
