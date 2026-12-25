<?php

namespace Tests\Feature\Announcements;

use App\Application\System\Data\SystemAccessData;
use App\Application\System\UpdateSystemAccess;
use App\Domain\Tasks\TaskStatus;
use App\Livewire\AnnouncementBoard;
use App\Livewire\Team\TaskManager;
use App\Models\Announcement;
use App\Models\Category;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AnnouncementBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_administrators_merge_independent_changes_and_keep_a_conflicting_draft(): void
    {
        $notice = Announcement::create(['title' => 'Inicial', 'body' => 'Mensagem']);
        $first = Livewire::actingAs(User::factory()->admin()->create())->test(AnnouncementBoard::class)->call('edit', $notice->id);
        $second = Livewire::actingAs(User::factory()->admin()->create())->test(AnnouncementBoard::class)->call('edit', $notice->id);

        $first->set('title', 'Novo título')->call('save')->assertHasNoErrors();
        $second->set('body', 'Nova mensagem')->call('save')->assertHasNoErrors();
        $this->assertSame('Novo título', $notice->refresh()->title);
        $this->assertSame('Nova mensagem', $notice->body);

        $first->call('edit', $notice->id);
        $second->call('edit', $notice->id);
        $first->set('body', 'Primeira versão')->call('save')->assertHasNoErrors();
        $second->set('body', 'Segunda versão')->call('save')
            ->assertHasErrors('announcement')->assertSet('composing', true)->assertSet('body', 'Segunda versão');
        $this->assertSame('Primeira versão', $notice->refresh()->body);

        $first->call('delete', $notice->id);
        $second->call('save')->assertSee('Este aviso já foi excluído.')->assertSet('body', 'Segunda versão');
        $this->assertSoftDeleted($notice);
    }

    public function test_overdue_page_returns_to_the_last_valid_page_without_resetting_notices(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create();
        $tasks = Task::factory()->forCategory($category)->withStatus(TaskStatus::Pending)->count(11)
            ->create(['due_date' => today()->subDay()]);
        foreach (range(1, 11) as $index) {
            Announcement::create(['title' => "Comunicado {$index}", 'body' => 'Mensagem']);
        }

        $board = Livewire::actingAs($user)->test(AnnouncementBoard::class)
            ->call('gotoPage', 2, 'announcementsPage')->call('gotoPage', 2, 'overduePage')
            ->assertSee($tasks->first()->title);
        Livewire::test(TaskManager::class, ['team' => $team])->call('updateStatus', $tasks->first()->id, 'completed');
        $board->dispatch('task-status-updated')->assertSet('paginators.overduePage', 1)
            ->assertSet('paginators.announcementsPage', 2)->assertSee('10 tarefas')
            ->assertSee($tasks->last()->title)->assertDontSee('Nenhuma tarefa em atraso.');

        Task::query()->update(['due_date' => today()]);
        $board->call('$refresh')->assertSee('Nenhuma tarefa em atraso.')->assertSet('paginators.announcementsPage', 2);
    }

    public function test_overdue_alerts_follow_the_due_date_status_and_team_permissions(): void
    {
        $primary = Team::factory()->create();
        $additional = Team::factory()->create();
        $restricted = Team::factory()->create();
        $user = User::factory()->forTeam($primary)->create();
        $user->additionalTeams()->attach($additional);

        $category = Category::factory()->create(['team_id' => $primary->id]);
        $pending = Task::factory()->forCategory($category)->withStatus(TaskStatus::Pending);
        $today = $pending->create(['title' => 'Prazo de hoje', 'due_date' => today()]);
        $pending->create(['title' => 'Prazo de amanhã', 'due_date' => today()->addDay()]);
        $pending->create(['title' => 'Tarefa sem prazo', 'due_date' => null]);
        $pending->create(['title' => 'Tarefa concluída', 'due_date' => today()->subDay(), 'status' => TaskStatus::Completed]);
        $pending->create(['title' => 'Tarefa excluída', 'due_date' => today()->subDay()])->delete();
        $overdue = $pending->create(['title' => 'Atraso da equipe principal', 'due_date' => today()->subDay()]);
        $otherCategory = Category::factory()->create(['team_id' => $additional->id]);
        Task::factory()->forCategory($otherCategory)->create(['title' => 'Atraso da equipe adicional', 'due_date' => today()->subDay(), 'status' => TaskStatus::InProgress]);
        $restrictedCategory = Category::factory()->create(['team_id' => $restricted->id]);
        Task::factory()->forCategory($restrictedCategory)->withStatus(TaskStatus::Pending)
            ->create(['title' => 'Atraso da equipe restrita', 'due_date' => today()->subDay()]);

        $component = Livewire::actingAs($user)->test(AnnouncementBoard::class)
            ->assertSee('Atraso da equipe principal')
            ->assertSee('Atraso da equipe adicional')
            ->assertSee('Prazo vencido em')
            ->assertDontSee('Atraso da equipe restrita')
            ->assertDontSee('Prazo de hoje')
            ->assertDontSee('Prazo de amanhã')
            ->assertDontSee('Tarefa sem prazo')
            ->assertDontSee('Tarefa concluída')
            ->assertDontSee('Tarefa excluída');

        $this->travel(1)->day();
        $overdue->update(['due_date' => today()->addDay()]);

        $component->call('$refresh')
            ->assertSee($today->title)
            ->assertDontSee($overdue->title)
            ->assertDontSee('Prazo de amanhã');
    }

    public function test_administrator_can_publish_edit_and_delete_an_announcement(): void
    {
        $admin = User::factory()->admin()->create();

        $component = Livewire::actingAs($admin)->test(AnnouncementBoard::class)
            ->assertDontSeeHtml('aria-labelledby="announcement-form-title"')
            ->call('create')
            ->assertSeeHtml('aria-labelledby="announcement-form-title"')
            ->assertDontSeeHtml('wire:poll.60s.visible')
            ->call('save')
            ->assertHasErrors(['title' => 'required', 'body' => 'required'])
            ->assertSeeHtml('aria-labelledby="announcement-form-title"')
            ->set('title', 'Horário de atendimento')
            ->set('body', 'A equipe atende das 8h às 17h.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notification-count-changed')
            ->assertDontSeeHtml('aria-labelledby="announcement-form-title"')
            ->assertSeeHtml('wire:poll.60s.visible')
            ->assertSee('Aviso publicado.')
            ->assertSee('Horário de atendimento');

        $announcement = Announcement::query()->sole();

        $component->call('edit', $announcement->id)
            ->assertSee('Editar aviso')
            ->assertSet('title', 'Horário de atendimento')
            ->set('body', 'Rascunho')
            ->call('cancel')
            ->assertDontSeeHtml('aria-labelledby="announcement-form-title"')
            ->assertSet('body', '')
            ->assertSet('editingId', null)
            ->call('edit', $announcement->id)
            ->assertSet('body', 'A equipe atende das 8h às 17h.')
            ->set('body', 'O atendimento termina às 16h.')
            ->call('save')
            ->assertSee('O atendimento termina às 16h.')
            ->assertDontSee('A equipe atende das 8h às 17h.')
            ->call('delete', $announcement->id)
            ->assertDispatched('notification-count-changed')
            ->assertDontSee('Horário de atendimento');

        $this->assertSoftDeleted($announcement);
    }

    public function test_public_visitor_can_read_announcements_without_managing_them(): void
    {
        $team = Team::factory()->create();
        $visitor = User::factory()->forTeam($team)->create();
        $announcement = Announcement::query()->create(['title' => 'Comunicado geral', 'body' => 'Acesso de leitura.']);
        app(UpdateSystemAccess::class)->handle(new SystemAccessData(loginRequired: false, publicUserId: $visitor->id));

        $this->get(route('teams.tasks', ['team' => $team, 'view' => 'announcements']))
            ->assertOk()
            ->assertSee('data-testid="announcements-view-trigger"', false)
            ->assertDontSee('data-testid="my-work-create-task"', false);

        Livewire::actingAs($visitor)->test(AnnouncementBoard::class)
            ->assertSee('Comunicado geral')
            ->assertDontSee('Novo aviso')
            ->assertDontSeeHtml('aria-labelledby="announcement-form-title"')
            ->call('create')->assertForbidden();

        Livewire::test(AnnouncementBoard::class)->call('edit', $announcement->id)->assertForbidden();
        Livewire::test(AnnouncementBoard::class)->call('save')->assertForbidden();
        Livewire::test(AnnouncementBoard::class)->call('delete', $announcement->id)->assertForbidden();
    }

    public function test_sidebar_counts_notices_and_overdue_tasks_within_the_viewers_scope(): void
    {
        $primary = Team::factory()->create();
        $additional = Team::factory()->create();
        $restricted = Team::factory()->create();
        $user = User::factory()->forTeam($primary)->create();
        $user->additionalTeams()->attach($additional);

        $panel = Livewire::actingAs($user)->test(TaskManager::class, ['team' => $primary])
            ->assertDontSeeHtml('data-testid="notification-count"');
        $notice = Announcement::query()->create(['title' => 'Comunicado', 'body' => 'Texto']);
        Task::factory()->forTeam($primary)->withStatus(TaskStatus::Pending)->create(['due_date' => today()->subDay()]);
        Task::factory()->forTeam($additional)->withStatus(TaskStatus::InProgress)->create(['due_date' => today()->subDay()]);
        Task::factory()->forTeam($restricted)->withStatus(TaskStatus::Pending)->create(['due_date' => today()->subDay()]);
        Task::factory()->forTeam($primary)->withStatus(TaskStatus::Pending)->create(['due_date' => today()]);

        DB::enableQueryLog();
        $panel->dispatch('notification-count-changed')->assertSet('notificationCount', 3);
        $taskQueries = array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['query'], 'from "tasks"'));
        DB::disableQueryLog();
        $this->assertCount(1, $taskQueries);
        $panel->call('$refresh')->assertSee('3 notificações');
        $notice->delete();
        $panel->dispatch('notification-count-changed')->assertSet('notificationCount', 2);
        $panel->call('$refresh')->assertSee('2 notificações');
    }
}
