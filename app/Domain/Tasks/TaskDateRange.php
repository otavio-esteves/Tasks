<?php

namespace App\Domain\Tasks;

use App\Domain\Tasks\Exceptions\InvalidTaskDateRange;

final class TaskDateRange
{
    public static function ensureOrdered(?string $start, ?string $due): void
    {
        if ($start !== null && $due !== null && $due < $start) {
            throw new InvalidTaskDateRange;
        }
    }
}
