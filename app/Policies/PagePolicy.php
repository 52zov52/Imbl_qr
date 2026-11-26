<?php

namespace App\Policies;

use App\Models\Page;
use App\Models\User;
use App\UserRole;

final class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user, Page $page): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user, Page $page): bool
    {
        return $this->isAdmin($user);
    }

    public function publish(User $user, Page $page): bool
    {
        return $this->isAdmin($user);
    }

    public function delete(User $user, Page $page): bool
    {
        return $this->isAdmin($user);
    }

    public function duplicate(User $user, Page $page): bool
    {
        return $this->isAdmin($user);
    }

    public function restore(User $user, Page $page): bool
    {
        return $this->isAdmin($user);
    }

    public function forceDelete(User $user, Page $page): bool
    {
        return $user->role === UserRole::SuperAdmin
            && ! $user->isBlocked()
            && ! (bool) $user->must_change_password;
    }

    private function isAdmin(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::SuperAdmin], true)
            && ! $user->isBlocked()
            && ! (bool) $user->must_change_password;
    }
}
