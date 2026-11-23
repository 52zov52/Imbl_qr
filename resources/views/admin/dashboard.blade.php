@extends('admin.layouts.app')

@section('title', 'Рабочий стол')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Обзор системы</h2>
            <p class="page-head__subtitle">Актуальные показатели и последние изменения страниц.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="{{ route('admin.pages.create') }}">Новая страница</a>
            <a class="btn" href="{{ route('admin.analytics.index') }}">Аналитика</a>
        </div>
    </div>

    <section class="metrics" aria-label="Основные показатели">
        <div class="metric">
            <span class="metric__label">Всего страниц</span>
            <span class="metric__value">{{ number_format((int) ($metrics['pages'] ?? 0), 0, ',', ' ') }}</span>
            <span class="metric__note">в системе</span>
        </div>
        <div class="metric">
            <span class="metric__label">Опубликовано</span>
            <span class="metric__value">{{ number_format((int) ($metrics['published'] ?? 0), 0, ',', ' ') }}</span>
            <span class="metric__note">доступны по QR</span>
        </div>
        <div class="metric">
            <span class="metric__label">Черновики</span>
            <span class="metric__value">{{ number_format((int) ($metrics['drafts'] ?? 0), 0, ',', ' ') }}</span>
            <span class="metric__note">в работе</span>
        </div>
        <div class="metric">
            <span class="metric__label">Просмотры за сегодня</span>
            <span class="metric__value">{{ number_format((int) ($metrics['viewsToday'] ?? 0), 0, ',', ' ') }}</span>
            <span class="metric__note">без учёта ботов</span>
        </div>
        <div class="metric">
            <span class="metric__label">Сканирования за сегодня</span>
            <span class="metric__value">{{ number_format((int) ($metrics['scansToday'] ?? 0), 0, ',', ' ') }}</span>
            <span class="metric__note">без учёта ботов</span>
        </div>
    </section>

    <div class="stack">
        <section class="card" aria-labelledby="recent-pages-title">
            <div class="card__head">
                <h2 id="recent-pages-title">Последние страницы</h2>
                <a class="btn btn--sm" href="{{ route('admin.pages.index') }}">Все страницы</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <caption class="table-caption">Недавно созданные и изменённые страницы</caption>
                    <thead>
                        <tr>
                            <th scope="col">Страница</th>
                            <th scope="col">Статус</th>
                            <th scope="col">Создатель</th>
                            <th scope="col">QR-код</th>
                            <th scope="col">Дата</th>
                            <th scope="col">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentPages as $page)
                            <tr>
                                <td>
                                    <a class="table__title" href="{{ route('admin.pages.edit', $page) }}">{{ $page->title }}</a>
                                    <span class="muted small mono">{{ $page->public_id }}</span>
                                </td>
                                <td>
                                    <span class="badge badge--{{ $page->statusEnum()->value }}">{{ $page->statusEnum()->label() }}</span>
                                </td>
                                <td>{{ $page->creator?->name ?? '—' }}</td>
                                <td>
                                    @if ($page->qrCode)
                                        <a class="small mono" href="{{ route('admin.pages.qr', $page) }}">{{ $page->qrPath() }}</a>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                                <td class="nowrap small">{{ $page->created_at?->format('d.m.Y H:i') }}</td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn--sm" href="{{ route('admin.pages.editor', $page) }}">Редактор</a>
                                        <a class="btn btn--sm" href="{{ route('admin.pages.qr', $page) }}">QR</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty">
                                        <h2>Страниц пока нет</h2>
                                        <p>Создайте первую страницу, чтобы получить постоянный QR-код.</p>
                                        <a class="btn btn--primary" href="{{ route('admin.pages.create') }}">Создать страницу</a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-labelledby="quick-links-title">
            <div class="card__head"><h2 id="quick-links-title">Быстрые ссылки</h2></div>
            <div class="card__body">
                <div class="actions">
                    <a class="btn" href="{{ route('admin.media.index') }}">Медиатека</a>
                    <a class="btn" href="{{ route('admin.templates.index') }}">Шаблоны</a>
                    <a class="btn" href="{{ route('catalog') }}">Каталог страниц</a>
                </div>
            </div>
        </section>
    </div>
@endsection
