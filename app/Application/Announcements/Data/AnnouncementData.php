<?php

namespace App\Application\Announcements\Data;

use App\Domain\Announcements\Exceptions\AnnouncementEditConflict;

final readonly class AnnouncementData
{
    public function __construct(
        public string $title,
        public string $body,
    ) {}

    public function mergeChanges(self $original, self $current): self
    {
        $merged = [];
        foreach (['title', 'body'] as $field) {
            $merged[$field] = $current->$field;
            if ($this->$field === $original->$field) {
                continue;
            }

            if ($current->$field !== $original->$field && $current->$field !== $this->$field) {
                throw new AnnouncementEditConflict;
            }
            $merged[$field] = $this->$field;
        }

        return new self($merged['title'], $merged['body']);
    }
}
