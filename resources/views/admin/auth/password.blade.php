@extends('admin.layouts.guest')

@section('title', 'Смена пароля')

@section('content')
    <p class="muted small">Перед работой в админке нужно заменить временный пароль на собственный.</p>

    @if ($errors->any())
        <div class="flash flash--error" role="alert">
            <span class="flash__label">Проверьте поля формы</span>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form class="guest-card__form" method="POST" action="{{ route('admin.password.update') }}">
        @csrf
        @method('PUT')
        <div class="field">
            <label class="field__label" for="current_password">Текущий пароль</label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
            @error('current_password')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>
        <div class="field">
            <label class="field__label" for="password">Новый пароль</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
            <span class="field__hint">Не менее 12 символов.</span>
            @error('password')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>
        <div class="field">
            <label class="field__label" for="password_confirmation">Повторите новый пароль</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
        </div>
        <button class="btn btn--primary btn--block" type="submit">Сохранить пароль</button>
    </form>

    <div class="guest-card__foot">
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button class="btn btn--subtle btn--sm" type="submit">Выйти из аккаунта</button>
        </form>
    </div>
@endsection
