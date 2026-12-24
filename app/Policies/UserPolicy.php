<?php

namespace App\Policies;

use App\Application\System\Queries\GetSystemAccess;
use App\Models\User;

class UserPolicy
{
    public function __construct(private readonly GetSystemAccess $getSystemAccess) {}

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function manageOwnAccount(User $user): bool
    {
        if (session()->get('public_access_authenticated')) {
            return false;
        }

        $access = $this->getSystemAccess->handle();

        return $access->loginRequired || $access->publicUserId !== $user->id;
    }
}
