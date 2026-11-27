<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Models\User;
use App\Services\AuditService;
use App\UserRole;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class UserController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private AuditService $audit) {}

    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()->orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $temporaryPassword = Str::password(18, true, true, true, false);

        $user = User::create([
            'name' => $request->input('name'),
            'display_name' => $request->input('name'),
            'email' => mb_strtolower((string) $request->input('login')),
            'password' => Hash::make($temporaryPassword),
            'role' => UserRole::Admin,
            'must_change_password' => true,
        ]);

        $this->audit->log('user.created', User::class, $user->id, 'Создан аккаунт '.$user->email);

        return redirect()->route('admin.users.edit', $user)
            ->with('status', 'Аккаунт создан.')
            ->with('temporary_password', $temporaryPassword);
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', ['targetUser' => $user]);
    }

    public function update(StoreUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->name = $request->input('name');
        $user->display_name = $request->input('name');
        $user->email = mb_strtolower((string) $request->input('login'));
        $user->save();

        $this->audit->log('user.updated', User::class, $user->id, 'Обновлён аккаунт '.$user->email);

        return back()->with('status', 'Аккаунт обновлён.');
    }

    public function resetPassword(User $user): RedirectResponse
    {
        $this->authorize('changePassword', $user);
        $temporaryPassword = Str::password(18, true, true, true, false);

        $user->password = Hash::make($temporaryPassword);
        $user->must_change_password = true;
        $user->save();

        $this->audit->log('user.password_reset', User::class, $user->id, 'Сброшен пароль аккаунта '.$user->email);

        return back()->with('status', 'Пароль сброшен.')->with('temporary_password', $temporaryPassword);
    }

    public function block(User $user): RedirectResponse
    {
        $this->authorize('block', $user);
        $user->blocked_at = now();
        $user->save();

        $this->audit->log('user.blocked', User::class, $user->id, 'Заблокирован аккаунт '.$user->email);

        return back()->with('status', 'Аккаунт заблокирован.');
    }

    public function unblock(User $user): RedirectResponse
    {
        $this->authorize('block', $user);
        $user->blocked_at = null;
        $user->save();

        $this->audit->log('user.unblocked', User::class, $user->id, 'Разблокирован аккаунт '.$user->email);

        return back()->with('status', 'Аккаунт разблокирован.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        if ($user->isSuperAdmin() && User::query()->where('role', UserRole::SuperAdmin)->count() <= 1) {
            return back()->with('error', 'Нельзя удалить последнего Super Admin.');
        }

        $email = $user->email;
        $user->delete();
        $this->audit->log('user.deleted', User::class, $user->id, 'Удалён аккаунт '.$email);

        return redirect()->route('admin.users.index')->with('status', 'Аккаунт удалён.');
    }
}
