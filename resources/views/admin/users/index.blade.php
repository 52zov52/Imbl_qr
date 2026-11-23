@extends('admin.layouts.app')

@section('title', 'Пользователи')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Пользователи</h2>
            <p class="page-head__subtitle">Аккаунты создаёт и управляет ими только Super Admin.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="{{ route('admin.users.create') }}">Создать аккаунт</a>
        </div>
    </div>

    <section class="card" aria-labelledby="users-title">
        <div class="card__head"><h2 id="users-title">Список аккаунтов</h2></div>
        <div class="table-wrap">
            <table class="table">
                <caption class="table-caption">Роли, состояние и дата последнего входа</caption>
                <thead>
                    <tr>
                        <th scope="col">Имя</th>
                        <th scope="col">Логин</th>
                        <th scope="col">Роль</th>
                        <th scope="col">Состояние</th>
                        <th scope="col">Последний вход</th>
                        <th scope="col">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td class="table__title">{{ $user->name }}</td>
                            <td class="mono">{{ $user->email }}</td>
                            <td>
                                <span class="badge {{ $user->isSuperAdmin() ? 'badge--info' : 'badge--neutral' }}">{{ $user->roleLabel() }}</span>
                            </td>
                            <td>
                                @if ($user->isBlocked())
                                    <span class="badge badge--failed">Заблокирован</span>
                                @else
                                    <span class="badge badge--published">Активен</span>
                                @endif
                                @if ($user->must_change_password)
                                    <span class="badge badge--warning">Нужна смена пароля</span>
                                @endif
                            </td>
                            <td class="small nowrap">{{ $user->last_login_at?->format('d.m.Y H:i') ?? '—' }}</td>
                            <td><a class="btn btn--sm" href="{{ route('admin.users.edit', $user) }}">Изменить</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
