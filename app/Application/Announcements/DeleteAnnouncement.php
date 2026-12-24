<?php

namespace App\Application\Announcements;

use App\Application\Announcements\Contracts\AnnouncementRepository;

class DeleteAnnouncement
{
    public function __construct(private readonly AnnouncementRepository $announcements) {}

    public function handle(int $id): bool
    {
        return $this->announcements->delete($id);
    }
}
