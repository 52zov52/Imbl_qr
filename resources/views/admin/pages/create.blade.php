@extends('admin.layouts.app')

@section('title', 'Новая страница')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Создание страницы</h2>
            <p class="page-head__subtitle">Выберите готовый дизайн или начните с пустой страницы. Публичный адрес и токен QR назначаются один раз.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ route('admin.pages.index') }}">К списку страниц</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.pages.store') }}">
        @csrf
        <div class="grid grid--sidebar">
            <section class="card" aria-labelledby="create-main-title">
                <div class="card__head"><h2 id="create-main-title">Основные данные</h2></div>
                <div class="card__body">
                    <div class="form-grid form-grid--full">
                        <div class="field">
                            <label class="field__label" for="title">Название <span aria-hidden="true">*</span></label>
                            <input id="title" name="title" type="text" maxlength="200" required
                                   value="{{ old('title') }}" @error('title') aria-invalid="true" @enderror>
                            <span class="field__hint">Отображается в каталоге и на публичной странице.</span>
                            @error('title')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="description">Краткое описание</label>
                            <textarea id="description" name="description" maxlength="500" rows="3">{{ old('description') }}</textarea>
                            <span class="field__hint">Используется как описание страницы для поисковых систем.</span>
                            @error('description')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
            </section>

            <div class="stack">
                <section class="card" aria-labelledby="create-template-title">
                    <div class="card__head"><h2 id="create-template-title">Готовый дизайн</h2></div>
                    <div class="card__body">
                        <fieldset class="design-picker">
                            <legend class="field__label">Начать с дизайна</legend>
                            <label class="design-option">
                                <input type="radio" name="template_id" value="" @checked(old('template_id', '') === '')>
                                <img class="design-option__preview" src="/images/designs/blank.svg" alt="">
                                <span class="design-option__name">Без шаблона</span>
                                <span class="design-option__meta">Базовые · Пустая страница</span>
                                <span class="design-option__description">Только пустой холст, все блоки добавляются вручную.</span>
                            </label>
                            @foreach ($templates as $template)
                                @php
                                    $mode = ($template->document['mode'] ?? 'sections') === 'canvas'
                                        ? 'Свободный холст'
                                        : 'Секции';
                                @endphp
                                <label class="design-option">
                                    <input type="radio" name="template_id" value="{{ $template->id }}"
                                           @checked((string) old('template_id') === (string) $template->id)>
                                    @if ($template->preview_path)
                                        <img class="design-option__preview" src="{{ $template->preview_path }}" alt="">
                                    @endif
                                    <span class="design-option__name">{{ $template->name }}</span>
                                    <span class="design-option__meta">{{ $template->category ?: 'Без категории' }} · {{ $mode }}</span>
                                    <span class="design-option__description">{{ $template->description }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <span class="field__hint">Дизайн копируется в черновик; на уже созданные страницы он не влияет.</span>
                        @error('template_id')
                            <span class="field__error">{{ $message }}</span>
                        @enderror
                    </div>
                </section>

                <section class="card" aria-labelledby="create-editor-title">
                    <div class="card__head"><h2 id="create-editor-title">Режим редактора</h2></div>
                    <div class="card__body">
                        <div class="field">
                            <span class="field__label">Способ вёрстки <span aria-hidden="true">*</span></span>
                            <label class="check">
                                <input type="radio" name="editor_mode" value="sections" @checked(old('editor_mode', 'sections') === 'sections')>
                                Секции
                            </label>
                            <label class="check">
                                <input type="radio" name="editor_mode" value="canvas" @checked(old('editor_mode') === 'canvas')>
                                Свободный холст
                            </label>
                            <span class="field__hint">Для готового дизайна режим берётся из выбранного шаблона.</span>
                            @error('editor_mode')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="divider"></div>
                        <div class="field">
                            <label class="check">
                                <input type="checkbox" name="is_demo" value="1" @checked(old('is_demo'))>
                                Демонстрационная страница
                            </label>
                            <span class="field__hint">Демо-страницы не показываются в каталоге.</span>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <div class="form-actions">
            <button class="btn btn--primary" type="submit">Создать и открыть редактор</button>
            <a class="btn" href="{{ route('admin.pages.index') }}">Отмена</a>
        </div>
    </form>
@endsection
