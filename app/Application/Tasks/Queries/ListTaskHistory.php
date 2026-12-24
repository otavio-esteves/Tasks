<?php

namespace App\Application\Tasks\Queries;

use App\Application\Tasks\Contracts\TaskRepository;
use App\Application\Tasks\Data\HistoryItemData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListTaskHistory
{
    public function __construct(private TaskRepository $tasks) {}

    /** @return LengthAwarePaginator<int, array{id:non-negative-int,description:string,created_at:?string,user_name:?string,metadata:?array}> */
    public function handle(int $teamId, int $taskId, int $perPage = 10): LengthAwarePaginator
    {
        $history = $this->tasks->historyForTask($teamId, $taskId, $perPage);
        $history->through(fn ($entry) => ['id' => $entry->id, ...HistoryItemData::fromModel($entry)->toFormState()]);

        return $history;
    }
}
