@extends('admin.layouts.app')

@section('title', 'Страницы')

@section('content')
    @php
        $statusFilter = (string) ($filters['status'] ?? '');
        $searchFilter = (string) ($filters['q'] ?? '');
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>Страницы</h2>
            <p class="page-head__subtitle">Адрес QR-кода не меняется при редактировании и публикации страницы.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="{{ route('admin.pages.create') }}">Создать страницу</a>
        </div>
    </div>

    <form class="filters" method="GET" action="{{ route('admin.pages.index') }}">
        <div class="filters__field">
            <label class="field__label" for="filter-q">Поиск</label>
            <input id="filter-q" type="text" name="q" value="{{ $searchFilter }}" placeholder="Название, public_id, описание">
        </div>
        <div class="filters__field">
            <label class="field__label" for="filter-status">Статус</label>
            <select id="filter-status" name="status">
                <option value="">Все статусы</option>
                @foreach (\App\PageStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected($statusFilter === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="filters__actions">
            <button class="btn btn--primary" type="submit">Применить</button>
            <a class="btn" href="{{ route('admin.pages.index') }}">Сбросить</a>
        </div>
    </form>

    <section class="card" aria-labelledby="pages-table-title">
        <div class="card__head">
            <h2 id="pages-table-title">Список страниц</h2>
            <span class="muted small">Всего: {{ number_format($pages->total(), 0, ',', ' ') }}</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <caption class="table-caption">Результаты поиска с постраничной навигацией</caption>
                <thead>
                    <tr>
                        <th scope="col">Страница</th>
                        <th scope="col">Статус</th>
                        <th scope="col">Создатель</th>
                        <th scope="col">Публичная ссылка</th>
                        <th scope="col">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pages as $page)
                        <tr>
                            <td>
                                <a class="table__title" href="{{ route('admin.pages.edit', $page) }}">{{ $page->title }}</a>
                                <span class="muted small mono">{{ $page->public_id }}</span>
                                @if ($page->is_demo)
                                    <span class="badge badge--info">Демо</span>
                                @endif
                            </td>
                            <td><span class="badge badge--{{ $page->statusEnum()->value }}">{{ $page->statusEnum()->label() }}</span></td>
                            <td>{{ $page->creator?->name ?? '—' }}</td>
                            <td>
                                <a class="small" href="{{ $page->publicUrl() }}" target="_blank" rel="noopener">Открыть страницу</a><br>
                                <a class="small mono" href="{{ route('admin.pages.qr', $page) }}">{{ $page->qrPath() }}</a>
                            </td>
                            <td>
                                <div class="actions">
                                    <a class="btn btn--sm" href="{{ route('admin.pages.edit', $page) }}">Настройки</a>
                                    <a class="btn btn--sm" href="{{ route('admin.pages.editor', $page) }}">Редактор</a>
                                    <a class="btn btn--sm" href="{{ route('admin.pages.qr', $page) }}">QR</a>
                                    <form method="POST" action="{{ route('admin.pages.duplicate', $page) }}">
                                        @csrf
                                        <button class="btn btn--sm" type="submit">Дублировать</button>
                                    </form>
                                    @if ($page->statusEnum() !== \App\PageStatus::Published)
                                        <form method="POST" action="{{ route('admin.pages.publish', $page) }}">
                                            @csrf
                                            <button class="btn btn--sm" type="submit">Опубликовать</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" onsubmit="return confirm('Переместить страницу в корзину?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn--sm btn--danger" type="submit">Удалить</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    <h2>Страницы не найдены</h2>
                                    <p>Измените фильтры или создайте новую страницу.</p>
                                    <a class="btn btn--primary" href="{{ route('admin.pages.create') }}">Создать страницу</a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $pages->links() }}
    </section>
@endsection
