<?php

namespace App\Application\Tasks;

use App\Application\Tasks\Contracts\TaskAttachmentRepository;
use App\Application\Tasks\Data\CreateTaskAttachmentData;
use App\Models\TaskAttachment;

class StoreTaskAttachments
{
    public function __construct(
        private readonly GetTask $getTask,
        private readonly TaskAttachmentRepository $attachments,
    ) {}

    /**
     * @param  list<CreateTaskAttachmentData>  $uploads
     * @return list<TaskAttachment>
     */
    public function handle(int $teamId, int $userId, int $taskId, array $uploads): array
    {
        $task = $this->getTask->handle($teamId, $taskId);

        return $this->attachments->createBatch($task, $userId, $uploads);
    }
}
