@if ($errors->any())
    <div class="flash-stack">
        <div class="flash flash--error" role="alert">
            <span class="flash__label">Не удалось сохранить изменения</span>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

@if (session('status'))
    <div class="flash-stack">
        <div class="flash flash--status" role="status">
            <span class="flash__label">Готово</span>
            {{ session('status') }}
        </div>
    </div>
@endif

@if (session('warning'))
    <div class="flash-stack">
        <div class="flash flash--warning" role="status">
            <span class="flash__label">Внимание</span>
            {{ session('warning') }}
        </div>
    </div>
@endif

@if (session('error'))
    <div class="flash-stack">
        <div class="flash flash--error" role="alert">
            <span class="flash__label">Ошибка</span>
            {{ session('error') }}
        </div>
    </div>
@endif
