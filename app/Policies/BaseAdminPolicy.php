<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

abstract class BaseAdminPolicy
{
    protected function isAdmin(User $user): bool
    {
        return $user->hasRole(UserRole::Admin->value);
    }

    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function delete(User $user): bool
    {
        return $this->isAdmin($user);
    }
}
