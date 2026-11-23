@extends('admin.layouts.guest')

@section('title', '419 — сессия устарела')

@section('content')
    <p class="muted small">Код ошибки: 419</p>
    <p>Срок действия формы истёк. Обновите страницу и отправьте запрос повторно.</p>
    <div class="guest-card__form">
        <a class="btn btn--primary btn--block" href="{{ url()->previous() }}">Вернуться назад</a>
        <a class="btn btn--block" href="{{ route('admin.dashboard') }}">На рабочий стол</a>
        <a class="btn btn--block" href="{{ route('home') }}">На главный сайт</a>
    </div>
@endsection
