<?php

namespace App\Application\Tasks\Data;

use App\Domain\Tasks\Exceptions\TaskEditConflict;

final readonly class UpdateTaskData extends TaskMutationData
{
    public function editState(): array
    {
        $assignees = $this->assigneeIds;
        sort($assignees);

        return [...$this->toPersistenceArray(), 'assignee_ids' => $assignees];
    }

    public function mergeChanges(self $original, self $current): self
    {
        $before = $original->editState();
        $merged = $current->editState();

        foreach ($this->editState() as $field => $value) {
            if ($value === $before[$field]) {
                continue;
            }

            if ($merged[$field] !== $before[$field] && $merged[$field] !== $value) {
                throw new TaskEditConflict;
            }

            $merged[$field] = $value;
        }

        return self::fromArray([...$merged, 'checklist_items' => $this->checklistItemsForMutation()]);
    }
}
