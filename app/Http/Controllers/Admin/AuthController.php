<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('admin.auth.login');
    }

    public function login(LoginRequest $request, AuditService $audit): RedirectResponse
    {
        $login = mb_strtolower(trim((string) $request->input('login')));
        $throttleKey = 'login:'.hash('sha256', (string) $request->ip()).':'.$login;

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Слишком много попыток входа. Повторите через минуту.',
            ]);
        }

        $user = User::query()->where('email', $login)->first();

        if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'login' => 'Неверный логин или пароль.',
            ]);
        }

        if ($user->isBlocked()) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'login' => 'Учетная запись заблокирована.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $audit->log('auth.login', User::class, $user->id, 'Вход в админку');

        if ($user->must_change_password) {
            return redirect()->route('admin.password.edit');
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(): RedirectResponse
    {
        $user = Auth::user();
        if ($user !== null) {
            app(AuditService::class)->log('auth.logout', User::class, $user->id, 'Выход из админки');
        }

        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function showChangePassword(): View
    {
        return view('admin.auth.password');
    }

    public function updateChangePassword(ChangePasswordRequest $request, AuditService $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check((string) $request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Текущий пароль неверен.',
            ]);
        }

        $user->password = (string) $request->input('password');
        $user->must_change_password = false;
        $user->save();

        $audit->log('auth.password_changed', User::class, $user->id, 'Пароль изменён');

        return redirect()->route('admin.dashboard')->with('status', 'Пароль обновлён.');
    }
}
