<?php

namespace App\Application\Tasks\Data;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class TaskListResult
{
    /**
     * @param  array{total:int, urgent:int, overdue:int, in_progress:int, completed:int}  $summary
     * @param  list<array{label:string,date:string,value:int,in_progress:int,completion_percentage:float|null}>  $monthlyTasks
     */
    public function __construct(
        public LengthAwarePaginator $tasks,
        public array $summary,
        public array $monthlyTasks,
    ) {}
}
