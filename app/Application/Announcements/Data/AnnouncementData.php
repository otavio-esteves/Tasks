<?php

namespace App\Application\Announcements\Data;

final readonly class AnnouncementData
{
    public function __construct(
        public string $title,
        public string $body,
    ) {}
}
