@extends('admin.layouts.app')

@section('title', 'Аккаунт пользователя')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>{{ $targetUser->name }}</h2>
            <p class="page-head__subtitle">
                <span class="mono">{{ $targetUser->email }}</span> ·
                <span class="badge {{ $targetUser->isSuperAdmin() ? 'badge--info' : 'badge--neutral' }}">{{ $targetUser->roleLabel() }}</span>
                @if ($targetUser->isBlocked())
                    <span class="badge badge--failed">Заблокирован</span>
                @endif
            </p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ route('admin.users.index') }}">К списку пользователей</a>
        </div>
    </div>

    @php($isSelf = $targetUser->id === auth()->id())

    <div class="stack">
        @if (session('temporary_password'))
            <section class="card" aria-labelledby="temporary-password-title">
                <div class="card__head"><h2 id="temporary-password-title">Временный пароль</h2></div>
                <div class="card__body">
                    <p class="note note--warning">Пароль показывается один раз. Скопируйте его и передайте пользователю безопасным каналом.</p>
                    <code class="code-block">{{ session('temporary_password') }}</code>
                </div>
            </section>
        @endif

        @if ($isSelf)
            <section class="card" aria-labelledby="self-management-title">
                <div class="card__head"><h2 id="self-management-title">Управление аккаунтом</h2></div>
                <div class="card__body">
                    <p class="note">Недоступно для собственного аккаунта.</p>
                </div>
            </section>
        @else
            <section class="card" aria-labelledby="user-edit-title">
                <div class="card__head"><h2 id="user-edit-title">Данные аккаунта</h2></div>
                <form method="POST" action="{{ route('admin.users.update', $targetUser) }}">
                    @csrf
                    @method('PUT')
                    <div class="card__body">
                        <div class="form-grid">
                            <div class="field">
                                <label class="field__label" for="name">Имя <span aria-hidden="true">*</span></label>
                                <input id="name" name="name" type="text" maxlength="120" required value="{{ old('name', $targetUser->name) }}">
                                @error('name')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="login">Логин (e-mail) <span aria-hidden="true">*</span></label>
                                <input id="login" name="login" type="text" maxlength="120" autocomplete="off" required value="{{ old('login', $targetUser->email) }}">
                                @error('login')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                        <p class="note">Роль и флаг смены пароля изменяются только действиями Super Admin ниже.</p>
                    </div>
                    <div class="card__foot">
                        <button class="btn btn--primary" type="submit">Сохранить данные</button>
                    </div>
                </form>
            </section>

            <div class="grid grid--2">
                <section class="card" aria-labelledby="user-password-title">
                    <div class="card__head"><h2 id="user-password-title">Пароль</h2></div>
                    <div class="card__body">
                        <p class="muted small">Сброс создаёт новый одноразовый пароль и требует его смены при следующем входе.</p>
                        <form method="POST" action="{{ route('admin.users.password', $targetUser) }}" onsubmit="return confirm('Сбросить пароль этого аккаунта?');">
                            @csrf
                            <button class="btn btn--primary" type="submit">Сбросить пароль</button>
                        </form>
                    </div>
                </section>

                <section class="card" aria-labelledby="user-access-title">
                    <div class="card__head"><h2 id="user-access-title">Доступ</h2></div>
                    <div class="card__body">
                        @if ($targetUser->isBlocked())
                            <p class="muted small">Аккаунт заблокирован: вход запрещён.</p>
                            <form method="POST" action="{{ route('admin.users.unblock', $targetUser) }}">
                                @csrf
                                <button class="btn" type="submit">Разблокировать</button>
                            </form>
                        @else
                            <p class="muted small">Аккаунт активен.</p>
                            <form method="POST" action="{{ route('admin.users.block', $targetUser) }}" onsubmit="return confirm('Заблокировать этот аккаунт?');">
                                @csrf
                                <button class="btn btn--danger" type="submit">Заблокировать</button>
                            </form>
                        @endif
                        <div class="divider"></div>
                        <form method="POST" action="{{ route('admin.users.destroy', $targetUser) }}" onsubmit="return confirm('Удалить этот аккаунт без возможности восстановления?');">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn--danger" type="submit">Удалить аккаунт</button>
                        </form>
                    </div>
                </section>
            </div>
        @endif
    </div>
@endsection
