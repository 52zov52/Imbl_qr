@extends('admin.layouts.app')

@section('title', 'Редактор страницы')

@section('content')
    <div class="editor-head">
        <div>
            <h2>{{ $page->title }}</h2>
            <span class="editor-head__meta">
                Черновик · {{ $version ? 'версия #'.$version->number : 'версия ещё не сохранена' }}
            </span>
        </div>
        <div class="actions">
            <a class="btn btn--sm" href="{{ route('admin.pages.edit', $page) }}">Настройки</a>
            <a class="btn btn--sm" href="{{ route('admin.pages.preview', $page) }}">Предпросмотр</a>
            <a class="btn btn--sm" href="{{ route('admin.pages.qr', $page) }}">QR-код</a>
        </div>
    </div>

    <div class="editor-shell">
<div id="qr-editor"
     data-page-id="{{ $page->id }}"
     data-public-url="{{ $page->publicUrl() }}"
     data-preview-url="{{ route('admin.pages.preview', $page) }}"
     data-csrf="{{ csrf_token() }}"
     data-autosave-seconds="{{ \App\Models\SystemSetting::get('editor.autosaveSeconds', 8) }}"
     data-image-max-kb="{{ config('services.media.image_max_kb') }}"
     data-video-max-kb="{{ config('services.media.video_max_kb') }}"
     data-version-number="{{ $version?->number ?? '' }}"
     data-published-at="{{ $page->published_at?->toIso8601String() ?? '' }}"></div>
<script id="qr-editor-data" type="application/json">{!! json_encode($document, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
        <noscript>
            <p class="editor-noscript">Для работы редактора необходимо включить JavaScript. Без него доступны только <a href="{{ route('admin.pages.preview', $page) }}">предпросмотр</a> и <a href="{{ route('admin.pages.edit', $page) }}">настройки страницы</a>.</p>
        </noscript>
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/editor.tsx'])
@endpush
