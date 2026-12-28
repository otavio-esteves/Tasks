<?php

namespace Tests\Feature\Tasks;

use App\Application\Categories\Data\CreateCategoryData;
use App\Application\Categories\SaveCategory;
use App\Livewire\Admin\CategoryManager;
use App\Livewire\Team\TaskManager;
use App\Models\Category;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DefaultCategoryChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_populates_checklists_on_existing_categories(): void
    {
        $team = Team::factory()->create();
        $inexigibilidade = Category::factory()->for($team)->create(['slug' => 'inexigibilidade']);
        $dispensa = Category::factory()->for($team)->create(['slug' => 'dispensa-de-licitacao']);
        $registro = Category::factory()->for($team)->create(['slug' => 'registro-de-precos']);
        $other = Category::factory()->for($team)->create();

        $migration = require database_path('migrations/2026_12_23_000002_add_default_checklists_to_categories.php');
        $migration->down();
        $migration->up();

        $this->assertCount(24, $inexigibilidade->refresh()->default_checklist);
        $this->assertSame('DFD', $inexigibilidade->default_checklist[0]);
        $this->assertSame('Certidão de publicação do empenho', $inexigibilidade->default_checklist[23]);

        $this->assertCount(31, $dispensa->refresh()->default_checklist);
        $this->assertSame('Documento de Formalização de Demanda (DFD)', $dispensa->default_checklist[0]);
        $this->assertSame('Despacho de encaminhamento ao Controle Interno', $dispensa->default_checklist[30]);

        $this->assertCount(40, $registro->refresh()->default_checklist);
        $this->assertSame('DFD individualizado por secretaria ou unidade', $registro->default_checklist[0]);
        $this->assertSame('Despacho de encaminhamento ao Controle Interno', $registro->default_checklist[39]);

        $this->assertNull($other->refresh()->default_checklist);
    }

    public function test_new_categories_receive_the_same_defaults_as_existing_categories(): void
    {
        $team = Team::factory()->create();
        $save = app(SaveCategory::class);
        foreach (['Inexigibilidade' => 24, 'Dispensa de licitação' => 31, 'Registro de preços' => 40] as $name => $count) {
            $category = $save->handle(null, new CreateCategoryData($name, $team->id, null));
            $this->assertCount($count, $category->default_checklist);
        }

        $other = $save->handle(null, new CreateCategoryData('Outros', $team->id, null));
        $this->assertNull($other->default_checklist);
    }

    public function test_upgrade_fills_missing_defaults_without_overwriting_custom_or_deleted_categories(): void
    {
        $missing = Category::factory()->create(['slug' => 'inexigibilidade']);
        $custom = Category::factory()->create(['slug' => 'registro-de-precos', 'default_checklist' => ['Etapa própria']]);
        $deleted = Category::factory()->create(['slug' => 'dispensa-de-licitacao']);
        $deleted->delete();

        $migration = require database_path('migrations/2026_12_24_000000_fill_missing_category_checklists.php');
        $migration->up();

        $this->assertCount(24, $missing->refresh()->default_checklist);
        $this->assertSame(['Etapa própria'], $custom->refresh()->default_checklist);
        $this->assertNull($deleted->refresh()->default_checklist);
    }

    public function test_open_task_panel_reads_the_latest_checklist_when_a_category_is_selected(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create(['default_checklist' => ['Etapa antiga']]);
        $panel = Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team]);

        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id)
            ->set('form.defaultChecklist', 'Etapa atual')->call('store')->assertHasNoErrors();
        $this->actingAs($user);
        $panel->set('form.title', 'Nova vistoria')->set('form.categoryId', $category->id)
            ->assertSet('form.checklistItems.0.label', 'Etapa atual')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(['Etapa atual'], $category->tasks()->sole()->checklistItems()->pluck('label')->all());
    }

    public function test_task_creation_prefills_and_allows_customizing_the_selected_category_checklist(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $firstCategory = Category::factory()->for($team)->create(['default_checklist' => ['Etapa anterior']]);
        $category = Category::factory()->for($team)->create(['default_checklist' => ['DFD', 'ETP', 'Matriz de riscos']]);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->set('form.title', 'Nova contratação')
            ->set('form.categoryId', $firstCategory->id)
            ->assertSet('form.checklistItems.0.label', 'Etapa anterior')
            ->set('form.newChecklistItem', 'Etapa complementar')
            ->call('addChecklistItem')
            ->set('form.categoryId', $category->id)
            ->assertSet('form.checklistItems.0.label', 'DFD')
            ->assertSet('form.checklistItems.0.is_completed', false)
            ->assertSet('form.checklistItems.3.label', 'Etapa complementar')
            ->call('toggleChecklistItem', 0)
            ->call('removeChecklistItem', 1)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('task-saved');

        $items = Task::query()->where('category_id', $category->id)->sole()->checklistItems;
        $this->assertSame(['DFD', 'Matriz de riscos', 'Etapa complementar'], $items->pluck('label')->all());
        $this->assertSame([true, false, false], $items->pluck('is_completed')->all());
    }

    public function test_reordering_the_category_only_changes_the_template_for_future_tasks(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create(['default_checklist' => ['A', 'B', 'C']]);
        $panel = Livewire::actingAs($user)->test(TaskManager::class, ['team' => $team])
            ->set('form.title', 'Primeira tarefa')->set('form.categoryId', $category->id)
            ->call('moveChecklistItem', 2, 0)->assertReturned(true)
            ->call('save')->assertHasNoErrors();

        $task = $category->tasks()->sole();
        $this->assertSame(['C', 'A', 'B'], $task->checklistItems()->pluck('label')->all());
        $panel->call('edit', $task->id)->call('toggleChecklistItem', 0)
            ->call('moveChecklistItem', 1, 2)->assertReturned(true)->call('closeModal');
        $this->assertSame(['A', 'B', 'C'], $category->refresh()->default_checklist);

        Livewire::actingAs(User::factory()->admin()->create())->test(CategoryManager::class)
            ->call('edit', $category->id)->set('form.defaultChecklist', "B\nA\nC")
            ->call('store')->assertHasNoErrors();
        $this->actingAs($user);
        $panel->call('edit', $task->id)->assertSet('form.checklistItems.0.label', 'C')
            ->assertSet('form.checklistItems.0.is_completed', true)
            ->call('closeModal')->set('form.title', 'Segunda tarefa')->set('form.categoryId', $category->id)
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['C', 'B', 'A'], $task->checklistItems()->pluck('label')->all());
        $this->assertSame(['B', 'A', 'C'], $category->tasks()->where('title', 'Segunda tarefa')->sole()->checklistItems()->pluck('label')->all());
    }

    public function test_editing_a_task_keeps_its_existing_checklist(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $category = Category::factory()->for($team)->create(['default_checklist' => ['DFD']]);
        $item = TaskChecklist::factory()->for($task)->create(['is_completed' => true]);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->call('edit', $task->id)
            ->set('form.categoryId', $category->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('task-saved');

        $this->assertSame([$item->id], $task->checklistItems()->pluck('id')->all());
        $this->assertTrue($item->refresh()->is_completed);
    }

    public function test_a_category_from_another_team_cannot_prefill_or_create_a_task(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create();
        $otherCategory = Category::factory()->create(['default_checklist' => ['Etapa de outra equipe']]);

        Livewire::actingAs($user)
            ->test(TaskManager::class, ['team' => $team])
            ->set('form.title', 'Tarefa fora da equipe')
            ->set('form.categoryId', $otherCategory->id)
            ->assertSet('form.checklistItems', [])
            ->call('save')
            ->assertNotDispatched('task-saved');

        $this->assertDatabaseCount('tasks', 0);
    }
}
