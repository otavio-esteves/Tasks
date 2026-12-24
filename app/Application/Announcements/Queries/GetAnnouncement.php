<?php

namespace App\Application\Announcements\Queries;

use App\Application\Announcements\Contracts\AnnouncementRepository;
use App\Models\Announcement;

class GetAnnouncement
{
    public function __construct(private readonly AnnouncementRepository $announcements) {}

    public function handle(int $id): Announcement
    {
        return $this->announcements->get($id);
    }
}
