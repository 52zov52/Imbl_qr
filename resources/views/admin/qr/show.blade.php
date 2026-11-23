@extends('admin.layouts.app')

@section('title', 'QR-код страницы')

@section('content')
    <div class="page-head">
        <div class="page-head__title">
            <h2>{{ $page->title }}</h2>
            <p class="page-head__subtitle">Печатный QR всегда ведёт на постоянный адрес /q/{token}.</p>
        </div>
        <div class="page-head__actions">
            <a class="btn" href="{{ route('admin.pages.edit', $page) }}">Настройки страницы</a>
            <a class="btn" href="{{ route('admin.pages.index') }}">К списку страниц</a>
        </div>
    </div>

    <div class="qr-layout">
        <section class="qr-preview" aria-labelledby="qr-preview-title">
            <h2 id="qr-preview-title">Предпросмотр</h2>
            <img src="{{ e($previewDataUri) }}" alt="QR-код страницы «{{ $page->title }}»" width="320" height="320">
            <p class="qr-preview__caption">Изображение создано текущими настройками дизайна.</p>
            <div class="download-row">
                <a class="btn btn--sm" href="{{ route('admin.pages.qr.image', [$page, 'png']) }}">Скачать PNG</a>
                <a class="btn btn--sm" href="{{ route('admin.pages.qr.image', [$page, 'svg']) }}">Скачать SVG</a>
                <a class="btn btn--sm" href="{{ route('admin.pages.qr.image', [$page, 'pdf']) }}">Скачать PDF</a>
            </div>
        </section>

        <div class="stack">
            <section class="card" aria-labelledby="qr-address-title">
                <div class="card__head"><h2 id="qr-address-title">Адрес и цель</h2></div>
                <div class="card__body">
                    <dl class="qr-info">
                        <div>
                            <dt>Постоянный адрес QR</dt>
                            <dd class="mono">{{ $page->qrUrl() }}</dd>
                        </div>
                        <div>
                            <dt>Токен</dt>
                            <dd class="mono">{{ $qrCode->token ?? $page->qr_token }}</dd>
                        </div>
                        <div>
                            <dt>Целевой URL (после 302)</dt>
                            <dd class="mono">{{ $qrCode->target_url ?? $page->publicUrl() }}</dd>
                        </div>
                    </dl>
                    <p class="note">Адрес QR-кода никогда не меняется: редактирование и публикация обновляют только содержимое страницы. Напечатанные коды остаются действительными.</p>
                </div>
            </section>

            <section class="card" aria-labelledby="qr-style-title">
                <div class="card__head"><h2 id="qr-style-title">Дизайн QR-кода</h2></div>
                <form method="POST" action="{{ route('admin.pages.qr.update', $page) }}">
                    @csrf
                    @method('PUT')
                    <div class="card__body">
                        <div class="form-grid">
                            <div class="field">
                                <label class="field__label" for="foreground">Основной цвет</label>
                                <input id="foreground" name="foreground" type="text" maxlength="16" required
                                       value="{{ old('foreground', $qrCode->foreground ?? '#102A43') }}"
                                       @error('foreground') aria-invalid="true" @enderror>
                                <span class="field__hint">HEX-значение, например #102A43.</span>
                                @error('foreground')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="background">Цвет фона</label>
                                <input id="background" name="background" type="text" maxlength="16" required
                                       value="{{ old('background', $qrCode->background ?? '#FFFFFF') }}"
                                       @error('background') aria-invalid="true" @enderror>
                                @error('background')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="size">Размер, px</label>
                                <input id="size" name="size" type="number" min="256" max="2048" step="1" required
                                       value="{{ old('size', $qrCode->size ?? 512) }}"
                                       @error('size') aria-invalid="true" @enderror>
                                @error('size')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="margin">Отступ, модулей</label>
                                <input id="margin" name="margin" type="number" min="4" max="64" step="1" required
                                       value="{{ old('margin', $qrCode->margin ?? 16) }}"
                                       @error('margin') aria-invalid="true" @enderror>
                                @error('margin')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="caption">Подпись</label>
                                <input id="caption" name="caption" type="text" maxlength="120"
                                       value="{{ old('caption', $qrCode->caption ?? '') }}">
                                @error('caption')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="error_correction">Уровень коррекции ошибок</label>
                                @php
                                    $correction = (int) old('error_correction', $qrCode->error_correction ?? 0);
                                @endphp
                                <select id="error_correction" name="error_correction">
                                    <option value="0" @selected($correction === 0)>L — низкий</option>
                                    <option value="1" @selected($correction === 1)>M — средний</option>
                                    <option value="2" @selected($correction === 2)>Q — высокий</option>
                                    <option value="3" @selected($correction === 3)>H — максимальный</option>
                                </select>
                                @error('error_correction')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="field">
                                <label class="field__label" for="logo_asset_id">Логотип (UUID медиафайла)</label>
                                <input id="logo_asset_id" name="logo_asset_id" type="text" maxlength="64"
                                       value="{{ old('logo_asset_id', $qrCode->logo_asset_id ?? '') }}">
                                <span class="field__hint">Оставьте пустым, чтобы использовать QR без логотипа.</span>
                                @error('logo_asset_id')
                                    <span class="field__error">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                    </div>
                    <div class="card__foot">
                        <button class="btn btn--primary" type="submit">Сохранить дизайн</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
@endsection
