<?php

namespace App\Application\Tasks;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\ChecklistChangeData;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Application\Tasks\Validators\EnsureAssigneesBelongToTeam;
use App\Application\Tasks\Validators\EnsureCategoryBelongsToTeam;
use App\Domain\Tasks\TaskDateRange;
use App\Models\Task;

class UpdateTask
{
    public function __construct(
        private readonly EnsureCategoryBelongsToTeam $ensureCategoryBelongsToTeam,
        private readonly EnsureAssigneesBelongToTeam $ensureAssigneesBelongToTeam,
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
    ): Task {
        $this->ensureCategoryBelongsToTeam->handle($teamId, $data->categoryId);
        $this->ensureAssigneesBelongToTeam->handle($teamId, $data->assigneeIds);

        $task = $this->getTask->handle($teamId, $taskId);
        if ($task->start_date?->toDateString() !== $data->startDate || $task->due_date?->toDateString() !== $data->dueDate) {
            TaskDateRange::ensureOrdered($data->startDate, $data->dueDate);
        }

        return $this->tasks->update($task, $userId, $data, $writeChecklist, $checklistChange);
    }
}
