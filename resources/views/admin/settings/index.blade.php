@extends('admin.layouts.app')

@section('title', 'Настройки системы')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>Системные настройки</h2>
            <p class="page-head__subtitle">Изменения вступают в силу сразу после сохранения.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}">
        @csrf
        @method('PUT')
        <section class="card" aria-labelledby="settings-title">
            <div class="card__head"><h2 id="settings-title">Параметры</h2></div>
            <div class="card__body">
                <div class="form-grid">
                    @foreach ($settings as $key => $setting)
                        @php
                            $parts = explode('.', (string) $key, 2);
                            $fieldName = count($parts) === 2 ? $parts[0].'['.$parts[1].']' : (string) $key;
                            $fieldType = (string) ($setting['type'] ?? 'string');
                            $fieldId = 'setting-'.str_replace('.', '-', (string) $key);
                            $fieldValue = old((string) $key, $setting['value'] ?? '');
                        @endphp
                        <div class="field">
                            @if ($fieldType === 'boolean')
                                <span class="field__label">{{ $setting['label'] }}</span>
                                <input type="hidden" name="{{ $fieldName }}" value="0">
                                <label class="check">
                                    <input id="{{ $fieldId }}" type="checkbox" name="{{ $fieldName }}" value="1"
                                           @checked(filter_var($fieldValue, FILTER_VALIDATE_BOOLEAN))>
                                    Включено
                                </label>
                            @elseif ($fieldType === 'integer')
                                <label class="field__label" for="{{ $fieldId }}">{{ $setting['label'] }}</label>
                                <input id="{{ $fieldId }}" type="number" name="{{ $fieldName }}" min="0" max="3650"
                                       value="{{ $fieldValue }}">
                            @else
                                <label class="field__label" for="{{ $fieldId }}">{{ $setting['label'] }}</label>
                                @if (str_contains((string) $key, 'footer') || str_contains((string) $key, 'title'))
                                    <textarea id="{{ $fieldId }}" name="{{ $fieldName }}" rows="3">{{ $fieldValue }}</textarea>
                                @else
                                    <input id="{{ $fieldId }}" type="text" name="{{ $fieldName }}" value="{{ $fieldValue }}">
                                @endif
                            @endif
                            @if (! empty($setting['description']))
                                <span class="field__hint">{{ $setting['description'] }}</span>
                            @endif
                            @error($key)
                                <span class="field__error">{{ $message }}</span>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card__foot">
                <button class="btn btn--primary" type="submit">Сохранить настройки</button>
            </div>
        </section>
    </form>
@endsection
