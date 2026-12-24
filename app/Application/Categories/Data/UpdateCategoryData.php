<?php

namespace App\Application\Categories\Data;

use App\Domain\Categories\DefaultChecklists;
use App\Domain\Categories\Exceptions\CategoryEditConflict;
use App\Models\Category;

final readonly class UpdateCategoryData extends CategoryMutationData
{
    public function mergeChanges(self $original, Category $current): self
    {
        $before = $original->toPersistenceArray();
        $merged = $current->only(['name', 'team_id', 'description']);

        foreach ($this->toPersistenceArray() as $field => $value) {
            if ($value === $before[$field]) {
                continue;
            }

            if ($merged[$field] !== $before[$field] && $merged[$field] !== $value) {
                throw new CategoryEditConflict;
            }

            $merged[$field] = $value;
        }

        if ($this->defaultChecklist !== null) {
            DefaultChecklists::ensureUnchanged($original->defaultChecklist ?? [], $current->default_checklist ?? [], $this->defaultChecklist);
        }

        return self::fromArray([...$merged, 'default_checklist' => $this->defaultChecklist]);
    }
}
