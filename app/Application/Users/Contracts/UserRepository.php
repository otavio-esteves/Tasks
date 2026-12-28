<?php

namespace App\Application\Users\Contracts;

use App\Application\Users\Data\CreateUserData;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface UserRepository
{
    /** @return Collection<int, User> */
    public function listForTeam(int $teamId, ?array $ids = null): Collection;

    /** @return LengthAwarePaginator<int, User> */
    public function searchForTeam(int $teamId, string $search): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, User> */
    public function listAll(string $search = '', int $perPage = 20): LengthAwarePaginator;

    /** @return Collection<int, User> */
    public function listPublicAccessCandidates(): Collection;

    public function find(int $userId): ?User;

    public function emailExists(string $email): bool;

    public function create(CreateUserData $data): User;

    /** @param list<int> $userIds */
    public function allBelongToTeam(array $userIds, int $teamId): bool;

    public function countAdministrators(): int;

    public function setAdministrator(User $user, bool $isAdministrator): User;

    public function deleteAccount(int $userId): void;

    /**
     * @param  list<int>  $teamIds
     * @param  list<int>|null  $originalTeamIds
     */
    public function setTeams(
        User $user,
        array $teamIds,
        int $actorId,
        ?array $originalTeamIds = null,
        ?int $confirmedPublicTeamId = null,
    ): User;
}
