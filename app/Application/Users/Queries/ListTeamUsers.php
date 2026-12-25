<?php

namespace App\Application\Users\Queries;

use App\Application\Users\Contracts\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListTeamUsers
{
    public function __construct(private readonly UserRepository $users) {}

    public function handle(int $teamId, ?array $ids = null): Collection
    {
        return $this->users->listForTeam($teamId, $ids);
    }

    public function search(int $teamId, string $search): LengthAwarePaginator
    {
        return $this->users->searchForTeam($teamId, $search);
    }
}
