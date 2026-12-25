<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Announcements\Contracts\AnnouncementRepository;
use App\Application\Announcements\Data\AnnouncementData;
use App\Models\Announcement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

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

    public function save(?int $id, AnnouncementData $data, ?AnnouncementData $original = null): bool
    {
        if ($id === null) {
            return Announcement::query()->create(['title' => $data->title, 'body' => $data->body])->exists;
        }

        return DB::transaction(function () use ($id, $data, $original): bool {
            $notice = Announcement::query()->lockForUpdate()->find($id);
            if ($notice === null) {
                return false;
            }

            if ($original !== null) {
                $data = $data->mergeChanges($original, new AnnouncementData($notice->title, $notice->body));
            }

            return $notice->update(['title' => $data->title, 'body' => $data->body]);
        });
    }

    public function delete(int $id): bool
    {
        return Announcement::query()->whereKey($id)->delete() > 0;
    }
}
