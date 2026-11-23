@extends('admin.layouts.app')

@section('title', 'Резервные копии')

@section('content')
    @php
        $formatBytes = static function ($bytes): string {
            $bytes = max(0, (int) $bytes);
            if ($bytes < 1048576) {
                return number_format($bytes / 1024, 1, ',', ' ').' КБ';
            }

            return number_format($bytes / 1048576, 1, ',', ' ').' МБ';
        };
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>Резервные копии</h2>
            <p class="page-head__subtitle">Создание копии занимает несколько секунд. Файлы доступны для скачивания после завершения.</p>
        </div>
        <div class="page-head__actions">
            <form method="POST" action="{{ route('admin.backups.store') }}">
                @csrf
                <button class="btn btn--primary" type="submit">Создать копию</button>
            </form>
        </div>
    </div>

    <section class="card" aria-labelledby="backups-title">
        <div class="card__head"><h2 id="backups-title">Последние копии</h2></div>
        @if ($backups->isNotEmpty())
            <div class="table-wrap">
                <table class="table">
                    <caption class="table-caption">Резервные копии за последние 30 запусков</caption>
                    <thead>
                        <tr>
                            <th scope="col">Файл</th>
                            <th scope="col">Статус</th>
                            <th scope="col">Размер</th>
                            <th scope="col">Создал</th>
                            <th scope="col">Завершена</th>
                            <th scope="col">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($backups as $backup)
                            <tr>
                                <td class="mono">{{ $backup->filename }}</td>
                                <td>
                                    <span class="badge badge--{{ $backup->status }}">{{ $backup->status }}</span>
                                    @if ($backup->error)
                                        <span class="field__error">{{ $backup->error }}</span>
                                    @endif
                                </td>
                                <td class="mono">{{ $formatBytes($backup->size_bytes) }}</td>
                                <td>{{ $backup->creator?->name ?? '—' }}</td>
                                <td class="small nowrap">{{ $backup->finished_at?->format('d.m.Y H:i') ?? '—' }}</td>
                                <td>
                                    <div class="actions">
                                        @if ($backup->status === 'completed')
                                            <a class="btn btn--sm" href="{{ route('admin.backups.download', $backup) }}">Скачать</a>
                                        @endif
                                        <form method="POST" action="{{ route('admin.backups.destroy', $backup) }}" onsubmit="return confirm('Удалить файл резервной копии?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn--sm btn--danger" type="submit">Удалить</button>
                                        </form>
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
                    <h2>Резервных копий пока нет</h2>
                    <p>Нажмите «Создать копию», чтобы собрать первый архив.</p>
                </div>
            </div>
        @endif
    </section>
@endsection
