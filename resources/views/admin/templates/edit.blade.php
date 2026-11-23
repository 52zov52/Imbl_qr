@extends('admin.layouts.app')

@section('title', 'Редактирование шаблона')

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
            <h2>{{ $template->name }}</h2>
            <p class="page-head__subtitle"><span class="mono">{{ $template->slug }}</span> · {{ $template->is_system ? 'системный шаблон' : 'пользовательский шаблон' }}</p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ route('admin.templates.index') }}">К списку шаблонов</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.templates.update', $template) }}">
        @csrf
        @method('PUT')
        <div class="grid grid--sidebar">
            <section class="card" aria-labelledby="template-document-title">
                <div class="card__head"><h2 id="template-document-title">Документ (JSON)</h2></div>
                <div class="card__body">
                    <div class="field">
                        <label class="field__label" for="document">Структура документа</label>
                        <textarea id="document" name="document" class="mono" rows="22" spellcheck="false"
                                  @error('document') aria-invalid="true" @enderror>{{ $documentInput }}</textarea>
                        <span class="field__hint">Изменения шаблона не затрагивают уже созданные страницы.</span>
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
                            <input id="name" name="name" type="text" maxlength="160" required value="{{ old('name', $template->name) }}">
                            @error('name')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="category">Категория</label>
                            <input id="category" name="category" type="text" maxlength="60" value="{{ old('category', $template->category) }}">
                            @error('category')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="sort_order">Порядок сортировки</label>
                            <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $template->sort_order) }}">
                            @error('sort_order')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="field">
                            <label class="field__label" for="description">Описание</label>
                            <textarea id="description" name="description" maxlength="500" rows="4">{{ old('description', $template->description) }}</textarea>
                            @error('description')
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>
        <div class="form-actions">
            <button class="btn btn--primary" type="submit">Сохранить шаблон</button>
            <a class="btn" href="{{ route('admin.templates.index') }}">Отмена</a>
        </div>
    </form>

    @if (! $template->is_system)
        <div class="divider"></div>
        <form method="POST" action="{{ route('admin.templates.destroy', $template) }}" onsubmit="return confirm('Удалить шаблон?');">
            @csrf
            @method('DELETE')
            <button class="btn btn--danger" type="submit">Удалить шаблон</button>
        </form>
    @else
        <p class="note">Системный шаблон нельзя удалить.</p>
    @endif
@endsection
