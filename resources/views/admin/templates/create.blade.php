@extends('admin.layouts.app')

@section('title', 'Новый шаблон')

@section('content')
    @php
        $documentInput = old('document', '');
        if (is_array($documentInput)) {
            $documentInput = json_encode($documentInput, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
        if (! is_string($documentInput) || $documentInput === '') {
            $documentInput = json_encode($document ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
    @endphp

    <div class="page-head">
        <div class="page-head__title">
            <h2>Создание шаблона</h2>
            <p class="page-head__subtitle">Документ задаётся JSON-структурой. Поля name, description и category — текстовые.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ route('admin.templates.index') }}">К списку шаблонов</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.templates.store') }}">
        @csrf
        <div class="grid grid--sidebar">
            <section class="card" aria-labelledby="template-document-title">
                <div class="card__head"><h2 id="template-document-title">Документ (JSON)</h2></div>
                <div class="card__body">
                    <div class="field">
                        <label class="field__label" for="document">Структура документа</label>
                        <textarea id="document" name="document" class="mono" rows="22" spellcheck="false"
                                  @error('document') aria-invalid="true" @enderror>{{ $documentInput }}</textarea>
                        <span class="field__hint">После сохранения документ проверяется и нормализуется сервером.</span>
                        @error('document')
                            <span class="field__error">{{ $message }}</span>
                        @enderror
                        @error('document.nodes')
                            <span class="field__error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </section>

            <section class="card" aria-labelledby="template-fields-title">
                <div class="card__head"><h2 id="template-fields-title">Описание</h2></div>
                <div class="card__body">
                    <div class="form-grid form-grid--full">
                        <div class="field">
                            <label class="field__label" for="name">Название <span aria-hidden="true">*</span></label>
                            <input id="name" name="name" type="text" maxlength="160" required value="{{ old('name') }}">
                            @error('name')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="category">Категория</label>
                            <input id="category" name="category" type="text" maxlength="60" value="{{ old('category') }}">
                            @error('category')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="sort_order">Порядок сортировки</label>
                            <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', 0) }}">
                            @error('sort_order')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="preview_path">Путь к предпросмотру</label>
                            <input id="preview_path" name="preview_path" type="text" maxlength="255" value="{{ old('preview_path') }}"
                                   placeholder="/images/designs/blank.svg">
                            <span class="field__hint">Локальный путь начинается с «/» либо полный адрес по HTTPS.</span>
                            @error('preview_path')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <input type="hidden" name="is_active" value="0">
                            <label class="check">
                                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
                                Шаблон активен
                            </label>
                            <span class="field__hint">Неактивные шаблоны не предлагаются при создании страницы.</span>
                            @error('is_active')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="description">Описание</label>
                            <textarea id="description" name="description" maxlength="500" rows="4">{{ old('description') }}</textarea>
                            @error('description')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>
        <div class="form-actions">
            <button class="btn btn--primary" type="submit">Создать шаблон</button>
            <a class="btn" href="{{ route('admin.templates.index') }}">Отмена</a>
        </div>
    </form>
@endsection
