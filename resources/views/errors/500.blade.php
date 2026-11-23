@extends('admin.layouts.guest')

@section('title', '500 — ошибка сервера')

@section('content')
    <p class="muted small">Код ошибки: 500</p>
    <p>Не удалось обработать запрос. Попробуйте ещё раз позже; если ошибка повторится, сообщите администратору системы.</p>
    <div class="guest-card__form">
        <a class="btn btn--primary btn--block" href="{{ route('admin.dashboard') }}">На рабочий стол</a>
        <a class="btn btn--block" href="{{ route('home') }}">На главный сайт</a>
    </div>
@endsection
