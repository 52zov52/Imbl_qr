@extends('admin.layouts.app')

@section('title', 'Журнал аудита')

@section('content')
    @php
        $actionFilter = (string) ($filters['action'] ?? '');
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>Журнал аудита</h2>
            <p class="page-head__subtitle">Действия администраторов фиксируются в журнале только с добавлением записей.</p>
        </div>
    </div>

    <form class="filters" method="GET" action="{{ route('admin.audit.index') }}">
        <div class="filters__field">
            <label class="field__label" for="audit-action">Действие</label>
            <input id="audit-action" type="text" name="action" value="{{ $actionFilter }}" placeholder="Например, page.updated">
        </div>
        <div class="filters__actions">
            <button class="btn btn--primary" type="submit">Применить</button>
            <a class="btn" href="{{ route('admin.audit.index') }}">Сбросить</a>
        </div>
    </form>

    <section class="card" aria-labelledby="audit-title">
        <div class="card__head">
            <h2 id="audit-title">События</h2>
            <span class="muted small">Всего: {{ number_format($logs->total(), 0, ',', ' ') }}</span>
        </div>
        @if ($logs->isNotEmpty())
            <div class="table-wrap">
                <table class="table">
                    <caption class="table-caption">Последние события с метаданными</caption>
                    <thead>
                        <tr>
                            <th scope="col">Время</th>
                            <th scope="col">Пользователь</th>
                            <th scope="col">Действие</th>
                            <th scope="col">Предмет</th>
                            <th scope="col">Описание</th>
                            <th scope="col">Метаданные</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td class="nowrap small">{{ $log->created_at?->format('d.m.Y H:i:s') }}</td>
                                <td>{{ $log->user?->name ?? 'Система' }}</td>
                                <td class="mono">{{ $log->action }}</td>
                                <td class="small">
                                    {{ $log->subject_type ? class_basename($log->subject_type) : '—' }}
                                    @if ($log->subject_id)
                                        <span class="mono">#{{ $log->subject_id }}</span>
                                    @endif
                                </td>
                                <td>{{ $log->description ?: '—' }}</td>
                                <td>
                                    @if (! empty($log->metadata))
                                        <pre class="mono small">{{ json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $logs->links() }}
        @else
            <div class="card__body">
                <div class="empty">
                    <h2>Событий не найдено</h2>
                    <p>Измените фильтр или вернитесь позже.</p>
                </div>
            </div>
        @endif
    </section>
@endsection
