<?php

namespace App\Application\Announcements;

use App\Application\Announcements\Contracts\AnnouncementRepository;
use App\Application\Announcements\Data\AnnouncementData;

class SaveAnnouncement
{
    public function __construct(private readonly AnnouncementRepository $announcements) {}

    public function handle(?int $id, AnnouncementData $data, ?AnnouncementData $original = null): bool
    {
        return $this->announcements->save($id, $data, $original);
    }
}
