@extends('admin.layouts.app')

@section('title', 'Новая страница')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Создание страницы</h2>
            <p class="page-head__subtitle">После создания откроется редактор. Публичный адрес и токен QR назначаются один раз.</p>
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
                            @error('description')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
            </section>

            <div class="stack">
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

                <section class="card" aria-labelledby="create-template-title">
                    <div class="card__head"><h2 id="create-template-title">Шаблон</h2></div>
                    <div class="card__body">
                        <div class="field">
                            <label class="field__label" for="template_id">Начать с шаблона</label>
                            <select id="template_id" name="template_id">
                                <option value="">Без шаблона</option>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}" @selected((string) old('template_id') === (string) $template->id)>
                                        {{ $template->name }}{{ $template->category ? ' · '.$template->category : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <span class="field__hint">Шаблон подставляет структуру документа; название страницы берётся из поля выше.</span>
                            @error('template_id')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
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
