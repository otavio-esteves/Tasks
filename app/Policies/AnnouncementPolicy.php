<?php

namespace App\Policies;

use App\Models\User;

class AnnouncementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function manage(User $user): bool
    {
        return $user->isAdmin() && ! session()->get('public_access_authenticated');
    }
}
