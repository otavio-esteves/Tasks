<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

class TeamDocumentPolicy
{
    public function access(User $user, Team $team): bool
    {
        return ! session()->get('public_access_authenticated') && $user->can('view', $team);
    }

    public function delete(User $user, Team $team): bool
    {
        return $user->isAdmin() && $this->access($user, $team);
    }
}
