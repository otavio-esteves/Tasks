<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\ChecklistChangeData;
use App\Application\Tasks\Data\ChecklistItemData;
use App\Application\Tasks\Data\CreateTaskData;
use App\Application\Tasks\Data\IndicatorPeriodData;
use App\Application\Tasks\Data\TaskListResult;
use App\Application\Tasks\Data\TaskMutationData;
use App\Application\Tasks\Data\TaskReportResult;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Application\Tasks\Validators\EnsureAssigneesBelongToTeam;
use App\Application\Tasks\Validators\EnsureCategoryBelongsToTeam;
use App\Domain\Tasks\Exceptions\ChecklistItemRemoved;
use App\Domain\Tasks\Exceptions\TaskNotFound;
use App\Domain\Tasks\Exceptions\TaskReportTooLarge;
use App\Domain\Tasks\TaskDateRange;
use App\Domain\Tasks\TaskStatus;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskHistory;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class EloquentTaskRepository implements TaskRepository
{
    public function __construct(
        private readonly EnsureCategoryBelongsToTeam $ensureCategoryBelongsToTeam,
        private readonly EnsureAssigneesBelongToTeam $ensureAssigneesBelongToTeam,
    ) {}

    private function validateLinksForWrite(int $teamId, TaskMutationData $data, ?UpdateTaskData $original = null): void
    {
        // Transferências bloqueiam os mesmos registros antes de consultar as tarefas.
        if ($original === null || $data->categoryId !== $original->categoryId) {
            $this->ensureCategoryBelongsToTeam->handle($teamId, $data->categoryId);
        }

        if ($data->assigneeIds !== [] && ($original === null || $data->assigneeIds !== $original->assigneeIds)) {
            User::query()->whereKey($data->assigneeIds)->orderBy('id')->sharedLock()->get(['id']);
            $this->ensureAssigneesBelongToTeam->handle($teamId, $data->assigneeIds);
        }
    }

    public function createForTeam(int $teamId, int $userId, CreateTaskData $data): Task
    {
        return DB::transaction(function () use ($teamId, $userId, $data): Task {
            $this->validateLinksForWrite($teamId, $data);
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

            return $task->fresh(['category', 'assignees', 'checklistItems', 'attachments']);
        });
    }

    public function findByIdForTeam(int $teamId, int $taskId): ?Task
    {
        return Task::query()
            ->with(['category', 'assignees', 'checklistItems', 'attachments'])
            ->forTeam($teamId)
            ->whereKey($taskId)
            ->first();
    }

    public function update(
        Task $task,
        int $userId,
        UpdateTaskData $data,
        bool $writeChecklist = true,
        ?ChecklistChangeData $checklistChange = null,
        ?UpdateTaskData $original = null,
    ): Task {
        return DB::transaction(function () use ($task, $userId, $data, $writeChecklist, $checklistChange, $original): Task {
            $this->validateLinksForWrite($task->team_id, $data, $original);
            $task = $this->lockTask($task);
            if ($original !== null) {
                $data = $data->mergeChanges($original, UpdateTaskData::fromTask($task, includeChecklist: false));
            }

            if ($task->start_date?->toDateString() !== $data->startDate || $task->due_date?->toDateString() !== $data->dueDate) {
                TaskDateRange::ensureOrdered($data->startDate, $data->dueDate);
            }

            $previous = $task->getOriginal();

            $oldAssigneeIds = $task->assignees->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();

            $task->fill($data->toPersistenceArray());
            $changes = $task->getDirty();
            $task->save();

            $logs = [];
            $metadata = [];

            // Standard field changes
            if (array_key_exists('title', $changes)) {
                $old = $previous['title'] ?? '';
                $new = $changes['title'];
                $logs[] = "Título alterado de '{$old}' para '{$new}'.";
                $metadata['title'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('location', $changes)) {
                $old = $previous['location'] ?? 'Nenhum';
                $new = $changes['location'] ?? 'Nenhum';
                $logs[] = "Localização alterada de '{$old}' para '{$new}'.";
                $metadata['location'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('start_date', $changes)) {
                $old = isset($previous['start_date']) ? Carbon::parse($previous['start_date'])->format('d/m/Y') : 'Não definida';
                $new = isset($changes['start_date']) ? Carbon::parse($changes['start_date'])->format('d/m/Y') : 'Não definida';
                $logs[] = "Data inicial alterada de {$old} para {$new}.";
                $metadata['start_date'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('due_date', $changes)) {
                $old = isset($previous['due_date']) ? Carbon::parse($previous['due_date'])->format('d/m/Y') : 'Não definido';
                $new = isset($changes['due_date']) ? Carbon::parse($changes['due_date'])->format('d/m/Y') : 'Não definido';
                $logs[] = "Data final alterada de {$old} para {$new}.";
                $metadata['due_date'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('is_urgent', $changes)) {
                $old = ! empty($previous['is_urgent']) ? 'Urgente' : 'Normal';
                $new = ! empty($changes['is_urgent']) ? 'Urgente' : 'Normal';
                $logs[] = "Prioridade alterada de {$old} para {$new}.";
                $metadata['is_urgent'] = ['from' => $old, 'to' => $new];
            }
            if (array_key_exists('observation', $changes)) {
                $logs[] = 'Observação atualizada.';
                $metadata['observation'] = ['from' => $previous['observation'] ?? '', 'to' => $changes['observation'] ?? ''];
            }
            if (array_key_exists('category_id', $changes)) {
                $logs[] = 'Categoria alterada.';
                $metadata['category_id'] = ['from' => $previous['category_id'] ?? '', 'to' => $changes['category_id'] ?? ''];
            }

            $newAssigneeIds = collect($data->assigneeIds)->sort()->values()->all();
            if ($oldAssigneeIds !== $newAssigneeIds) {
                $names = $task->assignees->pluck('name', 'id')->all();
                $task->assignees()->sync($newAssigneeIds);
                $task->load('assignees:id,name');
                $logs[] = 'Responsáveis pela tarefa atualizados.';
                $metadata['assignee_ids'] = [
                    'from' => $oldAssigneeIds,
                    'to' => $newAssigneeIds,
                    'names' => $names + $task->assignees->pluck('name', 'id')->all(),
                ];
            }

            if ($checklistChange !== null) {
                $logs = [...$logs, ...$this->applyChecklist($task, $this->checklistWithChange($task, $checklistChange), $metadata)];
            } elseif ($writeChecklist) {
                $logs = [...$logs, ...$this->applyChecklist($task, $data->checklistItems, $metadata)];
            }

            if ($logs !== []) {
                $task->histories()->create([
                    'description' => implode("\n", $logs),
                    'user_id' => $userId,
                    'metadata' => $metadata,
                ]);
            }

            return $task->fresh(['category', 'assignees', 'checklistItems', 'attachments']);
        });
    }

    /** @return \Illuminate\Pagination\LengthAwarePaginator<int, TaskHistory> */
    public function historyForTask(int $teamId, int $taskId, int $perPage): LengthAwarePaginator
    {
        $task = Task::query()->forTeam($teamId)->find($taskId) ?? throw new TaskNotFound;

        return $task->histories()->with('user:id,name')->paginate($perPage, ['*'], 'taskHistoryPage');
    }

    public function changeChecklist(Task $task, int $userId, ChecklistChangeData $change): Task
    {
        return DB::transaction(function () use ($task, $userId, $change): Task {
            $task = $this->lockTask($task);
            $metadata = [];
            $logs = $this->applyChecklist($task, $this->checklistWithChange($task, $change), $metadata);
            if ($logs !== []) {
                $task->histories()->create([
                    'description' => implode("\n", $logs),
                    'user_id' => $userId,
                    'metadata' => $metadata,
                ]);
            }

            return $task->load('checklistItems');
        });
    }

    /** @return list<ChecklistItemData> */
    private function checklistWithChange(Task $task, ChecklistChangeData $change): array
    {
        if ($change->targetId !== null) {
            return $this->reorderChecklist($task, $change);
        }

        if ($change->completed !== null && ! $task->checklistItems->contains('id', $change->itemId)) {
            throw new ChecklistItemRemoved;
        }

        $items = [];
        foreach ($task->checklistItems as $item) {
            if ($item->id !== $change->itemId) {
                $items[] = ChecklistItemData::fromModel($item);
            } elseif ($change->completed !== null) {
                $items[] = new ChecklistItemData($item->label, $change->completed, $item->sort_order, $item->id);
            }
        }

        if ($change->newLabel !== null) {
            $nextOrder = ($task->checklistItems->max('sort_order') ?? -1) + 1;
            $items[] = new ChecklistItemData($change->newLabel, false, $nextOrder);
        }

        return $items;
    }

    /** @return list<ChecklistItemData> */
    private function reorderChecklist(Task $task, ChecklistChangeData $change): array
    {
        $items = $task->checklistItems->values()->all();
        $ids = array_column($items, 'id');
        $from = array_search($change->itemId, $ids, true);
        $target = array_search($change->targetId, $ids, true);
        if ($from === false || $target === false) {
            throw new ChecklistItemRemoved;
        }

        // Resolve the destination against the locked checklist, including concurrent additions.
        $to = $target + (int) $change->afterTarget - (int) ($from < $target);
        if ($from === $target || $from === $to) {
            return array_map(ChecklistItemData::fromModel(...), $items);
        }

        $moved = array_splice($items, $from, 1);
        array_splice($items, $to, 0, $moved);

        return array_map(
            fn (TaskChecklist $item, int $index) => new ChecklistItemData($item->label, $item->is_completed, $index, $item->id),
            $items,
            array_keys($items),
        );
    }

    private function lockTask(Task $task): Task
    {
        return Task::query()->forTeam($task->team_id)->lockForUpdate()->find($task->id)
            ?? throw new TaskNotFound;
    }

    /**
     * @param  list<ChecklistItemData>  $items
     * @param  array<string, mixed>  $metadata
     * @return list<string>
     */
    private function applyChecklist(Task $task, array $items, array &$metadata): array
    {
        $oldChecklist = $this->checklistSnapshot($task);
        $logs = $this->syncChecklist($task, $items);
        $newChecklist = array_map(fn (ChecklistItemData $item): array => [
            'label' => $item->label,
            'is_completed' => $item->isCompleted,
        ], $items);

        if ($oldChecklist !== $newChecklist) {
            $metadata['checklist'] = ['from' => $oldChecklist, 'to' => $newChecklist];
        }

        return $logs;
    }

    /**
     * @param  list<ChecklistItemData>  $items
     * @return list<string>
     */
    private function syncChecklist(Task $task, array $items): array
    {
        /** @var array<int, TaskChecklist> $existing */
        $existing = $task->checklistItems->keyBy('id')->all();
        $retainedIds = [];
        $logs = [];
        $orderChanged = false;

        foreach ($items as $checklistItem) {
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

    public function changeStatus(Task $task, int $userId, TaskStatus $status): Task
    {
        return DB::transaction(function () use ($task, $userId, $status): Task {
            $task = $this->lockTask($task);
            $oldStatus = $task->status;
            if ($oldStatus === $status) {
                return $task;
            }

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

            return $task->fresh(['category', 'assignees', 'checklistItems', 'attachments']);
        });
    }

    public function delete(Task $task): void
    {
        DB::transaction(function () use ($task): void {
            $task->delete();
        });
    }

    public function listForTeam(int $teamId, string $search = '', array $filters = [], int $perPage = 15, bool $includePeriods = true): TaskListResult
    {
        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : null;
        $assigneeId = isset($filters['assignee_id']) ? (int) $filters['assignee_id'] : null;
        $status = $filters['status'] ?? null;
        $statuses = $status !== null && $status !== '' ? [$status] : ($filters['statuses'] ?? []);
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
            ->when($statuses !== [], fn ($query) => $query->whereIn('status', $statuses))
            ->when($urgent !== null, fn ($query) => $query->where('is_urgent', (bool) $urgent));

        $summary = $this->summarize($baseQuery, $today);
        $listQuery = clone $baseQuery;

        $listQuery->when($quickFilter === 'urgent', fn ($query) => $query
            ->where('is_urgent', true)
            ->where('status', '!=', TaskStatus::Completed->value))
            ->when($quickFilter === 'pending', fn ($query) => $query->where('status', TaskStatus::Pending->value))
            ->when($quickFilter === 'in_progress', fn ($query) => $query->where('status', TaskStatus::InProgress->value))
            ->when($quickFilter === 'completed', fn ($query) => $query->where('status', TaskStatus::Completed->value))
            ->when($quickFilter === 'overdue', fn ($query) => $query->overdue($today));

        $tasks = $listQuery
            ->withCount([
                'checklistItems',
                'checklistItems as completed_checklist_items_count' => fn ($query) => $query->where('is_completed', true),
            ])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage, total: $quickFilter === null ? $summary['total'] : null);

        return new TaskListResult(
            $tasks,
            $summary,
            $includePeriods ? $this->periodTaskCounts($baseQuery, $indicatorStartDate, $indicatorEndDate, $indicatorGrouping) : [],
        );
    }

    /**
     * @param  list<string>  $statuses
     * @return LengthAwarePaginator<int, Task>
     */
    public function listAssignedToUser(User $user, int $perPage = 15, array $statuses = []): LengthAwarePaginator
    {
        return $this->tasksAccessibleTo($user)
            ->with('team')
            ->whereHas('assignees', fn ($query) => $query->whereKey($user->id))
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

        $summary = $this->summarize($query, Carbon::today()->toDateString());

        if ($summary['total'] > TaskReportTooLarge::MAX_TASKS) {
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

        return new TaskReportResult($tasks, $summary);
    }

    /** @param Builder<Task> $query
     * @return array{total:int,pending:int,in_progress:int,completed:int,urgent:int,overdue:int}
     */
    private function summarize(Builder $query, string $today): array
    {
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
                $today,
                TaskStatus::Completed->value,
            ],
        )->first();

        return [
            'total' => (int) $totals->total,
            'pending' => (int) $totals->pending,
            'in_progress' => (int) $totals->in_progress,
            'completed' => (int) $totals->completed,
            'urgent' => (int) $totals->urgent,
            'overdue' => (int) $totals->overdue,
        ];
    }

    /** @return list<array{label:string,date:string,value:int,in_progress:int,completion_percentage:float|null}> */
    private function periodTaskCounts($query, ?string $startDate, ?string $endDate, string $grouping): array
    {
        $period = IndicatorPeriodData::fromInput($startDate, $endDate, $grouping);
        $start = $period->start;
        $end = $period->end;
        $grouping = $period->grouping;

        $dailyCounts = (clone $query)->toBase()
            ->whereBetween('start_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw(
                'start_date, COUNT(*) AS total, '
                .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS in_progress, '
                .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed',
                [TaskStatus::InProgress->value, TaskStatus::Completed->value],
            )
            ->groupBy('start_date')
            ->get();

        $counts = [];
        foreach ($dailyCounts as $day) {
            $key = $this->periodKey(Carbon::parse($day->start_date), $grouping);
            $counts[$key]['total'] = ($counts[$key]['total'] ?? 0) + (int) $day->total;
            $counts[$key]['in_progress'] = ($counts[$key]['in_progress'] ?? 0) + (int) $day->in_progress;
            $counts[$key]['completed'] = ($counts[$key]['completed'] ?? 0) + (int) $day->completed;
        }

        $cursor = match ($grouping) {
            'daily' => $start->startOfDay(),
            'weekly' => $start->startOfWeek(CarbonInterface::MONDAY),
            'monthly' => $start->startOfMonth(),
            default => $start->startOfYear(),
        };
        $periods = [];

        while ($cursor->isBefore($end) || $cursor->isSameDay($end)) {
            $key = $this->periodKey($cursor, $grouping);
            $total = $counts[$key]['total'] ?? 0;
            $periods[] = [
                'label' => match ($grouping) {
                    'daily' => $cursor->format('d/m'),
                    'weekly' => 'Sem. '.$cursor->isoWeek,
                    'monthly' => $cursor->locale('pt_BR')->translatedFormat('M/y'),
                    default => $cursor->format('Y'),
                },
                'date' => $cursor->toDateString(),
                'value' => $total,
                'in_progress' => $counts[$key]['in_progress'] ?? 0,
                'completion_percentage' => $total > 0 ? round(100 * $counts[$key]['completed'] / $total, 1) : null,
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
