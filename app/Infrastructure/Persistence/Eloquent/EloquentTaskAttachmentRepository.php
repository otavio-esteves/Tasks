<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Tasks\Contracts\TaskAttachmentRepository;
use App\Domain\Tasks\Exceptions\TaskNotFound;
use App\Models\Task;
use App\Models\TaskAttachment;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EloquentTaskAttachmentRepository implements TaskAttachmentRepository
{
    public function createBatch(Task $task, int $userId, array $uploads): array
    {
        $disk = Storage::disk('local');
        $paths = [];

        try {
            return DB::transaction(function () use ($task, $userId, $uploads, $disk, &$paths): array {
                $task = Task::query()->forTeam($task->team_id)->lockForUpdate()->find($task->id)
                    ?? throw new TaskNotFound;
                $attachments = [];

                foreach ($uploads as $upload) {
                    $path = $disk->putFile("task-attachments/{$task->id}", new File($upload->sourcePath));
                    if ($path === false) {
                        throw new RuntimeException('Não foi possível gravar o anexo.');
                    }

                    $paths[] = $path;
                    $attachments[] = $task->attachments()->create([
                        'user_id' => $userId,
                        'path' => $path,
                        'original_name' => $upload->originalName,
                        'mime_type' => $upload->mimeType,
                        'size' => $upload->size,
                    ]);
                }

                return $attachments;
            });
        } catch (Throwable $exception) {
            if (! $disk->delete($paths)) {
                report(new RuntimeException('Não foi possível limpar todos os anexos do envio interrompido.'));
            }

            throw $exception;
        }
    }

    public function findForTask(int $taskId, int $attachmentId): ?TaskAttachment
    {
        return TaskAttachment::query()
            ->where('task_id', $taskId)
            ->whereKey($attachmentId)
            ->first();
    }

    public function delete(TaskAttachment $attachment): void
    {
        $attachment->delete();

        if (! Storage::disk('local')->delete($attachment->path)) {
            report(new RuntimeException('Não foi possível remover o arquivo do anexo excluído.'));
        }
    }
}
