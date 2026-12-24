<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\ChecklistItemData;
use App\Application\Tasks\Data\CreateTaskData;
use App\Application\Tasks\Data\IndicatorPeriodData;
use App\Application\Tasks\Data\TaskListResult;
use App\Application\Tasks\Data\TaskReportResult;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Domain\Tasks\Exceptions\TaskReportTooLarge;
use App\Domain\Tasks\TaskStatus;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class EloquentTaskRepository implements TaskRepository
{
    public function createForTeam(int $teamId, int $userId, CreateTaskData $data): Task
    {
        return DB::transaction(function () use ($teamId, $userId, $data): Task {
            $task = Task::create([
                ...$data->toPersistenceArray(),
                'team_id' => $teamId,
            ]);

            if ($data->checklistItems !== []) {
                $task->checklistItems()->createMany($data->checklistItemsForPersistence());
            }

            if ($data->assigneeIds !== []) {
                $task->assignees()->sync($data->assigneeIds);
            }

            $task->histories()->create([
                'description' => 'Tarefa criada.',
                'user_id' => $userId,
            ]);

            return $task->fresh(['category', 'assignees', 'checklistItems', 'histories.user', 'attachments']);
        });
    }

    public function findByIdForTeam(int $teamId, int $taskId): ?Task
    {
        return Task::query()
            ->with(['category', 'assignees', 'checklistItems', 'histories.user', 'attachments'])
            ->forTeam($teamId)
            ->whereKey($taskId)
            ->first();
    }

    public function update(Task $task, int $userId, UpdateTaskData $data): Task
    {
        return DB::transaction(function () use ($task, $userId, $data): Task {
            $original = $task->getOriginal();

            $oldChecklist = $this->checklistSnapshot($task);
            $oldAssigneeIds = $task->assignees->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();

            $task->fill($data->toPersistenceArray());
            $changes = $task->getDirty();
            $task->save();

            $logs = [];
            $metadata = [];

            // Standard field changes
            if (array_key_exists('title', $changes)) {
                $old = $original['title'] ?? '';
                $new = $changes['title'];
                $logs[] = "Título alterado de '{$old}' para '{$new}'.";
                $metadata['title'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('location', $changes)) {
                $old = $original['location'] ?? 'Nenhum';
                $new = $changes['location'] ?? 'Nenhum';
                $logs[] = "Localização alterada de '{$old}' para '{$new}'.";
                $metadata['location'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('start_date', $changes)) {
                $old = isset($original['start_date']) ? Carbon::parse($original['start_date'])->format('d/m/Y') : 'Não definida';
                $new = isset($changes['start_date']) ? Carbon::parse($changes['start_date'])->format('d/m/Y') : 'Não definida';
                $logs[] = "Data inicial alterada de {$old} para {$new}.";
                $metadata['start_date'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('due_date', $changes)) {
                $old = isset($original['due_date']) ? Carbon::parse($original['due_date'])->format('d/m/Y') : 'Não definido';
                $new = isset($changes['due_date']) ? Carbon::parse($changes['due_date'])->format('d/m/Y') : 'Não definido';
                $logs[] = "Data final alterada de {$old} para {$new}.";
                $metadata['due_date'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('is_urgent', $changes)) {
                $old = ! empty($original['is_urgent']) ? 'Urgente' : 'Normal';
                $new = ! empty($changes['is_urgent']) ? 'Urgente' : 'Normal';
                $logs[] = "Prioridade alterada de {$old} para {$new}.";
                $metadata['is_urgent'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('observation', $changes)) {
                $logs[] = 'Observação atualizada.';
                $metadata['observation'] = ['from' => $original['observation'] ?? '', 'to' => $changes['observation'] ?? ''];
            }
            if (array_key_exists('category_id', $changes)) {
                $logs[] = 'Categoria alterada.';
                $metadata['category_id'] = ['from' => $original['category_id'] ?? '', 'to' => $changes['category_id'] ?? ''];
            }

            $newAssigneeIds = collect($data->assigneeIds)->sort()->values()->all();
            if ($oldAssigneeIds !== $newAssigneeIds) {
                $task->assignees()->sync($newAssigneeIds);
                $logs[] = 'Responsáveis pela tarefa atualizados.';
                $metadata['assignee_ids'] = ['from' => $oldAssigneeIds, 'to' => $newAssigneeIds];
            }

            $checklistLogs = $this->syncChecklist($task, $data);
            $logs = [...$logs, ...$checklistLogs];
            $newChecklist = $this->checklistSnapshotFromData($data);

            if ($oldChecklist !== $newChecklist) {
                $metadata['checklist'] = ['from' => $oldChecklist, 'to' => $newChecklist];
            }

            if ($logs !== []) {
                $task->histories()->create([
                    'description' => implode("\n", $logs),
                    'user_id' => $userId,
                    'metadata' => $metadata,
                ]);
            }

            return $task->fresh(['category', 'assignees', 'checklistItems', 'histories.user', 'attachments']);
        });
    }

    /**
     * @return list<string>
     */
    private function syncChecklist(Task $task, UpdateTaskData $data): array
    {
        /** @var array<int, TaskChecklist> $existing */
        $existing = $task->checklistItems->keyBy('id')->all();
        $retainedIds = [];
        $logs = [];
        $orderChanged = false;

        foreach ($data->checklistItems as $checklistItem) {
            $item = $checklistItem->id !== null
                ? ($existing[$checklistItem->id] ?? null)
                : null;

            if ($item === null || isset($retainedIds[$item->id])) {
                $task->checklistItems()->create($checklistItem->toPersistenceArray());
                $logs[] = "Item '{$checklistItem->label}' adicionado ao checklist.";

                continue;
            }

            $oldLabel = $item->label;
            $oldCompleted = (bool) $item->is_completed;
            $oldSortOrder = $item->sort_order;
            $retainedIds[$item->id] = true;

            $item->fill($checklistItem->toPersistenceArray());

            if ($item->isDirty()) {
                $item->save();
            }

            if ($oldLabel !== $checklistItem->label) {
                $logs[] = "Item '{$oldLabel}' renomeado para '{$checklistItem->label}'.";
            }

            if ($oldCompleted !== $checklistItem->isCompleted) {
                $logs[] = $checklistItem->isCompleted
                    ? "Item '{$checklistItem->label}' concluído."
                    : "Item '{$checklistItem->label}' marcado como pendente.";
            }

            $orderChanged = $orderChanged || $oldSortOrder !== $checklistItem->sortOrder;
        }

        foreach ($existing as $id => $item) {
            if (isset($retainedIds[$id])) {
                continue;
            }

            $logs[] = "Item '{$item->label}' removido do checklist.";
            $item->delete();
        }

        if ($orderChanged) {
            $logs[] = 'Ordem do checklist atualizada.';
        }

        return $logs;
    }

    /**
     * @return list<array{label:string,is_completed:bool}>
     */
    private function checklistSnapshot(Task $task): array
    {
        return array_values($task->checklistItems->map(fn (TaskChecklist $item): array => [
            'label' => $item->label,
            'is_completed' => (bool) $item->is_completed,
        ])->all());
    }

    /**
     * @return list<array{label:string,is_completed:bool}>
     */
    private function checklistSnapshotFromData(UpdateTaskData $data): array
    {
        return array_map(fn (ChecklistItemData $item): array => [
            'label' => $item->label,
            'is_completed' => $item->isCompleted,
        ], $data->checklistItems);
    }

    public function changeStatus(Task $task, int $userId, TaskStatus $status): Task
    {
        return DB::transaction(function () use ($task, $userId, $status): Task {
            $oldStatus = $task->status;
            $task->changeStatus($status);
            $task->histories()->create([
                'description' => "Status alterado de {$oldStatus->label()} para {$status->label()}.",
                'user_id' => $userId,
                'metadata' => [
                    'status' => [
                        'from' => $oldStatus->value,
                        'to' => $status->value,
                    ],
                ],
            ]);

            return $task->fresh(['category', 'assignees', 'checklistItems', 'histories.user', 'attachments']);
        });
    }

    public function delete(Task $task): void
    {
        DB::transaction(function () use ($task): void {
            $task->delete();
        });
    }

    public function listForTeam(int $teamId, string $search = '', array $filters = [], int $perPage = 15): TaskListResult
    {
        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : null;
        $assigneeId = isset($filters['assignee_id']) ? (int) $filters['assignee_id'] : null;
        $status = $filters['status'] ?? null;
        $urgent = $filters['urgent'] ?? null;
        $quickFilter = $filters['quick_filter'] ?? null;
        $indicatorStartDate = $filters['indicator_start_date'] ?? null;
        $indicatorEndDate = $filters['indicator_end_date'] ?? null;
        $indicatorGrouping = $filters['indicator_grouping'] ?? 'monthly';
        $today = Carbon::today()->toDateString();

        $baseQuery = Task::query()
            ->with(['category', 'assignees'])
            ->forTeam($teamId)
            ->search($search)
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($assigneeId, fn ($query) => $query->whereHas('assignees', fn ($assignees) => $assignees->whereKey($assigneeId)))
            ->when($status !== null && $status !== '', fn ($query) => $query->where('status', $status))
            ->when($urgent !== null, fn ($query) => $query->where('is_urgent', (bool) $urgent));

        $listQuery = clone $baseQuery;

        $listQuery->when($quickFilter === 'urgent', fn ($query) => $query
            ->where('is_urgent', true)
            ->where('status', '!=', TaskStatus::Completed->value))
            ->when($quickFilter === 'pending', fn ($query) => $query->where('status', TaskStatus::Pending->value))
            ->when($quickFilter === 'in_progress', fn ($query) => $query->where('status', TaskStatus::InProgress->value))
            ->when($quickFilter === 'completed', fn ($query) => $query->where('status', TaskStatus::Completed->value))
            ->when($quickFilter === 'overdue', fn ($query) => $query
                ->whereDate('due_date', '<', $today)
                ->where('status', '!=', TaskStatus::Completed->value));

        $tasks = $listQuery
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        $summaryBase = clone $baseQuery;
        if ($status !== TaskStatus::Completed->value) {
            $summaryBase->where('status', '!=', TaskStatus::Completed->value);
        }

        $summary = [
            'total' => (clone $baseQuery)->toBase()->count(),
            'urgent' => (clone $summaryBase)->where('is_urgent', true)->toBase()->count(),
            'overdue' => (clone $summaryBase)
                ->whereDate('due_date', '<', $today)
                ->where('status', '!=', TaskStatus::Completed->value)
                ->toBase()->count(),
            'in_progress' => (clone $summaryBase)->where('status', TaskStatus::InProgress->value)->toBase()->count(),
            'completed' => (clone $baseQuery)->where('status', TaskStatus::Completed->value)->toBase()->count(),
        ];

        return new TaskListResult(
            $tasks,
            $summary,
            $this->periodTaskCounts($baseQuery, $indicatorStartDate, $indicatorEndDate, $indicatorGrouping),
        );
    }

    /**
     * @param  list<string>  $statuses
     * @return LengthAwarePaginator<int, Task>
     */
    public function listAssignedToUser(User $user, int $perPage = 15, array $statuses = []): LengthAwarePaginator
    {
        $teamIds = $user->additionalTeams()->pluck('teams.id')->all();

        if ($user->team_id !== null) {
            $teamIds[] = $user->team_id;
        }

        return Task::query()
            ->with('team')
            ->whereHas('assignees', fn ($query) => $query->whereKey($user->id))
            ->when(! $user->isAdmin(), fn ($query) => $query->whereIn('team_id', $teamIds))
            ->when($statuses !== [], fn ($query) => $query->whereIn('status', $statuses))
            ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [TaskStatus::Completed->value])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'myWorkPage');
    }

    public function listOverdueForUser(User $user, int $perPage, bool $primaryTeamOnly = false): LengthAwarePaginator
    {
        return $this->overdueForUser($user, $primaryTeamOnly)
            ->with('team:id,name')
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->paginate($perPage, ['id', 'team_id', 'code', 'title', 'due_date'], 'overduePage');
    }

    public function countOverdueForUser(User $user, bool $primaryTeamOnly = false): int
    {
        return $this->overdueForUser($user, $primaryTeamOnly)->toBase()->count();
    }

    /** @return Builder<Task> */
    private function overdueForUser(User $user, bool $primaryTeamOnly): Builder
    {
        $query = $primaryTeamOnly
            ? Task::query()->forTeam($user->team_id ?? 0)
            : $this->tasksAccessibleTo($user);

        return $query->overdue(Carbon::today()->toDateString());
    }

    /** @return Builder<Task> */
    private function tasksAccessibleTo(User $user): Builder
    {
        $query = Task::query();
        if ($user->isAdmin()) {
            return $query;
        }

        $teamIds = $user->additionalTeams()->pluck('teams.id')->all();
        if ($user->team_id !== null) {
            $teamIds[] = $user->team_id;
        }

        return $query->whereIn('team_id', $teamIds);
    }

    public function reportForTeam(int $teamId, array $filters = []): TaskReportResult
    {
        $assigneeId = isset($filters['assignee_id']) ? (int) $filters['assignee_id'] : null;
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        $query = Task::query()
            ->forTeam($teamId)
            ->when($assigneeId, fn ($query) => $query->whereHas('assignees', fn ($assignees) => $assignees->whereKey($assigneeId)))
            ->when($startDate, fn ($query) => $query->where(function ($query) use ($startDate): void {
                $query->whereDate('due_date', '>=', $startDate)->orWhereNull('due_date');
            }))
            ->when($endDate, fn ($query) => $query->where(function ($query) use ($endDate): void {
                $query->whereDate('start_date', '<=', $endDate)->orWhereNull('start_date');
            }));

        $totals = (clone $query)->toBase()->selectRaw(
            'COUNT(*) AS total, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS in_progress, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed, '
            .'SUM(CASE WHEN is_urgent = true AND status != ? THEN 1 ELSE 0 END) AS urgent, '
            .'SUM(CASE WHEN due_date < ? AND status != ? THEN 1 ELSE 0 END) AS overdue',
            [
                TaskStatus::Pending->value,
                TaskStatus::InProgress->value,
                TaskStatus::Completed->value,
                TaskStatus::Completed->value,
                Carbon::today()->toDateString(),
                TaskStatus::Completed->value,
            ],
        )->first();

        if ((int) $totals->total > TaskReportTooLarge::MAX_TASKS) {
            throw new TaskReportTooLarge;
        }

        $tasks = $query
            ->with(['category', 'assignees'])
            ->orderByRaw('start_date IS NULL')
            ->orderBy('start_date')
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderByDesc('created_at')
            ->limit(TaskReportTooLarge::MAX_TASKS + 1)
            ->get();

        if ($tasks->count() > TaskReportTooLarge::MAX_TASKS) {
            throw new TaskReportTooLarge;
        }

        return new TaskReportResult($tasks, [
            'total' => (int) $totals->total,
            'pending' => (int) $totals->pending,
            'in_progress' => (int) $totals->in_progress,
            'completed' => (int) $totals->completed,
            'urgent' => (int) $totals->urgent,
            'overdue' => (int) $totals->overdue,
        ]);
    }

    /** @return list<array{label:string,value:int}> */
    private function periodTaskCounts($query, ?string $startDate, ?string $endDate, string $grouping): array
    {
        $period = IndicatorPeriodData::fromInput($startDate, $endDate, $grouping);
        $start = $period->start;
        $end = $period->end;
        $grouping = $period->grouping;

        $counts = (clone $query)
            ->whereNotNull('start_date')
            ->whereDate('start_date', '>=', $start)
            ->whereDate('start_date', '<=', $end)
            ->pluck('start_date')
            ->map(fn ($date): string => $this->periodKey(Carbon::parse($date), $grouping))
            ->countBy();

        $cursor = match ($grouping) {
            'daily' => $start->startOfDay(),
            'weekly' => $start->startOfWeek(),
            'monthly' => $start->startOfMonth(),
            default => $start->startOfYear(),
        };
        $periods = [];

        while ($cursor->isBefore($end) || $cursor->isSameDay($end)) {
            $key = $this->periodKey($cursor, $grouping);
            $periods[] = [
                'label' => match ($grouping) {
                    'daily' => $cursor->format('d/m'),
                    'weekly' => 'Sem. '.$cursor->isoWeek,
                    'monthly' => $cursor->translatedFormat('M/y'),
                    default => $cursor->format('Y'),
                },
                'value' => (int) ($counts[$key] ?? 0),
            ];

            $cursor = match ($grouping) {
                'daily' => $cursor->addDay(),
                'weekly' => $cursor->addWeek(),
                'monthly' => $cursor->addMonth(),
                default => $cursor->addYear(),
            };
        }

        return $periods;
    }

    private function periodKey(CarbonInterface $date, string $grouping): string
    {
        return match ($grouping) {
            'daily' => $date->format('Y-m-d'),
            'weekly' => $date->format('o-\\WW'),
            'monthly' => $date->format('Y-m'),
            'yearly' => $date->format('Y'),
            default => $date->format('Y-m'),
        };
    }
}
