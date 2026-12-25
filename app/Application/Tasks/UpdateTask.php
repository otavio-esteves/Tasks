<?php

namespace App\Application\Tasks;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\ChecklistChangeData;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Models\Task;

class UpdateTask
{
    public function __construct(
        private readonly GetTask $getTask,
        private readonly TaskRepository $tasks,
    ) {}

    public function handle(
        int $teamId,
        int $userId,
        int $taskId,
        UpdateTaskData $data,
        bool $writeChecklist = true,
        ?ChecklistChangeData $checklistChange = null,
        ?UpdateTaskData $original = null,
    ): Task {
        $task = $this->getTask->handle($teamId, $taskId);

        return $this->tasks->update($task, $userId, $data, $writeChecklist, $checklistChange, $original);
    }
}
