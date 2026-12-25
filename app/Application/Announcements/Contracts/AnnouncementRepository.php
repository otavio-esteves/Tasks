<?php

namespace App\Application\Announcements\Contracts;

use App\Application\Announcements\Data\AnnouncementData;
use App\Models\Announcement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AnnouncementRepository
{
    public function paginate(int $perPage, string $pageName): LengthAwarePaginator;

    public function count(): int;

    public function get(int $id): Announcement;

    public function save(?int $id, AnnouncementData $data, ?AnnouncementData $original = null): bool;

    public function delete(int $id): bool;
}
