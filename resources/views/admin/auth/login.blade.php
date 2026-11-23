@extends('admin.layouts.guest')

@section('title', 'Вход в админку')

@section('content')
    <p class="muted small">Доступ к служебному разделу только для сотрудников университета.</p>

    @if ($errors->any())
        <div class="flash flash--error" role="alert">
            <span class="flash__label">Ошибка входа</span>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form class="guest-card__form" method="POST" action="{{ route('admin.login.submit') }}">
        @csrf
        <div class="field">
            <label class="field__label" for="login">Логин</label>
            <input id="login" name="login" type="text" autocomplete="username" required
                   value="{{ old('login') }}" @if ($errors->has('login')) aria-invalid="true" @endif>
            @error('login')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>
        <div class="field">
            <label class="field__label" for="password">Пароль</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            @error('password')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>
        <label class="check">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            Запомнить меня на этом устройстве
        </label>
        <button class="btn btn--primary btn--block" type="submit">Войти</button>
    </form>

    <p class="guest-card__foot"><a href="{{ route('home') }}">Вернуться на сайт</a></p>
@endsection
