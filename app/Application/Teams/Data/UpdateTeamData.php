<?php

namespace App\Application\Teams\Data;

use App\Domain\Teams\Exceptions\TeamEditConflict;
use App\Models\Team;

final readonly class UpdateTeamData extends TeamMutationData
{
    public function mergeChanges(self $original, Team $current): self
    {
        $before = $original->toPersistenceArray();
        $merged = self::fromArray($current->only(['name', 'description', 'icon']))->toPersistenceArray();

        foreach ($this->toPersistenceArray() as $field => $value) {
            if ($value === $before[$field]) {
                continue;
            }

            if ($merged[$field] !== $before[$field] && $merged[$field] !== $value) {
                throw new TeamEditConflict;
            }

            $merged[$field] = $value;
        }

        return self::fromArray($merged);
    }
}
