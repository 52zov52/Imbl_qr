<?php

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->id !== $user->id;
    }

    public function delete(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->id !== $user->id;
    }

    public function block(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->id !== $user->id;
    }

    public function changePassword(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->id !== $user->id;
    }
}
