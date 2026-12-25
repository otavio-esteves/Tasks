<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Users\Contracts\UserRepository;
use App\Application\Users\Data\CreateUserData;
use App\Domain\Users\Exceptions\InvalidUserTeam;
use App\Domain\Users\Exceptions\LastAdministratorRequired;
use App\Domain\Users\Exceptions\UserNotFound;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentUserRepository implements UserRepository
{
    /** @return Builder<User> */
    private function teamMembers(int $teamId): Builder
    {
        return User::query()
            ->where(fn ($query) => $query->where('team_id', $teamId)
                ->orWhereHas('additionalTeams', fn ($teams) => $teams->whereKey($teamId)))
            ->orderBy('name')
            ->orderBy('id');
    }

    public function listForTeam(int $teamId, ?array $ids = null): Collection
    {
        return $this->teamMembers($teamId)
            ->when(is_array($ids), fn ($query) => $query->whereKey($ids))
            ->get(['id', 'name', 'email', 'team_id', 'is_admin']);
    }

    public function searchForTeam(int $teamId, string $search): LengthAwarePaginator
    {
        $term = mb_strtolower(trim($search));

        return $this->teamMembers($teamId)
            ->when($term !== '', fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', ["%{$term}%"]))
            ->paginate(20, ['id', 'name'], 'assigneesPage');
    }

    public function listAll(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        $term = mb_strtolower(trim($search));

        return User::query()
            ->with(['team:id,name', 'additionalTeams:id,name'])
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('LOWER(name) LIKE ?', ["%{$term}%"])
                ->orWhereRaw('LOWER(email) LIKE ?', ["%{$term}%"])))
            ->orderByDesc('is_admin')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage, ['id', 'name', 'email', 'team_id', 'is_admin'], 'usersPage');
    }

    public function listPublicAccessCandidates(): Collection
    {
        return User::query()
            ->with('team:id,name')
            ->where('is_admin', false)
            ->whereNotNull('team_id')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function find(int $userId): ?User
    {
        return User::query()->with('additionalTeams:id,name')->find($userId);
    }

    public function emailExists(string $email): bool
    {
        return User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists();
    }

    public function create(CreateUserData $data): User
    {
        $user = new User;
        $user->fill([
            'name' => $data->name,
            'email' => $data->email,
            'password' => $data->password,
            'team_id' => $data->teamId,
        ]);
        $user->forceFill([
            'is_admin' => $data->isAdministrator,
        ])->save();

        return $user->refresh();
    }

    public function allBelongToTeam(array $userIds, int $teamId): bool
    {
        $ids = array_values(array_unique($userIds));

        if ($ids === []) {
            return true;
        }

        return User::query()
            ->whereIn('id', $ids)
            ->where(fn ($query) => $query->where('team_id', $teamId)
                ->orWhereHas('additionalTeams', fn ($teams) => $teams->whereKey($teamId)))
            ->count() === count($ids);
    }

    public function countAdministrators(): int
    {
        return User::query()->where('is_admin', true)->count();
    }

    public function setAdministrator(User $user, bool $isAdministrator): User
    {
        return DB::transaction(function () use ($user, $isAdministrator): User {
            $this->lockAdministrators();
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $isAdministrator) {
                $this->ensureAnotherAdministratorRemains($user);
            }

            $user->forceFill(['is_admin' => $isAdministrator])->save();

            return $user->refresh();
        });
    }

    public function deleteAccount(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            $this->lockAdministrators();
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $this->ensureAnotherAdministratorRemains($user);
            $user->delete();
        });
    }

    private function lockAdministrators(): void
    {
        User::query()->where('is_admin', true)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function ensureAnotherAdministratorRemains(User $user): void
    {
        if ($user->isAdmin() && $this->countAdministrators() <= 1) {
            throw new LastAdministratorRequired;
        }
    }

    public function setTeams(User $user, array $teamIds, int $actorId): User
    {
        return DB::transaction(function () use ($user, $teamIds, $actorId): User {
            $user = User::query()->lockForUpdate()->find($user->id) ?? throw new UserNotFound;
            if ($teamIds === [] && ! $user->isAdmin()) {
                throw new InvalidUserTeam;
            }
            $primaryTeamId = in_array($user->team_id, $teamIds, true) ? $user->team_id : ($teamIds[0] ?? null);
            $additionalTeamIds = array_values(array_diff($teamIds, [$primaryTeamId]));

            $tasks = Task::withTrashed()
                ->whereHas('assignees', fn ($query) => $query->whereKey($user->id))
                ->whereNotIn('tasks.team_id', $teamIds)
                ->orderBy('tasks.id')
                ->lockForUpdate()
                ->with('assignees:id')
                ->get();

            foreach ($tasks as $task) {
                $previousAssigneeIds = $task->assignees->pluck('id')->map(fn ($id): int => (int) $id)->all();
                $task->assignees()->detach($user->id);
                $task->histories()->create([
                    'description' => 'Responsável removido após mudança de equipe.',
                    'user_id' => $actorId,
                    'metadata' => [
                        'assignee_ids' => [
                            'from' => $previousAssigneeIds,
                            'to' => array_values(array_diff($previousAssigneeIds, [$user->id])),
                        ],
                    ],
                ]);
            }

            $user->team_id = $primaryTeamId;
            $user->save();
            $user->additionalTeams()->sync($additionalTeamIds);

            return $user->refresh();
        });
    }
}
