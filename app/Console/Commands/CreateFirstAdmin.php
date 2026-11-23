<?php

namespace App\Console\Commands;

use App\Models\User;
use App\UserRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

final class CreateFirstAdmin extends Command
{
    protected $signature = 'qr:admin {--login=} {--name=} {--password=} {--temporary}';

    protected $description = 'Create or update the first Super Admin account';

    public function handle(): int
    {
        $login = $this->option('login') ?: $this->ask('Логин');
        $name = $this->option('name') ?: $this->ask('Имя', 'Главный администратор');
        $password = $this->option('password') ?: $this->secret('Пароль');

        if (! is_string($login) || ! is_string($name) || ! is_string($password) || mb_strlen($password) < 12) {
            $this->error('Логин обязателен, пароль должен содержать минимум 12 символов.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $login)->first();
        if ($user === null) {
            $user = new User;
            $user->email = $login;
        }

        $user->name = $name;
        $user->display_name = $name;
        $user->password = Hash::make($password);
        $user->role = UserRole::SuperAdmin;
        $user->blocked_at = null;
        $user->must_change_password = (bool) $this->option('temporary');
        $user->save();

        $this->info('Super Admin создан: '.$user->email);

        return self::SUCCESS;
    }
}
