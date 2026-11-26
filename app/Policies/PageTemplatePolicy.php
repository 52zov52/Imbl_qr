<?php

namespace App\Policies;

use App\Models\PageTemplate;
use App\Models\User;
use App\UserRole;

final class PageTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user, PageTemplate $template): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    /**
     * System designs are shipped with the application. They stay read-only for
     * every role, including Super Admin, unless this policy is changed openly.
     */
    public function update(User $user, PageTemplate $template): bool
    {
        return $this->isAdmin($user) && ! (bool) $template->is_system;
    }

    public function delete(User $user, PageTemplate $template): bool
    {
        return $this->isAdmin($user) && ! (bool) $template->is_system;
    }

    private function isAdmin(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::SuperAdmin], true)
            && ! $user->isBlocked()
            && ! (bool) $user->must_change_password;
    }
}
