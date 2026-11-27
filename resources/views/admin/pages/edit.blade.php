@extends('admin.layouts.app')

@section('title', 'Настройки страницы')

@section('content')
    @php
        $selectedCategories = array_map('intval', old('categories', $page->categories->pluck('id')->all()));
        $selectedTags = array_map('intval', old('tags', $page->tags->pluck('id')->all()));
        $currentStatus = old('status', $page->statusEnum()->value);
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>{{ $page->title }}</h2>
            <p class="page-head__subtitle">
                <span class="mono">{{ $page->public_id }}</span> ·
                <span class="badge badge--{{ $page->statusEnum()->value }}">{{ $page->statusEnum()->label() }}</span> ·
                версия документа: {{ $document['version'] ?? '—' }}
            </p>
        </div>
        <div class="page-head__actions">
            <a class="btn btn--primary" href="{{ route('admin.pages.editor', $page) }}">Открыть редактор</a>
            <a class="btn" href="{{ route('admin.pages.preview', $page) }}">Предпросмотр</a>
            <a class="btn" href="{{ route('admin.pages.qr', $page) }}">QR-код</a>
            <a class="btn" href="{{ $page->publicUrl() }}" target="_blank" rel="noopener">Публичная страница</a>
        </div>
    </div>

    <div class="stack">
        <form method="POST" action="{{ route('admin.pages.update', $page) }}">
            @csrf
            @method('PUT')
            <section class="card" aria-labelledby="page-settings-title">
                <div class="card__head"><h2 id="page-settings-title">Основные настройки</h2></div>
                <div class="card__body">
                    <div class="form-grid">
                        <div class="field">
                            <label class="field__label" for="title">Название</label>
                            <input id="title" name="title" type="text" maxlength="200" value="{{ old('title', $page->title) }}">
                            @error('title')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="description">Краткое описание</label>
                            <textarea id="description" name="description" maxlength="500" rows="3">{{ old('description', $page->description) }}</textarea>
                            @error('description')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <span class="field__label">Флаги</span>
                            <label class="check">
                                <input type="checkbox" name="is_demo" value="1" @checked(old('is_demo', $page->is_demo))>
                                Демонстрационная страница
                            </label>
                            <input type="hidden" name="indexable" value="0">
                            <label class="check">
                                <input type="checkbox" name="indexable" value="1" @checked(old('indexable', $page->indexable))>
                                Разрешить индексацию поисковыми системами
                            </label>
                        </div>
                        <div class="field">
                            <span class="field__label">Категории</span>
                            @if ($categories->isNotEmpty())
                                <div class="check-list">
                                    @foreach ($categories as $category)
                                        <label class="check">
                                            <input type="checkbox" name="categories[]" value="{{ $category->id }}"
                                                   @checked(in_array($category->id, $selectedCategories, true))>
                                            {{ $category->name }}
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <span class="field__hint">Категории ещё не созданы.</span>
                            @endif
                            @error('categories')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <span class="field__label">Теги</span>
                            @if ($tags->isNotEmpty())
                                <div class="check-list">
                                    @foreach ($tags as $tag)
                                        <label class="check">
                                            <input type="checkbox" name="tags[]" value="{{ $tag->id }}"
                                                   @checked(in_array($tag->id, $selectedTags, true))>
                                            {{ $tag->name }}
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <span class="field__hint">Теги ещё не созданы.</span>
                            @endif
                            @error('tags')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
                <div class="card__foot">
                    <button class="btn btn--primary" type="submit">Сохранить настройки</button>
                </div>
            </section>
        </form>

        <div class="grid grid--2">
            <section class="card" aria-labelledby="page-status-title">
                <div class="card__head"><h2 id="page-status-title">Статус и публикация</h2></div>
                <div class="card__body">
                    <form method="POST" action="{{ route('admin.pages.status', $page) }}" class="stack">
                        @csrf
                        <div class="field">
                            <label class="field__label" for="status">Статус страницы</label>
                            <select id="status" name="status">
                                @foreach (\App\PageStatus::cases() as $status)
                                    @continue($status === \App\PageStatus::Published)
                                    <option value="{{ $status->value }}" @selected($currentStatus === $status->value)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                            <span class="field__hint">Снимок публикации меняется только явной публикацией; перевод в «Опубликована» доступен кнопкой ниже.</span>
                        </div>
                        <div><button class="btn" type="submit">Изменить статус</button></div>
                    </form>
                    <div class="divider"></div>
                    @php($lockActive = $editingLock !== null && ! $editingLock->isExpired())
                    <form method="POST" action="{{ route('admin.pages.publish', $page) }}">
                        @csrf
                        <button class="btn btn--primary" type="submit" @disabled($lockActive)>Опубликовать текущий черновик</button>
                        @if ($lockActive)
                            <span class="field__hint">Редактор открыт в другой сессии. Закройте его или дождитесь снятия блокировки перед публикацией.</span>
                        @endif
                    </form>
                </div>
            </section>

            <section class="card" aria-labelledby="page-identity-title">
                <div class="card__head"><h2 id="page-identity-title">Постоянные адреса</h2></div>
                <div class="card__body">
                    <dl class="qr-info">
                        <div>
                            <dt>Публичная страница</dt>
                            <dd class="mono">{{ $page->publicPath() }}</dd>
                        </div>
                        <div>
                            <dt>Адрес QR-кода</dt>
                            <dd class="mono">{{ $page->qrPath() }}</dd>
                        </div>
                    </dl>
                    <p class="note">Идентификатор страницы и токен QR неизменяемы. Дублирование создаёт новую страницу с новыми адресами.</p>
                </div>
            </section>
        </div>

        <section class="card" aria-labelledby="versions-title">
            <div class="card__head">
                <h2 id="versions-title">История версий</h2>
                <span class="muted small">Последние 30 записей</span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <caption class="table-caption">Восстановление версии заменяет содержимое черновика</caption>
                    <thead>
                        <tr>
                            <th scope="col">№</th>
                            <th scope="col">Тип</th>
                            <th scope="col">Автор</th>
                            <th scope="col">Дата</th>
                            <th scope="col">Действие</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($versions as $version)
                            <tr>
                                <td class="mono">#{{ $version->number }}</td>
                                <td>{{ $version->kind?->label() ?? '—' }}</td>
                                <td>{{ $version->author?->name ?? '—' }}</td>
                                <td class="nowrap small">{{ $version->created_at?->format('d.m.Y H:i') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.pages.versions.restore', [$page, $version]) }}" onsubmit="return confirm('Восстановить версию #{{ (int) $version->number }} в черновик?');">
                                        @csrf
                                        <button class="btn btn--sm" type="submit">Восстановить</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="empty">
                                        <h2>Версий пока нет</h2>
                                        <p>Версии появляются после сохранений в редакторе и публикаций.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
