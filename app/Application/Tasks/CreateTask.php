<?php

namespace App\Application\Tasks;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\CreateTaskData;
use App\Domain\Tasks\TaskDateRange;
use App\Models\Task;

class CreateTask
{
    public function __construct(
        private readonly TaskRepository $tasks,
    ) {}

    public function handle(int $teamId, int $userId, CreateTaskData $data): Task
    {
        TaskDateRange::ensureOrdered($data->startDate, $data->dueDate);

        return $this->tasks->createForTeam($teamId, $userId, $data);
    }
}
