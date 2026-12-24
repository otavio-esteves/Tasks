<?php

namespace App\Application\Tasks;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\ChecklistChangeData;
use App\Models\Task;

final readonly class UpdateTaskChecklist
{
    public function __construct(private TaskRepository $tasks) {}

    public function handle(Task $task, int $userId, ChecklistChangeData $change): Task
    {
        return $this->tasks->changeChecklist($task, $userId, $change);
    }
}
