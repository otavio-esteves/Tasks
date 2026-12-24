<?php

namespace App\Application\Tasks\Contracts;

use App\Application\Tasks\Data\CreateTaskAttachmentData;
use App\Models\Task;
use App\Models\TaskAttachment;

interface TaskAttachmentRepository
{
    /**
     * @param  list<CreateTaskAttachmentData>  $uploads
     * @return list<TaskAttachment>
     */
    public function createBatch(Task $task, int $userId, array $uploads): array;

    public function findForTask(int $taskId, int $attachmentId): ?TaskAttachment;

    public function delete(TaskAttachment $attachment): void;
}
