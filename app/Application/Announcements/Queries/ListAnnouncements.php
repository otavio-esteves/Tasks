<?php

namespace App\Application\Announcements\Queries;

use App\Application\Announcements\Contracts\AnnouncementRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListAnnouncements
{
    public function __construct(private readonly AnnouncementRepository $announcements) {}

    public function handle(int $perPage, string $pageName): LengthAwarePaginator
    {
        return $this->announcements->paginate($perPage, $pageName);
    }
}
