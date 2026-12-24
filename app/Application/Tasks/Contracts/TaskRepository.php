<?php

namespace App\Application\Tasks\Contracts;

use App\Application\Tasks\Data\ChecklistChangeData;
use App\Application\Tasks\Data\CreateTaskData;
use App\Application\Tasks\Data\TaskListResult;
use App\Application\Tasks\Data\TaskReportResult;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Domain\Tasks\TaskStatus;
use App\Models\Task;
use App\Models\TaskHistory;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface TaskRepository
{
    public function createForTeam(int $teamId, int $userId, CreateTaskData $data): Task;

    public function findByIdForTeam(int $teamId, int $taskId): ?Task;

    public function update(
        Task $task,
        int $userId,
        UpdateTaskData $data,
        bool $writeChecklist = true,
        ?ChecklistChangeData $checklistChange = null,
        ?UpdateTaskData $original = null,
    ): Task;

    /** @return \Illuminate\Pagination\LengthAwarePaginator<int, TaskHistory> */
    public function historyForTask(int $teamId, int $taskId, int $perPage): LengthAwarePaginator;

    public function changeChecklist(Task $task, int $userId, ChecklistChangeData $change): Task;

    public function changeStatus(Task $task, int $userId, TaskStatus $status): Task;

    public function delete(Task $task): void;

    /**
     * @param  array{category_id?:int|null,assignee_id?:int|null,status?:string|null,statuses?:list<string>,urgent?:bool|null,quick_filter?:'pending'|'urgent'|'in_progress'|'completed'|'overdue'|null,indicator_start_date?:string|null,indicator_end_date?:string|null,indicator_grouping?:'daily'|'weekly'|'monthly'|'yearly'|null}  $filters
     */
    public function listForTeam(int $teamId, string $search = '', array $filters = [], int $perPage = 15, bool $includePeriods = true): TaskListResult;

    /**
     * @param  list<string>  $statuses
     * @return LengthAwarePaginator<int, Task>
     */
    public function listAssignedToUser(User $user, int $perPage = 15, array $statuses = []): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, Task> */
    public function listOverdueForUser(User $user, int $perPage, bool $primaryTeamOnly = false): LengthAwarePaginator;

    public function countOverdueForUser(User $user, bool $primaryTeamOnly = false): int;

    /**
     * @param  array{assignee_id?:int|null,start_date?:string|null,end_date?:string|null}  $filters
     */
    public function reportForTeam(int $teamId, array $filters = []): TaskReportResult;
}
