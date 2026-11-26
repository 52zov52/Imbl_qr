@extends('admin.layouts.app')

@section('title', 'Шаблоны страниц')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Шаблоны страниц</h2>
            <p class="page-head__subtitle">Шаблон задаёт структуру нового документа страницы. Системные дизайны доступны только для чтения.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="{{ route('admin.templates.create') }}">Создать шаблон</a>
        </div>
    </div>

    <section class="card" aria-labelledby="templates-title">
        <div class="card__head"><h2 id="templates-title">Доступные шаблоны</h2></div>
        @if ($templates->isNotEmpty())
            <div class="table-wrap">
                <table class="table">
                    <caption class="table-caption">Шаблоны в порядке сортировки</caption>
                    <thead>
                        <tr>
                            <th scope="col">Предпросмотр</th>
                            <th scope="col">Название</th>
                            <th scope="col">Категория</th>
                            <th scope="col">Описание</th>
                            <th scope="col">Блоков</th>
                            <th scope="col">Тип</th>
                            <th scope="col">Порядок</th>
                            <th scope="col">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($templates as $template)
                            <tr>
                                <td>
                                    @if ($template->preview_path)
                                        <img class="template-thumb" src="{{ $template->preview_path }}" alt="Предпросмотр шаблона «{{ $template->name }}»" width="96" height="54">
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <a class="table__title" href="{{ route('admin.templates.edit', $template) }}">{{ $template->name }}</a>
                                    <span class="muted small mono">{{ $template->slug }}</span>
                                </td>
                                <td>{{ $template->category ?: '—' }}</td>
                                <td>{{ $template->description ?: '—' }}</td>
                                <td class="mono">{{ \App\Support\PageDocument::nodeCount($template->document) }}</td>
                                <td>
                                    <span class="badge badge--neutral">{{ $template->is_system ? 'Системный' : 'Пользовательский' }}</span>
                                    @if ($template->is_active)
                                        <span class="badge badge--published">Активен</span>
                                    @else
                                        <span class="badge badge--draft">Не активен</span>
                                    @endif
                                </td>
                                <td class="mono">{{ (int) $template->sort_order }}</td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn--sm" href="{{ route('admin.templates.edit', $template) }}">
                                            {{ $template->is_system ? 'Просмотр' : 'Изменить' }}
                                        </a>
                                        @if (! $template->is_system)
                                            <form method="POST" action="{{ route('admin.templates.destroy', $template) }}" onsubmit="return confirm('Удалить шаблон?');">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn--sm btn--danger" type="submit">Удалить</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="card__body">
                <div class="empty">
                    <h2>Шаблонов пока нет</h2>
                    <p>Создайте шаблон, чтобы быстро начинать новые страницы.</p>
                </div>
            </div>
        @endif
    </section>
@endsection
