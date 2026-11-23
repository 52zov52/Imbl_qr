@extends('admin.layouts.guest')

@section('title', '403 — доступ запрещён')

@section('content')
    <p class="muted small">Код ошибки: 403</p>
    <p>У вашей учётной записи нет прав для просмотра этого раздела.</p>
    <div class="guest-card__form">
        <a class="btn btn--primary btn--block" href="{{ route('admin.dashboard') }}">На рабочий стол</a>
        <a class="btn btn--block" href="{{ route('home') }}">На главный сайт</a>
    </div>
@endsection
