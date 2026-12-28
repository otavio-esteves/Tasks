<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Categories\Contracts\CategoryRepository;
use App\Application\Categories\Data\CategoryMutationData;
use App\Application\Teams\Contracts\TeamRepository;
use App\Domain\Categories\DefaultChecklists;
use App\Domain\Categories\Exceptions\CategoryEditConflict;
use App\Domain\Categories\Exceptions\CategoryHasActiveTasks;
use App\Domain\Categories\Exceptions\CategoryNotFound;
use App\Domain\Teams\Exceptions\TeamNotFound;
use App\Models\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EloquentCategoryRepository implements CategoryRepository
{
    public function __construct(private readonly TeamRepository $teams) {}

    public function belongsToTeam(int $categoryId, int $teamId): bool
    {
        return Category::query()
            ->whereKey($categoryId)
            ->where('team_id', $teamId)
            ->sharedLock()
            ->first(['id']) !== null;
    }

    public function paginate(string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        return Category::query()
            ->with('team')
            ->search($search)
            ->latest()
            ->paginate($perPage);
    }

    public function findById(int $categoryId): ?Category
    {
        return Category::query()->find($categoryId);
    }

    public function slugExistsForTeam(int $teamId, string $slug, ?int $ignoreCategoryId = null): bool
    {
        return Category::withTrashed()
            ->where('team_id', $teamId)
            ->where('slug', $slug)
            ->when($ignoreCategoryId !== null, fn ($query) => $query->where('id', '!=', $ignoreCategoryId))
            ->exists();
    }

    public function hasActiveTasks(Category $category): bool
    {
        return $category->tasks()->exists();
    }

    public function save(?Category $category, CategoryMutationData $data, string $slug): Category
    {
        return DB::transaction(function () use ($category, $data, $slug): Category {
            if (! $this->teams->lockActiveTeams([$data->teamId])) {
                throw new TeamNotFound;
            }

            if ($category === null) {
                $category = new Category;
            } else {
                $locked = Category::query()->lockForUpdate()->find($category->id) ?? throw new CategoryNotFound;
                if ($locked->getRawOriginal() !== $category->getRawOriginal()) {
                    throw new CategoryEditConflict;
                }
                $category = $locked;
                if ($category->team_id !== $data->teamId && $this->hasActiveTasks($category)) {
                    throw CategoryHasActiveTasks::preventsMoving();
                }
            }

            if ($data->defaultChecklist !== null) {
                $category->default_checklist = $data->defaultChecklist;
            } elseif ($category->default_checklist === null && (! $category->exists || $category->slug !== $slug)) {
                $category->default_checklist = DefaultChecklists::BY_SLUG[$slug] ?? null;
            }

            $category->fill([
                ...$data->toPersistenceArray(),
                'slug' => $slug,
            ]);
            $category->save();

            return $category->refresh();
        });
    }

    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $category = Category::query()->lockForUpdate()->find($category->id) ?? throw new CategoryNotFound;
            if ($this->hasActiveTasks($category)) {
                throw CategoryHasActiveTasks::preventsDeletion();
            }

            $category->delete();
        });
    }
}
