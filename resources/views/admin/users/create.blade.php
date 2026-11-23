@extends('admin.layouts.app')

@section('title', 'Новый пользователь')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Создание аккаунта</h2>
            <p class="page-head__subtitle">Создаётся аккаунт с ролью Admin и одноразовым паролем.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ route('admin.users.index') }}">К списку пользователей</a>
        </div>
    </div>

    <section class="card" aria-labelledby="user-create-title">
        <div class="card__head"><h2 id="user-create-title">Данные аккаунта</h2></div>
        <form method="POST" action="{{ route('admin.users.store') }}">
            @csrf
            <div class="card__body">
                <input type="hidden" name="role" value="admin">
                <div class="form-grid">
                    <div class="field">
                        <label class="field__label" for="name">Имя <span aria-hidden="true">*</span></label>
                        <input id="name" name="name" type="text" maxlength="120" required value="{{ old('name') }}">
                        @error('name')
                            <span class="field__error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="field">
                        <label class="field__label" for="login">Логин (e-mail) <span aria-hidden="true">*</span></label>
                        <input id="login" name="login" type="text" maxlength="120" autocomplete="off" required value="{{ old('login') }}">
                        <span class="field__hint">Логин используется для входа в админку.</span>
                        @error('login')
                            <span class="field__error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
                <p class="note">После создания на странице аккаунта будет показан временный пароль. Передайте его пользователю безопасным каналом: больше он не отображается.</p>
            </div>
            <div class="card__foot">
                <button class="btn btn--primary" type="submit">Создать аккаунт</button>
                <a class="btn" href="{{ route('admin.users.index') }}">Отмена</a>
            </div>
        </form>
    </section>
@endsection
