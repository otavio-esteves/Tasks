<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Teams\Contracts\TeamRepository;
use App\Application\Teams\Data\TeamMutationData;
use App\Domain\Teams\Exceptions\TeamEditConflict;
use App\Domain\Teams\Exceptions\TeamHasActiveDependencies;
use App\Domain\Teams\Exceptions\TeamNotFound;
use App\Models\Category;
use App\Models\DocumentFolder;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamDocument;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentTeamRepository implements TeamRepository
{
    public function paginate(string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        return Team::query()
            ->search($search)
            ->withCount('categories')
            ->paginate($perPage);
    }

    public function listOptions(): Collection
    {
        return Team::query()
            ->orderBy('name')
            ->get();
    }

    public function findById(int $teamId): ?Team
    {
        return Team::query()->find($teamId);
    }

    public function lockActiveTeams(array $teamIds): bool
    {
        // A exclusão usa FOR UPDATE na mesma linha antes de consultar as dependências.
        $lockedIds = Team::query()->whereKey($teamIds)->orderBy('id')->sharedLock()->pluck('id')->all();

        return count($lockedIds) === count($teamIds);
    }

    public function nameOrSlugExists(string $name, string $slug, ?int $ignoreTeamId = null): bool
    {
        return Team::withTrashed()
            ->where(function ($query) use ($name, $slug): void {
                $query->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->orWhere('slug', $slug);
            })
            ->when($ignoreTeamId !== null, fn ($query) => $query->where('id', '!=', $ignoreTeamId))
            ->exists();
    }

    private function hasActiveDependencies(Team $team): bool
    {
        return User::query()
            ->where(fn ($query) => $query->where('team_id', $team->id)
                ->orWhereHas('additionalTeams', fn ($teams) => $teams->whereKey($team->id)))
            ->exists()
            || Category::query()->where('team_id', $team->id)->exists()
            || Task::query()->where('team_id', $team->id)->exists()
            || DocumentFolder::query()->where('team_id', $team->id)->exists()
            || TeamDocument::query()->where('team_id', $team->id)->exists();
    }

    public function save(?Team $team, TeamMutationData $data, string $slug): Team
    {
        return DB::transaction(function () use ($team, $data, $slug): Team {
            if ($team === null) {
                $team = new Team;
            } else {
                $locked = Team::query()->lockForUpdate()->find($team->id) ?? throw new TeamNotFound;
                if ($locked->getRawOriginal() !== $team->getRawOriginal()) {
                    throw new TeamEditConflict;
                }
                $team = $locked;
            }

            $team->fill([...$data->toPersistenceArray(), 'slug' => $slug])->save();

            return $team->refresh();
        });
    }

    public function delete(Team $team): void
    {
        DB::transaction(function () use ($team): void {
            $team = Team::query()->lockForUpdate()->find($team->id) ?? throw new TeamNotFound;
            if ($this->hasActiveDependencies($team)) {
                throw new TeamHasActiveDependencies;
            }

            $team->delete();
        });
    }
}
