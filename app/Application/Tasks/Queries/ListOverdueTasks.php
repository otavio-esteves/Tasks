<?php

namespace App\Application\Tasks\Queries;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListOverdueTasks
{
    public function __construct(private readonly TaskRepository $tasks) {}

    /** @return LengthAwarePaginator<int, Task> */
    public function handle(User $user, int $perPage = 10, bool $primaryTeamOnly = false): LengthAwarePaginator
    {
        return $this->tasks->listOverdueForUser($user, $perPage, $primaryTeamOnly);
    }
}
