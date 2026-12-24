<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Announcements\Contracts\AnnouncementRepository;
use App\Application\Announcements\Data\AnnouncementData;
use App\Models\Announcement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentAnnouncementRepository implements AnnouncementRepository
{
    public function paginate(int $perPage, string $pageName): LengthAwarePaginator
    {
        return Announcement::query()->orderByDesc('id')->paginate($perPage, ['*'], $pageName);
    }

    public function count(): int
    {
        return Announcement::query()->count();
    }

    public function get(int $id): Announcement
    {
        return Announcement::query()->findOrFail($id);
    }

    public function save(?int $id, AnnouncementData $data): bool
    {
        $attributes = ['title' => $data->title, 'body' => $data->body];

        if ($id === null) {
            return Announcement::query()->create($attributes)->exists;
        }

        return Announcement::query()->whereKey($id)->update($attributes) > 0;
    }

    public function delete(int $id): bool
    {
        return Announcement::query()->whereKey($id)->delete() > 0;
    }
}
