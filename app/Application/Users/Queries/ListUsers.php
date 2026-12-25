<?php

namespace App\Application\Users\Queries;

use App\Application\Users\Contracts\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListUsers
{
    public function __construct(private readonly UserRepository $users) {}

    public function handle(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        return $this->users->listAll($search, $perPage);
    }
}
