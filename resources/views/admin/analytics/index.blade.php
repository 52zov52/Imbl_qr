@extends('admin.layouts.app')

@section('title', 'Аналитика')

@section('content')
    @php
        $from = (string) ($filters['from'] ?? '');
        $to = (string) ($filters['to'] ?? '');
        $pageId = $filters['pageId'] ?? null;
        $queryString = request()->getQueryString();
        $exportUrl = route('admin.analytics.export').($queryString ? '?'.$queryString : '');
        $maxValue = 1;
        foreach ($days as $day) {
            $maxValue = max($maxValue, (int) $day['views'], (int) $day['scans']);
        }
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>Аналитика посещений</h2>
            <p class="page-head__subtitle">Учитываются только незаблокированные ботом события. Хранятся хеши посетителей, а не IP-адреса.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ $exportUrl }}">Экспорт CSV</a>
        </div>
    </div>

    <form class="filters" method="GET" action="{{ route('admin.analytics.index') }}">
        <div class="filters__field">
            <label class="field__label" for="from">Дата с</label>
            <input id="from" type="date" name="from" value="{{ $from }}">
        </div>
        <div class="filters__field">
            <label class="field__label" for="to">Дата по</label>
            <input id="to" type="date" name="to" value="{{ $to }}">
        </div>
        <div class="filters__field">
            <label class="field__label" for="page_id">Страница</label>
            <select id="page_id" name="page_id">
                <option value="">Все страницы</option>
                @foreach ($allPages as $option)
                    <option value="{{ $option->id }}" @selected((string) $pageId === (string) $option->id)>{{ $option->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="filters__actions">
            <button class="btn btn--primary" type="submit">Применить</button>
            <a class="btn" href="{{ route('admin.analytics.index') }}">Сбросить</a>
        </div>
    </form>

    @if ($selectedPage)
        <p class="note">Выбрана страница: <strong>{{ $selectedPage->title }}</strong>. Показатели ниже относятся только к ней.</p>
    @endif

    <section class="metrics" aria-label="Сводка за период">
        <div class="metric">
            <span class="metric__label">Просмотры страниц</span>
            <span class="metric__value">{{ number_format((int) ($summary['views'] ?? 0), 0, ',', ' ') }}</span>
        </div>
        <div class="metric">
            <span class="metric__label">Сканирования QR</span>
            <span class="metric__value">{{ number_format((int) ($summary['scans'] ?? 0), 0, ',', ' ') }}</span>
        </div>
        <div class="metric">
            <span class="metric__label">Уникальные посетители</span>
            <span class="metric__value">{{ number_format((int) ($summary['uniqueVisitors'] ?? 0), 0, ',', ' ') }}</span>
        </div>
        <div class="metric">
            <span class="metric__label">Переходы с QR</span>
            <span class="metric__value">{{ number_format((int) ($summary['qrViews'] ?? 0), 0, ',', ' ') }}</span>
        </div>
    </section>

    <div class="stack">
        <section class="card" aria-labelledby="chart-title">
            <div class="card__head">
                <h2 id="chart-title">Динамика по дням</h2>
                <span class="muted small">{{ $from }} — {{ $to }}</span>
            </div>
            <div class="card__body">
                @if ($days !== [])
                    <div class="chart">
                        <div class="chart__plot" role="img" aria-label="Столбчатая диаграмма просмотров и сканирований по дням">
                            @foreach ($days as $day)
                                @php
                                    $viewsHeight = max(2, (int) round(((int) $day['views'] / $maxValue) * 100));
                                    $scansHeight = max(2, (int) round(((int) $day['scans'] / $maxValue) * 100));
                                @endphp
                                <div class="chart__day">
                                    <div class="chart__bars">
                                        <span class="chart__bar chart__bar--views" style="height: {{ $viewsHeight }}%" title="Просмотры: {{ (int) $day['views'] }}"></span>
                                        <span class="chart__bar chart__bar--scans" style="height: {{ $scansHeight }}%" title="Сканирования: {{ (int) $day['scans'] }}"></span>
                                    </div>
                                    <span class="chart__label">{{ \Illuminate\Support\Str::substr((string) $day['date'], 5) }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="chart__legend">
                            <span><span class="chart__swatch chart__bar--views"></span>Просмотры</span>
                            <span><span class="chart__swatch chart__bar--scans"></span>Сканирования QR</span>
                        </div>
                    </div>
                @else
                    <div class="empty"><p>Нет данных за выбранный период.</p></div>
                @endif
            </div>
        </section>

        <section class="card" aria-labelledby="top-pages-title">
            <div class="card__head"><h2 id="top-pages-title">Страницы с наибольшей активностью</h2></div>
            @if ($topPages->isNotEmpty())
                <div class="table-wrap">
                    <table class="table">
                        <caption class="table-caption">Показатели за выбранный период</caption>
                        <thead>
                            <tr>
                                <th scope="col">Страница</th>
                                <th scope="col">Статус</th>
                                <th scope="col">Просмотры</th>
                                <th scope="col">Сканирования</th>
                                <th scope="col">Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($topPages as $topPage)
                                <tr>
                                    <td>
                                        <a class="table__title" href="{{ route('admin.pages.edit', $topPage) }}">{{ $topPage->title }}</a>
                                        <span class="muted small mono">{{ $topPage->public_id }}</span>
                                    </td>
                                    <td><span class="badge badge--{{ $topPage->statusEnum()->value }}">{{ $topPage->statusEnum()->label() }}</span></td>
                                    <td class="mono">{{ number_format((int) $topPage->period_views, 0, ',', ' ') }}</td>
                                    <td class="mono">{{ number_format((int) $topPage->period_scans, 0, ',', ' ') }}</td>
                                    <td><a class="btn btn--sm" href="{{ route('admin.pages.qr', $topPage) }}">QR</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="card__body">
                    <div class="empty"><p>Нет страниц с активностью за выбранный период.</p></div>
                </div>
            @endif
        </section>
    </div>
@endsection
