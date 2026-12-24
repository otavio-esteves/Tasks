<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\Team;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user, Team $team): bool
    {
        return $user->can('view', $team);
    }

    public function view(User $user, Task $task): bool
    {
        if (session()->get('public_access_authenticated')) {
            return $user->team_id === $task->team_id;
        }

        return $user->isAdmin() || $user->belongsToTeam($task->team_id);
    }

    public function create(User $user, Team $team): bool
    {
        return $this->editAny($user, $team);
    }

    public function editAny(User $user, Team $team): bool
    {
        return ! session()->get('public_access_authenticated') && $this->viewAny($user, $team);
    }

    public function update(User $user, Task $task): bool
    {
        return ! session()->get('public_access_authenticated') && $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function viewAttachment(User $user, Task $task): bool
    {
        return ! session()->get('public_access_authenticated') && $this->view($user, $task);
    }

    public function viewReport(User $user, Team $team): bool
    {
        return ! session()->get('public_access_authenticated') && $this->viewAny($user, $team);
    }
}
