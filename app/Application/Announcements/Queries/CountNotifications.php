<?php

namespace App\Application\Announcements\Queries;

use App\Application\Announcements\Contracts\AnnouncementRepository;
use App\Application\Tasks\Contracts\TaskRepository;
use App\Models\User;

final readonly class CountNotifications
{
    public function __construct(
        private AnnouncementRepository $announcements,
        private TaskRepository $tasks,
    ) {}

    public function handle(User $user, bool $primaryTeamOnly): int
    {
        return $this->announcements->count() + $this->tasks->countOverdueForUser($user, $primaryTeamOnly);
    }
}
