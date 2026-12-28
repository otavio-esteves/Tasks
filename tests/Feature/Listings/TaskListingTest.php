<?php

namespace Tests\Feature\Listings;

use App\Application\Tasks\Queries\ListTasks;
use App\Domain\Tasks\TaskStatus;
use App\Livewire\Team\TaskManager;
use App\Models\Category;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class TaskListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_the_last_task_on_the_page_returns_to_the_last_available_page(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create();
        $tasks = Task::factory()->forCategory($category)->count(16)->create();

        Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->call('nextPage')->assertViewHas('tasks', fn ($list) => $list->count() === 1)
            ->call('delete', $tasks->first()->id)->assertSet('paginators.page', 1)
            ->assertViewHas('tasks', fn ($list) => $list->count() === 15 && $list->currentPage() === 1)
            ->assertDontSee('Nenhuma tarefa encontrada.');
    }

    public function test_status_change_rechecks_the_filtered_page_and_handles_an_empty_list(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create();
        $tasks = Task::factory()->forCategory($category)->withStatus(TaskStatus::Pending)->count(16)->create();

        $panel = Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->call('applyQuickFilter', 'pending')->call('nextPage')
            ->call('cycleStatus', $tasks->first()->id)->assertSet('paginators.page', 1)
            ->assertSet('quickFilter', 'pending')->assertViewHas('tasks', fn ($list) => $list->count() === 15);

        $panel->set('search', $tasks->last()->code)->call('delete', $tasks->last()->id)
            ->assertSet('paginators.page', 1)->assertViewHas('tasks', fn ($list) => $list->total() === 0);
    }

    public function test_assignee_picker_pages_searches_and_keeps_selected_members_in_scope(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        User::factory()->forTeam($team)->count(22)->create(['name' => 'Ana']);
        $member = User::factory()->forTeam($team)->create(['name' => 'Zuleica']);
        User::factory()->create(['name' => 'Zuleica de outra equipe']);

        Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->assertViewHas('assigneeOptions', null)
            ->call('openAssigneePicker', 'filter')
            ->assertViewHas('assigneeOptions', fn ($items) => $items->count() === 20 && $items->total() === 24)
            ->assertDontSee('Zuleica')
            ->call('nextPage', 'assigneesPage')->assertSee('Zuleica')
            ->set('assigneeSearch', 'zuleica')
            ->assertSet('paginators.assigneesPage', 1)
            ->assertDontSee('Zuleica de outra equipe')
            ->call('selectAssignee', $member->id)
            ->assertSet('filterAssigneeId', (string) $member->id)
            ->assertSee('Zuleica')
            ->call('openCreate')->call('openAssigneePicker', 'editor')
            ->call('toggleAssignee', $member->id)
            ->set('assigneeSearch', 'Ana')->assertSee('Zuleica')
            ->assertSet('form.assigneeIds', [$member->id]);
    }

    public function test_empty_search_can_be_cleared_and_overdue_labels_respect_status_and_due_date(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create();
        Task::factory()->forCategory($category)->create(['due_date' => today()->subDay(), 'status' => TaskStatus::Pending]);
        Task::factory()->forCategory($category)->create(['due_date' => today(), 'status' => TaskStatus::Pending]);
        Task::factory()->forCategory($category)->create(['due_date' => today()->subDay(), 'status' => TaskStatus::Completed]);

        $panel = Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->set('search', 'inexistente')->assertSee('Mostrar todas as tarefas')
            ->call('clearFilters')->assertSet('search', '')
            ->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 3);
        $this->assertSame(2, substr_count($panel->html(), '>Vencida</span>'));
    }

    public function test_indicator_dates_only_filter_the_time_series(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create();
        foreach (['2025-01-10', '2025-02-10'] as $date) {
            Task::factory()->forCategory($category)->create(['start_date' => $date, 'due_date' => null]);
        }

        Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->call('selectPanel', 'indicators')->set('indicatorStartDate', '2025-01-01')->set('indicatorEndDate', '2025-01-31')
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 2)
            ->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 2)
            ->assertViewHas('monthlyTasks', fn ($periods) => array_column($periods, 'value') === [1])
            ->assertSee('Período dos gráficos')->assertSee('independentemente do período dos gráficos.');
    }

    public function test_member_options_load_only_for_the_active_panel_or_task_editor(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $member = User::factory()->forTeam($team)->create(['name' => 'Responsável da equipe']);
        Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->call('selectPanel', 'announcements')->assertDontSee($member->name)
            ->assertViewHas('users', fn ($users) => $users->isEmpty())
            ->call('selectPanel', 'my-work')->assertDontSee($member->name)
            ->call('openCreate')->assertDontSee($member->name)
            ->call('openAssigneePicker', 'editor')->assertSee($member->name)
            ->call('closeModal')->assertDontSee($member->name)
            ->call('selectPanel', 'reports')->assertDontSee($member->name)
            ->call('openAssigneePicker', 'report')->assertSee($member->name)
            ->call('selectPanel', 'documents')->assertDontSee($member->name);
    }

    public function test_task_listing_is_paginated_and_filtered_by_search(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->create(['team_id' => $team->id]);

        Task::factory()->forTeam($team)->count(12)->create([
            'category_id' => $category->id,
            'title' => 'Tarefa comum',
            'status' => TaskStatus::Pending,
        ]);

        Task::factory()->forTeam($team)->count(3)->create([
            'category_id' => $category->id,
            'title' => 'Reparo urgente',
            'is_urgent' => true,
            'status' => TaskStatus::Pending,
        ]);

        $listing = app(ListTasks::class)->handle($team->id, 'reparo', [], 5);

        $this->assertSame(3, $listing->summary['total']);
        $this->assertSame(3, $listing->summary['urgent']);
        $this->assertSame(3, $listing->tasks->total());
        $this->assertCount(3, $listing->tasks->items());
    }

    public function test_task_listing_searches_task_observations(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $matchingTask = Task::factory()->forCategory($category)->create([
            'team_id' => $team->id,
            'title' => 'Inspeção de rotina',
            'observation' => 'Aguarda vistoria do fornecedor.',
        ]);
        Task::factory()->forCategory($category)->create([
            'team_id' => $team->id,
            'title' => 'Tarefa sem correspondência',
            'observation' => 'Sem detalhes adicionais.',
        ]);

        $listing = app(ListTasks::class)->handle($team->id, 'fornecedor', [], 10);

        $this->assertSame([$matchingTask->id], $listing->tasks->pluck('id')->all());
    }

    public function test_task_listing_summary_counts_completed_records(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->create(['team_id' => $team->id]);

        Task::factory()->forTeam($team)->count(2)->create([
            'category_id' => $category->id,
            'status' => TaskStatus::Completed,
        ]);

        Task::factory()->forTeam($team)->count(4)->create([
            'category_id' => $category->id,
            'status' => TaskStatus::Pending,
        ]);

        $listing = app(ListTasks::class)->handle($team->id, '', [], 3);

        $this->assertSame(6, $listing->summary['total']);
        $this->assertSame(2, $listing->summary['completed']);
        $this->assertCount(3, $listing->tasks->items());
        $this->assertSame(2, $listing->tasks->lastPage());
    }

    public function test_task_listing_respects_team_scope(): void
    {
        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $category = Category::factory()->create(['team_id' => $team->id]);
        $otherCategory = Category::factory()->create(['team_id' => $otherTeam->id]);

        Task::factory()->forTeam($team)->count(2)->create([
            'category_id' => $category->id,
            'title' => 'tarefas da equipe correta',
            'status' => TaskStatus::Pending,
            'is_urgent' => false,
        ]);

        Task::factory()->forTeam($otherTeam)->count(4)->create([
            'category_id' => $otherCategory->id,
            'title' => 'Tarefa de outra equipe',
            'is_urgent' => true,
            'status' => TaskStatus::Completed,
        ]);

        $listing = app(ListTasks::class)->handle($team->id, '', [], 10);

        $this->assertSame(2, $listing->summary['total']);
        $this->assertSame(0, $listing->summary['urgent']);
        $this->assertSame(0, $listing->summary['completed']);
        $this->assertSame(2, $listing->tasks->total());
    }

    public function test_task_listing_can_filter_by_category_status_and_urgency(): void
    {
        $team = Team::factory()->create();
        $lighting = Category::factory()->create([
            'team_id' => $team->id,
            'name' => 'Iluminacao',
        ]);
        $cleaning = Category::factory()->create([
            'team_id' => $team->id,
            'name' => 'Limpeza',
        ]);

        Task::factory()->forTeam($team)->create([
            'category_id' => $lighting->id,
            'title' => 'Troca de lampada',
            'status' => TaskStatus::Pending,
            'is_urgent' => true,
        ]);

        Task::factory()->forTeam($team)->create([
            'category_id' => $lighting->id,
            'title' => 'Poste concluido',
            'status' => TaskStatus::Completed,
            'is_urgent' => true,
        ]);

        Task::factory()->forTeam($team)->create([
            'category_id' => $cleaning->id,
            'title' => 'Varricao comum',
            'status' => TaskStatus::Completed,
            'is_urgent' => false,
        ]);

        $listing = app(ListTasks::class)->handle($team->id, '', [
            'category_id' => $lighting->id,
            'status' => TaskStatus::Completed->value,
            'urgent' => true,
        ], 10);

        $this->assertSame(1, $listing->summary['total']);
        $this->assertSame(0, $listing->summary['urgent']);
        $this->assertSame(1, $listing->summary['completed']);
        $this->assertSame('Poste concluido', $listing->tasks->items()[0]->title);
    }

    public function test_task_listing_and_summary_can_be_filtered_by_assignee(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $firstUser = User::factory()->forTeam($team)->create();
        $secondUser = User::factory()->forTeam($team)->create();
        $firstTask = Task::factory()->forTeam($team)->create(['category_id' => $category->id]);
        $secondTask = Task::factory()->forTeam($team)->create(['category_id' => $category->id]);
        $firstTask->assignees()->attach($firstUser);
        $secondTask->assignees()->attach($secondUser);

        $listing = app(ListTasks::class)->handle($team->id, '', ['assignee_id' => $firstUser->id], 10);

        $this->assertSame(1, $listing->summary['total']);
        $this->assertSame([$firstTask->id], $listing->tasks->pluck('id')->all());
    }

    public function test_task_top_summary_cards_work_as_quick_filters(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->create(['team_id' => $team->id]);
        $user = User::factory()->create(['team_id' => $team->id]);

        Task::factory()->forTeam($team)->create([
            'category_id' => $category->id,
            'title' => 'Tarefa urgente',
            'status' => TaskStatus::Pending,
            'is_urgent' => true,
        ]);

        Task::factory()->forTeam($team)->create([
            'category_id' => $category->id,
            'title' => 'Tarefa concluida',
            'status' => TaskStatus::Completed,
            'is_urgent' => false,
        ]);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->assertSet('quickFilter', 'total')
            ->assertSee('Tarefa urgente')
            ->assertSee('Tarefa concluida')
            ->set('filterStatus', TaskStatus::Pending->value)
            ->assertSet('quickFilter', '')
            ->call('clearFilters')
            ->assertSet('quickFilter', 'total')
            ->call('applyQuickFilter', 'urgent')
            ->assertSet('quickFilter', 'urgent')
            ->assertSee('Tarefa urgente')
            ->assertDontSee('Tarefa concluida')
            ->call('applyQuickFilter', 'completed')
            ->assertSet('quickFilter', 'completed')
            ->assertSee('Tarefa concluida')
            ->assertDontSee('Tarefa urgente')
            ->call('applyQuickFilter', 'total')
            ->assertSet('quickFilter', 'total')
            ->assertSee('Tarefa urgente')
            ->assertSee('Tarefa concluida');
    }

    public function test_pending_quick_filter_only_lists_pending_tasks(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();

        $pending = Task::factory()->forCategory($category)->create([
            'team_id' => $team->id,
            'status' => TaskStatus::Pending,
        ]);
        Task::factory()->forCategory($category)->create([
            'team_id' => $team->id,
            'status' => TaskStatus::InProgress,
        ]);

        $listing = app(ListTasks::class)->handle($team->id, '', ['quick_filter' => 'pending'], 10);

        $this->assertSame([$pending->id], $listing->tasks->pluck('id')->all());
    }

    public function test_the_filter_panel_accepts_multiple_statuses_and_keeps_quick_filters_independent(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $user = User::factory()->forTeam($team)->create();

        Task::factory()->forCategory($category)->create(['title' => 'Reparar fachada', 'status' => TaskStatus::Pending]);
        Task::factory()->forCategory($category)->create(['title' => 'Conferir luminárias', 'status' => TaskStatus::InProgress]);
        Task::factory()->forCategory($category)->create(['title' => 'Revisar inventário', 'status' => TaskStatus::Completed]);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->assertSeeHtml('id="task-status-filter"')
            ->call('toggleFilterStatus', TaskStatus::Pending->value)
            ->call('toggleFilterStatus', TaskStatus::Completed->value)
            ->assertSet('filterStatuses', [TaskStatus::Pending->value, TaskStatus::Completed->value])
            ->assertSee('Pendente, Concluído')
            ->assertSet('quickFilter', '')
            ->assertSee('Reparar fachada')
            ->assertSee('Revisar inventário')
            ->assertDontSee('Conferir luminárias')
            ->call('applyQuickFilter', 'pending')
            ->assertSet('filterStatuses', [TaskStatus::Pending->value, TaskStatus::Completed->value])
            ->assertSet('quickFilter', 'pending')
            ->assertSee('Reparar fachada')
            ->assertDontSee('Revisar inventário')
            ->call('toggleFilterStatus', TaskStatus::Pending->value)
            ->assertSet('quickFilter', '')
            ->assertSet('filterStatuses', [TaskStatus::Completed->value])
            ->assertSee('Revisar inventário')
            ->assertDontSee('Reparar fachada')
            ->call('applyQuickFilter', 'total')
            ->assertSet('filterStatuses', [])
            ->assertSee('Reparar fachada')
            ->assertSee('Conferir luminárias')
            ->assertSee('Revisar inventário');
    }

    public function test_opening_indicators_resets_the_task_filters_to_their_defaults(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $user = User::factory()->forTeam($team)->create();

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->set('search', 'Praça')
            ->set('filterCategoryId', (string) $category->id)
            ->set('filterAssigneeId', (string) $user->id)
            ->set('filterStatus', TaskStatus::Completed->value)
            ->set('filterUrgent', '1')
            ->call('applyQuickFilter', 'urgent')
            ->call('openIndicators')
            ->assertSet('search', '')
            ->assertSet('filterCategoryId', '')
            ->assertSet('filterAssigneeId', '')
            ->assertSet('filterStatus', '')
            ->assertSet('filterUrgent', '')
            ->assertSet('quickFilter', 'total');
    }

    public function test_task_listing_uses_one_aggregate_for_summary_and_pagination(): void
    {
        $team = Team::factory()->create();
        Task::factory()->forTeam($team)->count(3)->create();
        DB::enableQueryLog();
        $listing = app(ListTasks::class)->handle($team->id, perPage: 2, includePeriods: false);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $aggregates = array_filter($queries, fn ($query) => str_contains($query['query'], 'COUNT(*) AS total'));
        $this->assertCount(1, $aggregates);
        $this->assertSame(3, $listing->tasks->total());
        $this->assertSame(3, $listing->summary['total']);
        $this->assertCount(2, $listing->tasks);
    }

    public function test_urgent_summary_matches_the_quick_filter_for_single_and_multiple_statuses(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        foreach (TaskStatus::cases() as $status) {
            Task::factory()->forCategory($category)->withStatus($status)->urgent()->create();
        }

        foreach ([['completed'], ['pending', 'completed'], ['pending', 'in_progress', 'completed']] as $statuses) {
            $listing = app(ListTasks::class)->handle($team->id, '', ['statuses' => $statuses, 'quick_filter' => 'urgent']);
            $this->assertSame($listing->tasks->total(), $listing->summary['urgent']);
            $this->assertSame(count($statuses) - 1, $listing->summary['urgent']);
        }
    }

    public function test_indicators_show_the_active_multiple_statuses_after_panel_navigation(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        foreach (TaskStatus::cases() as $status) {
            Task::factory()->forTeam($team)->withStatus($status)->create();
        }

        Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->call('toggleFilterStatus', 'pending')->call('toggleFilterStatus', 'in_progress')
            ->call('selectPanel', 'indicators')
            ->assertSeeHtml('id="indicator-status-filter"')
            ->assertSee('Pendente, Em andamento')
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 2)
            ->call('toggleFilterStatus', 'pending')
            ->call('selectPanel', 'tasks')
            ->assertSet('filterStatuses', ['in_progress'])
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 1);
    }

    public function test_weekly_indicators_use_iso_mondays_across_locales_and_years(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        foreach (['2026-12-28', '2027-01-03', '2027-01-04'] as $date) {
            Task::factory()->forCategory($category)->create(['start_date' => $date, 'due_date' => null]);
        }

        foreach (['pt_BR', 'en'] as $locale) {
            app()->setLocale($locale);
            $periods = app(ListTasks::class)->handle($team->id, '', [
                'indicator_start_date' => '2026-12-28', 'indicator_end_date' => '2027-01-04', 'indicator_grouping' => 'weekly',
            ])->monthlyTasks;

            $this->assertSame(['2026-12-28', '2027-01-04'], array_column($periods, 'date'));
            $this->assertSame(['Sem. 53', 'Sem. 1'], array_column($periods, 'label'));
            $this->assertSame([2, 1], array_column($periods, 'value'));

            $start = CarbonImmutable::parse('2026-12-28');
            $filters = [
                'indicator_start_date' => $start->toDateString(),
                'indicator_end_date' => $start->addWeeks(366)->subDay()->toDateString(),
                'indicator_grouping' => 'weekly',
            ];
            $this->assertCount(366, app(ListTasks::class)->handle($team->id, '', $filters)->monthlyTasks);
            $filters['indicator_end_date'] = $start->addWeeks(366)->toDateString();
            try {
                app(ListTasks::class)->handle($team->id, '', $filters);
                $this->fail('O intervalo de 367 semanas deve ser recusado.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('366', $exception->getMessage());
            }
        }
    }

    public function test_task_listing_provides_monthly_counts_for_started_tasks(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $year = 2025;

        Task::factory()->forCategory($category)->count(2)->create(['start_date' => "{$year}-03-01"]);
        Task::factory()->forCategory($category)->create(['start_date' => "{$year}-11-01"]);
        Task::factory()->forCategory($category)->create(['start_date' => '2024-03-01']);

        $listing = app(ListTasks::class)->handle($team->id, filters: [
            'indicator_start_date' => "{$year}-01-01",
            'indicator_end_date' => "{$year}-12-31",
            'indicator_grouping' => 'monthly',
        ]);
        $counts = collect($listing->monthlyTasks)->pluck('value', 'label');

        $this->assertCount(12, $listing->monthlyTasks);
        $this->assertSame(2, $counts['mar/25']);
        $this->assertSame(1, $counts['nov/25']);

        $daily = app(ListTasks::class)->handle($team->id, filters: [
            'indicator_start_date' => "{$year}-03-01",
            'indicator_end_date' => "{$year}-03-03",
            'indicator_grouping' => 'daily',
        ]);

        $this->assertCount(3, $daily->monthlyTasks);
        $this->assertSame(2, $daily->monthlyTasks[0]['value']);
    }

    public function test_indicators_show_task_completion_from_the_checklist_and_status(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $user = User::factory()->forTeam($team)->create(['name' => 'Pessoa responsável']);
        $partial = Task::factory()->forCategory($category)->create(['status' => TaskStatus::InProgress]);
        $partial->assignees()->attach($user);
        $partial->checklistItems()->createMany([
            ['label' => 'Etapa concluída', 'is_completed' => true, 'sort_order' => 0],
            ['label' => 'Etapa por fazer', 'is_completed' => false, 'sort_order' => 1],
            ['label' => 'Última etapa', 'is_completed' => false, 'sort_order' => 2],
        ]);
        Task::factory()->forCategory($category)->create(['status' => TaskStatus::InProgress]);
        $completed = Task::factory()->forCategory($category)->create(['status' => TaskStatus::Completed]);
        $completed->checklistItems()->create(['label' => 'Etapa sem marcação', 'is_completed' => false, 'sort_order' => 0]);

        Livewire::actingAs($user)
            ->withQueryParams(['view' => 'indicators'])
            ->test(TaskManager::class, ['team' => $team])
            ->assertSeeInOrder(['Distribuição de tarefas', 'Progresso por tarefa', 'Andamento e conclusão'])
            ->assertSee('Pessoa responsável')
            ->assertSeeHtml('aria-valuenow="0"')
            ->assertSeeHtml('aria-valuenow="33"')
            ->assertSeeHtml('aria-valuenow="100"')
            ->call('edit', $partial->id)
            ->call('toggleChecklistItem', 1)
            ->assertDontSeeHtml('aria-valuenow="33"')
            ->assertSeeHtml('aria-valuenow="67"');
    }

    public function test_indicator_progress_counts_current_status_and_uses_all_tasks_in_each_period_as_the_denominator(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $otherCategory = Category::factory()->for($team)->create();

        Task::factory()->forCategory($category)->create(['start_date' => '2025-03-01', 'status' => TaskStatus::InProgress]);
        Task::factory()->forCategory($category)->create(['start_date' => '2025-03-01', 'status' => TaskStatus::Pending]);
        Task::factory()->forCategory($category)->create(['start_date' => '2025-03-02', 'status' => TaskStatus::Completed]);
        Task::factory()->forCategory($category)->create(['start_date' => '2025-02-28', 'status' => TaskStatus::Completed]);
        Task::factory()->forCategory($category)->create(['start_date' => null, 'status' => TaskStatus::Completed]);
        Task::factory()->forCategory($otherCategory)->create(['start_date' => '2025-03-01', 'status' => TaskStatus::Completed]);
        Task::factory()->forCategory($category)->create(['start_date' => '2025-03-01', 'status' => TaskStatus::Completed])->delete();

        $filters = [
            'category_id' => $category->id,
            'indicator_start_date' => '2025-03-01',
            'indicator_end_date' => '2025-03-03',
        ];

        $monthly = app(ListTasks::class)->handle($team->id, filters: $filters);
        $this->assertCount(1, $monthly->monthlyTasks);
        $this->assertSame(3, $monthly->monthlyTasks[0]['value']);
        $this->assertSame(1, $monthly->monthlyTasks[0]['in_progress']);
        $this->assertSame(33.3, $monthly->monthlyTasks[0]['completion_percentage']);

        $daily = app(ListTasks::class)->handle($team->id, filters: [...$filters, 'indicator_grouping' => 'daily']);
        $this->assertSame([1, 0, 0], array_column($daily->monthlyTasks, 'in_progress'));
        $this->assertSame([0.0, 100.0, null], array_column($daily->monthlyTasks, 'completion_percentage'));

        Livewire::actingAs(User::factory()->forTeam($team)->create())
            ->test(TaskManager::class, ['team' => $team])
            ->call('selectPanel', 'indicators')
            ->set('indicatorStartDate', '2025-03-01')
            ->set('indicatorEndDate', '2025-03-03')
            ->set('filterCategoryId', (string) $category->id)
            ->assertSee('Andamento e conclusão')
            ->assertSeeHtml('x-if="showData"')
            ->assertSee('33.3', false);
    }

    public function test_indicator_period_accepts_366_daily_points_and_rejects_larger_ranges(): void
    {
        $team = Team::factory()->create();

        $listing = app(ListTasks::class)->handle($team->id, filters: [
            'indicator_start_date' => '2024-01-01',
            'indicator_end_date' => '2024-12-31',
            'indicator_grouping' => 'daily',
        ]);

        $this->assertCount(366, $listing->monthlyTasks);

        $this->expectException(InvalidArgumentException::class);
        app(ListTasks::class)->handle($team->id, filters: [
            'indicator_start_date' => '2024-01-01',
            'indicator_end_date' => '2025-01-01',
            'indicator_grouping' => 'daily',
        ]);
    }

    public function test_indicator_period_rejects_invalid_dates_and_reverse_ranges(): void
    {
        $team = Team::factory()->create();

        foreach ([
            ['2024-02-30', '2024-03-01'],
            ['2024-03-02', '2024-03-01'],
        ] as [$start, $end]) {
            try {
                app(ListTasks::class)->handle($team->id, filters: [
                    'indicator_start_date' => $start,
                    'indicator_end_date' => $end,
                    'indicator_grouping' => 'daily',
                ]);
                $this->fail('O período inválido foi aceito.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_indicator_period_shows_validation_error_in_livewire(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->call('selectPanel', 'indicators')
            ->set('indicatorStartDate', '2024-01-01')
            ->set('indicatorEndDate', '2025-01-01')
            ->set('indicatorGrouping', 'daily')
            ->assertSee('O período dos indicadores deve ter no máximo 366 pontos');
    }

    public function test_changing_urgency_keeps_task_in_its_original_position(): void
    {
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        $user = User::factory()->forTeam($team)->create();
        $olderTask = Task::factory()->forCategory($category)->create([
            'team_id' => $team->id,
            'title' => 'Tarefa mais antiga',
            'status' => TaskStatus::Pending,
            'is_urgent' => false,
            'created_at' => now()->subHour(),
        ]);
        $newerTask = Task::factory()->forCategory($category)->create([
            'team_id' => $team->id,
            'title' => 'Tarefa mais recente',
            'status' => TaskStatus::Pending,
            'is_urgent' => false,
            'created_at' => now(),
        ]);

        $before = app(ListTasks::class)->handle($team->id, '', [], 10);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->call('toggleInlineUrgency', $olderTask->id)
            ->assertDispatched('task-inline-updated');

        $after = app(ListTasks::class)->handle($team->id, '', [], 10);

        $this->assertSame([$newerTask->id, $olderTask->id], $before->tasks->pluck('id')->all());
        $this->assertSame([$newerTask->id, $olderTask->id], $after->tasks->pluck('id')->all());
        $this->assertTrue($olderTask->refresh()->is_urgent);
    }
}
