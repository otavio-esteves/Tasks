<?php

namespace Tests\Feature\Database;

use App\Application\Tasks\ChangeTaskStatus;
use App\Domain\Tasks\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseeding_preserves_edited_renamed_and_deleted_tasks_and_history(): void
    {
        $this->seed();
        $user = User::where('email', 'test@example.com')->sole();
        $task = Task::where('title', 'Planejamento anual')->sole();
        app(ChangeTaskStatus::class)->handle($task->team_id, $user->id, $task->id, TaskStatus::Completed);
        $task->update(['title' => 'Planejamento revisto', 'observation' => 'Texto da equipe']);
        $deleted = Task::where('title', 'Revisão anual')->sole();
        $deleted->delete();

        $this->seed(DevelopmentAccountSeeder::class);
        $this->seed();

        $this->assertSame(56, Task::withTrashed()->count());
        $this->assertSoftDeleted($deleted);
        $this->assertSame(TaskStatus::Completed, $task->refresh()->status);
        $this->assertSame('Texto da equipe', $task->observation);
        $this->assertSame('Planejamento revisto', $task->title);
        $this->assertSame('completed', $task->histories()->sole()->metadata['status']['to']);
    }

    public function test_existing_task_with_matching_title_is_never_overwritten(): void
    {
        $this->seed(DevelopmentAccountSeeder::class);
        $team = Team::where('name', 'Operações')->sole();
        $task = Task::factory()->forTeam($team)->create(['title' => 'Planejamento anual', 'observation' => 'Registro próprio']);
        $this->seed();
        $this->assertSame('Registro próprio', $task->refresh()->observation);
        $this->assertNull($task->demo_key);
        $this->assertSame(1, Task::where('title', 'Planejamento anual')->count());
    }

    public function test_it_provisions_the_documented_development_account_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $team = Team::query()->where('name', 'Operações')->firstOrFail();
        $user = User::query()->where('email', 'test@example.com')->firstOrFail();

        $this->assertSame(1, User::query()->where('email', 'test@example.com')->count());
        $this->assertSame($team->id, $user->team_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('password', $user->password));

        $demoTasks = Task::query()
            ->where('team_id', $team->id)
            ->where('observation', 'Tarefa de demonstração para os indicadores.')
            ->get();

        $this->assertCount(56, $demoTasks);
        $this->assertTrue($demoTasks->every(
            fn (Task $task): bool => $task->start_date !== null
                && $task->due_date !== null
                && $task->due_date->greaterThanOrEqualTo($task->start_date),
        ));
    }
}
