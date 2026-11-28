@extends('admin.layouts.app')

@section('title', 'Медиатека')

@section('content')
    @php
        $kindFilter = (string) ($filters['kind'] ?? '');
        $searchFilter = (string) ($filters['q'] ?? '');
        $formatBytes = static function ($bytes): string {
            $bytes = max(0, (int) $bytes);
            if ($bytes < 1024) {
                return $bytes.' Б';
            }
            if ($bytes < 1048576) {
                return number_format($bytes / 1024, 1, ',', ' ').' КБ';
            }

            return number_format($bytes / 1048576, 1, ',', ' ').' МБ';
        };
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>Медиатека</h2>
            <p class="page-head__subtitle">Изображения до 100 МБ, видео до 600 МБ. Допустимые форматы определяются сервером.</p>
        </div>
    </div>

    <div class="grid grid--sidebar">
        <div class="stack">
            <form class="filters" method="GET" action="{{ route('admin.media.index') }}">
                <div class="filters__field">
                    <label class="field__label" for="media-q">Имя файла</label>
                    <input id="media-q" type="text" name="q" value="{{ $searchFilter }}" placeholder="Поиск по имени">
                </div>
                <div class="filters__field">
                    <label class="field__label" for="media-kind">Тип</label>
                    <select id="media-kind" name="kind">
                        <option value="">Все типы</option>
                        @foreach (\App\MediaKind::cases() as $kind)
                            <option value="{{ $kind->value }}" @selected($kindFilter === $kind->value)>{{ $kind->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filters__actions">
                    <button class="btn btn--primary" type="submit">Применить</button>
                    <a class="btn" href="{{ route('admin.media.index') }}">Сбросить</a>
                </div>
            </form>

            @if ($assets->isNotEmpty())
                <div class="media-grid">
                    @foreach ($assets as $asset)
                        @php
                            $kindValue = $asset->kind?->value ?? '';
                            $thumbnail = in_array($kindValue, ['image', 'video'], true)
                                ? ($asset->variantUrl('thumb') ?? $asset->variantUrl('poster') ?? $asset->publicUrl())
                                : null;
                        @endphp
                        <article class="media-card">
                            <div class="media-card__thumb">
                                @if ($thumbnail)
                                    <img src="{{ e($thumbnail) }}" alt="{{ $asset->original_name }}" loading="lazy">
                                @else
                                    <span class="media-card__placeholder">{{ $asset->kind?->label() ?? 'Файл' }}</span>
                                @endif
                            </div>
                            <div class="media-card__body">
                                <span class="media-card__title">{{ $asset->original_name }}</span>
                                <div class="media-card__meta">
                                    @if ($asset->kind)
                                        <span class="badge badge--neutral">{{ $asset->kind->label() }}</span>
                                    @endif
                                    @if ($asset->status)
                                        <span class="badge badge--{{ $asset->status->value }}">{{ $asset->status->label() }}</span>
                                    @endif
                                    <span>{{ $formatBytes($asset->size_bytes) }}</span>
                                </div>
                                <span class="muted small">Загрузил: {{ $asset->uploader?->name ?? '—' }}</span>
                                <span class="muted small">{{ $asset->created_at?->format('d.m.Y H:i') }}</span>
                            </div>
                            <div class="media-card__actions">
                                <a class="btn btn--sm" href="{{ e($asset->publicUrl()) }}" target="_blank" rel="noopener">Оригинал</a>
                                <form method="POST" action="{{ route('admin.media.destroy', $asset) }}" onsubmit="return confirm('Удалить файл из медиатеки?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn--sm btn--danger" type="submit">Удалить</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
                {{ $assets->links() }}
            @else
                <div class="empty">
                    <h2>Файлы не найдены</h2>
                    <p>Измените фильтры или загрузите новый файл.</p>
                </div>
            @endif
        </div>

        <section class="card" aria-labelledby="upload-title">
            <div class="card__head"><h2 id="upload-title">Загрузка файла</h2></div>
            <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="card__body">
                    <div class="field">
                        <label class="field__label" for="file">Файл</label>
                        <input id="file" name="file" type="file" required
                               @error('file') aria-invalid="true" @enderror>
                        <span class="field__hint">По умолчанию видео доступно сразу как оригинал; poster и SD/HD создаются только в режиме обработки через FFmpeg.</span>
                        @error('file')
                            <span class="field__error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
                <div class="card__foot">
                    <button class="btn btn--primary" type="submit">Загрузить</button>
                </div>
            </form>
        </section>
    </div>
@endsection
