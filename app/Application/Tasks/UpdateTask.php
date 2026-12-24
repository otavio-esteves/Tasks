<?php

namespace App\Application\Tasks;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\ChecklistChangeData;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Application\Tasks\Validators\EnsureAssigneesBelongToTeam;
use App\Application\Tasks\Validators\EnsureCategoryBelongsToTeam;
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
        ?UpdateTaskData $original = null,
    ): Task {
        if ($original === null || $data->categoryId !== $original->categoryId) {
            $this->ensureCategoryBelongsToTeam->handle($teamId, $data->categoryId);
        }
        if ($original === null || $data->assigneeIds !== $original->assigneeIds) {
            $this->ensureAssigneesBelongToTeam->handle($teamId, $data->assigneeIds);
        }

        $task = $this->getTask->handle($teamId, $taskId);

        return $this->tasks->update($task, $userId, $data, $writeChecklist, $checklistChange, $original);
    }
}
