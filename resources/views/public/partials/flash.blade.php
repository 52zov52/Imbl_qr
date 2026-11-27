@if ($errors->any())
    <div class="public-flash-stack">
        <div class="site-shell">
            <div class="public-flash public-flash--error" role="alert">
                <span class="public-flash__label">Ошибка</span>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

@if (session('status'))
    <div class="public-flash-stack">
        <div class="site-shell">
            <div class="public-flash public-flash--status" role="status">
                <span class="public-flash__label">Готово</span>
                <span>{{ session('status') }}</span>
            </div>
        </div>
    </div>
@endif

@if (session('warning'))
    <div class="public-flash-stack">
        <div class="site-shell">
            <div class="public-flash public-flash--warning" role="alert">
                <span class="public-flash__label">Внимание</span>
                <span>{{ session('warning') }}</span>
            </div>
        </div>
    </div>
@endif

@if (session('error'))
    <div class="public-flash-stack">
        <div class="site-shell">
            <div class="public-flash public-flash--error" role="alert">
                <span class="public-flash__label">Ошибка</span>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    </div>
@endif
