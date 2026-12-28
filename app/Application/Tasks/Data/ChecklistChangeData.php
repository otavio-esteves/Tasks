<?php

namespace App\Application\Tasks\Data;

final readonly class ChecklistChangeData
{
    private function __construct(
        public ?int $itemId,
        public ?string $newLabel,
        public ?bool $completed,
        public ?int $targetId = null,
        public bool $afterTarget = false,
    ) {}

    public static function add(string $label): self
    {
        return new self(null, $label, null);
    }

    public static function remove(int $id): self
    {
        return new self($id, null, null);
    }

    public static function complete(int $id, bool $completed): self
    {
        return new self($id, null, $completed);
    }

    public static function move(int $id, int $targetId, bool $afterTarget): self
    {
        return new self($id, null, null, $targetId, $afterTarget);
    }
}
