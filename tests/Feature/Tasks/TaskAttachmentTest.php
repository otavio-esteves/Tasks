<?php

namespace Tests\Feature\Tasks;

use App\Livewire\Team\TaskManager;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class TaskAttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_user_can_upload_and_remove_a_task_attachment(): void
    {
        Storage::fake('local');

        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $task = Task::factory()->forTeam($team)->create();

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->call('edit', $task->id)
            ->set('pendingAttachments', [UploadedFile::fake()->create('relatorio.pdf', 120, 'application/pdf')])
            ->call('uploadAttachments')
            ->assertHasNoErrors()
            ->assertSet('form.attachments.0.name', 'relatorio.pdf');

        $attachment = TaskAttachment::query()->sole();

        $this->assertSame($task->id, $attachment->task_id);
        $this->assertSame($user->id, $attachment->user_id);
        Storage::disk('local')->assertExists($attachment->path);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->call('edit', $task->id)
            ->call('removeAttachment', $attachment->id)
            ->assertHasNoErrors()
            ->assertSet('form.attachments', []);

        $this->assertDatabaseMissing('task_attachments', ['id' => $attachment->id]);
        Storage::disk('local')->assertMissing($attachment->path);
    }

    public function test_team_user_cannot_attach_a_file_to_another_teams_task(): void
    {
        Storage::fake('local');

        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $otherTask = Task::factory()->forTeam($otherTeam)->create();

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->set('form.taskId', $otherTask->id)
            ->set('pendingAttachments', [UploadedFile::fake()->create('privado.pdf', 120, 'application/pdf')])
            ->call('uploadAttachments');

        $this->assertDatabaseCount('task_attachments', 0);
        Storage::disk('local')->assertDirectoryEmpty('task-attachments');
    }

    public function test_attachment_batch_accepts_thirty_mib_and_rejects_a_larger_total(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $files = array_map(fn ($id) => UploadedFile::fake()->create("arquivo-{$id}.pdf", 10240, 'application/pdf'), range(1, 3));

        $panel = Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])->call('edit', $task->id);
        $panel->set('pendingAttachments', [...$files, UploadedFile::fake()->create('extra.pdf', 1, 'application/pdf')])
            ->call('uploadAttachments')->assertHasErrors('pendingAttachments')->assertSee('30 MiB');
        $this->assertDatabaseCount('task_attachments', 0);

        $panel->set('pendingAttachments', $files)->call('uploadAttachments')->assertHasNoErrors();
        $this->assertDatabaseCount('task_attachments', 3);
    }

    public function test_interrupted_batch_leaves_neither_attachments_nor_files(): void
    {
        Storage::fake('local');
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $task = Task::factory()->forTeam($team)->create();

        TaskAttachment::creating(function (TaskAttachment $attachment): void {
            if ($attachment->original_name === 'segundo.pdf') {
                throw new RuntimeException('Simulated persistence failure.');
            }
        });

        Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->call('edit', $task->id)
            ->set('pendingAttachments', [
                UploadedFile::fake()->create('primeiro.pdf', 120, 'application/pdf'),
                UploadedFile::fake()->create('segundo.pdf', 120, 'application/pdf'),
            ])
            ->call('uploadAttachments')->assertSet('form.attachments', []);

        $this->assertDatabaseCount('task_attachments', 0);
        Storage::disk('local')->assertDirectoryEmpty("task-attachments/{$task->id}");
    }

    public function test_team_user_can_download_own_team_attachment_only(): void
    {
        Storage::fake('local');

        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $otherTask = Task::factory()->forTeam($otherTeam)->create();
        $attachment = TaskAttachment::query()->create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'path' => 'task-attachments/'.$task->id.'/manual.pdf',
            'original_name' => 'manual.pdf',
            'mime_type' => 'application/pdf',
            'size' => 12,
        ]);
        $otherAttachment = TaskAttachment::query()->create([
            'task_id' => $otherTask->id,
            'user_id' => $user->id,
            'path' => 'task-attachments/'.$otherTask->id.'/externo.pdf',
            'original_name' => 'externo.pdf',
            'mime_type' => 'application/pdf',
            'size' => 12,
        ]);
        Storage::disk('local')->put($attachment->path, 'arquivo');
        Storage::disk('local')->put($otherAttachment->path, 'arquivo');

        $this->actingAs($user)
            ->get(route('teams.tasks.attachments.download', [$team, $task, $attachment]))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('teams.tasks.attachments.download', [$otherTeam, $otherTask, $otherAttachment]))
            ->assertForbidden();
    }
}
