<?php

namespace Tests\Feature\Admin;

use App\Application\Teams\DeleteTeam;
use App\Livewire\Admin\CategoryManager;
use App\Livewire\Team\TaskManager;
use App\Models\Category;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_cannot_be_saved_if_the_team_is_deleted_after_validation(): void
    {
        $team = Team::factory()->create();
        $panel = Livewire::actingAs(User::factory()->admin()->create())->test(CategoryManager::class)
            ->call('create')->set('form.team_id', $team->id)->set('form.name', 'Categoria de teste');

        $deleted = false;
        DB::listen(function ($event) use ($team, &$deleted): void {
            if (! $deleted && str_contains($event->sql, 'count(*) as aggregate from "teams"')) {
                $deleted = true;
                app(DeleteTeam::class)->handle($team->id);
            }
        });

        $panel->call('store')->assertHasErrors('form.team_id')->assertSet('isModalOpen', true)
            ->assertSet('form.name', 'Categoria de teste');
        $this->assertSoftDeleted($team);
        $this->assertDatabaseMissing('categories', ['team_id' => $team->id]);
    }

    public function test_legacy_category_with_a_deleted_team_can_be_reassigned(): void
    {
        $category = Category::factory()->create();
        $category->team->delete();
        $destination = Team::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())->test(CategoryManager::class)
            ->assertSee('Equipe excluída')
            ->call('edit', $category->id)->set('form.team_id', $destination->id)->call('store')
            ->assertHasNoErrors()->assertSee($destination->name);
        $this->assertSame($destination->id, $category->refresh()->team_id);
    }

    public function test_admin_can_create_update_and_delete_category_through_livewire(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();
        $category = Category::factory()->create([
            'team_id' => $team->id,
            'name' => 'Categoria Original',
            'slug' => 'categoria-original',
        ]);

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('create')
            ->set('form.name', 'Nova Categoria')
            ->set('form.team_id', $team->id)
            ->set('form.description', 'Descricao nova')
            ->call('store')
            ->assertHasNoErrors()
            ->assertSet('isModalOpen', false);

        $this->assertDatabaseHas('categories', [
            'name' => 'Nova Categoria',
            'slug' => 'nova-categoria',
            'team_id' => $team->id,
        ]);

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('edit', $category->id)
            ->set('form.name', 'Categoria Atualizada')
            ->set('form.team_id', $team->id)
            ->call('store')
            ->assertHasNoErrors()
            ->assertSet('isModalOpen', false);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Categoria Atualizada',
            'slug' => 'categoria-atualizada',
        ]);

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('delete', $category->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_admin_can_create_edit_and_clear_a_checklist_for_new_tasks(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();
        $member = User::factory()->forTeam($team)->create();
        $panel = Livewire::actingAs($admin)->test(CategoryManager::class);
        $panel->call('create')->assertSee('Checklist padrão')
            ->assertSeeHtml('aria-labelledby="category-modal-title"')
            ->assertSeeHtml('x-init="$el.showModal()"')
            ->assertSeeHtml('x-on:cancel.prevent')
            ->set('form.name', 'Vistorias')->set('form.team_id', $team->id)
            ->set('form.defaultChecklist', "  Fotografar  \r\n\r\n Conferir acesso \n  Emitir parecer ")
            ->call('store')->assertHasNoErrors();

        $category = Category::query()->where('team_id', $team->id)->sole();
        $this->assertSame(['Fotografar', 'Conferir acesso', 'Emitir parecer'], $category->default_checklist);

        $task = Task::factory()->forCategory($category)->create();
        $task->checklistItems()->create(['label' => 'Etapa anterior', 'sort_order' => 0, 'is_completed' => true]);
        $panel->call('edit', $category->id)
            ->assertSet('form.defaultChecklist', "Fotografar\nConferir acesso\nEmitir parecer")
            ->set('form.defaultChecklist', "Emitir parecer\nArquivar")
            ->call('store')->assertHasNoErrors();

        $this->assertSame(['Emitir parecer', 'Arquivar'], $category->refresh()->default_checklist);
        $this->assertSame(['Etapa anterior'], $task->checklistItems()->pluck('label')->all());
        Livewire::actingAs($member)->test(TaskManager::class, ['team' => $team])
            ->set('form.categoryId', $category->id)
            ->assertSet('form.checklistItems.0.label', 'Emitir parecer')
            ->assertSet('form.checklistItems.1.label', 'Arquivar');

        Livewire::actingAs($admin)->test(CategoryManager::class)
            ->call('edit', $category->id)->set('form.defaultChecklist', '')->call('store')->assertHasNoErrors();
        $this->assertSame([], $category->refresh()->default_checklist);
        Livewire::actingAs($member)->test(TaskManager::class, ['team' => $team])
            ->set('form.categoryId', $category->id)->assertSet('form.checklistItems', []);
    }

    public function test_concurrent_checklist_edits_preserve_the_first_save_and_the_second_draft(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['default_checklist' => ['Original']]);
        $first = Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id);
        $second = Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id);

        $first->set('form.defaultChecklist', 'Primeira edição')->call('store')->assertHasNoErrors();
        $second->set('form.defaultChecklist', 'Segunda edição')->call('store')
            ->assertHasErrors('form.defaultChecklist')->assertSee('Outra edição alterou o checklist')
            ->assertSet('form.defaultChecklist', 'Segunda edição')->assertSet('isModalOpen', true);
        $this->assertSame(['Primeira edição'], $category->refresh()->default_checklist);

        $second->set('form.defaultChecklist', 'Original')->set('form.description', 'Descrição independente')
            ->call('store')->assertHasNoErrors();
        $this->assertSame(['Primeira edição'], $category->refresh()->default_checklist);
        $this->assertSame('Descrição independente', $category->description);
    }

    public function test_independent_category_edits_are_merged_and_conflicting_names_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['name' => 'Original', 'description' => 'Antiga']);
        $first = Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id);
        $second = Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id);
        $third = Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id);

        $first->set('form.name', 'Nome atualizado')->set('form.description', 'Nova descrição')
            ->call('store')->assertHasNoErrors();
        $second->set('form.defaultChecklist', 'Modelo atualizado')->call('store')->assertHasNoErrors();
        $third->set('form.name', 'Outro nome')->call('store')->assertHasErrors('form.conflict')
            ->assertSet('form.name', 'Outro nome');

        $this->assertSame('Nome atualizado', $category->refresh()->name);
        $this->assertSame('nome-atualizado', $category->slug);
        $this->assertSame('Nova descrição', $category->description);
        $this->assertSame(['Modelo atualizado'], $category->default_checklist);
    }

    public function test_checklist_limits_reject_invalid_labels_without_changing_the_category(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['default_checklist' => ['Original']]);
        $panel = Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $category->id);

        $panel->set('form.defaultChecklist', "Válida\n".str_repeat('á', 256))->call('store')
            ->assertHasErrors('form.defaultChecklist')->assertSee('A etapa 2');
        $panel->set('form.defaultChecklist', str_repeat("Etapa\n", 101))->call('store')
            ->assertHasErrors('form.defaultChecklist')->assertSee('até 100 etapas');

        $this->assertSame(['Original'], $category->refresh()->default_checklist);
    }

    public function test_custom_checklist_overrides_the_builtin_template_only_for_the_selected_team(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();
        $other = Category::factory()->create(['slug' => 'inexigibilidade', 'default_checklist' => ['Outro modelo']]);

        Livewire::actingAs($admin)->test(CategoryManager::class)->call('create')
            ->set('form.name', 'Inexigibilidade')->set('form.team_id', $team->id)
            ->set('form.defaultChecklist', 'Modelo local')->call('store')->assertHasNoErrors();

        $this->assertSame(['Modelo local'], $team->categories()->sole()->default_checklist);
        $this->assertSame(['Outro modelo'], $other->refresh()->default_checklist);
        $member = User::factory()->forTeam($team)->create();
        Livewire::actingAs($member)->test(CategoryManager::class)->assertForbidden();
    }

    public function test_category_without_tasks_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('delete', $category->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_category_with_active_task_cannot_be_deleted_and_records_remain_intact(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $task = Task::factory()->forCategory($category)->create();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('delete', $category->id)
            ->assertSee('A categoria possui tarefas ativas e nao pode ser excluida.');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'category_id' => $category->id,
            'deleted_at' => null,
        ]);
    }

    public function test_category_with_only_soft_deleted_tasks_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        Task::factory()->forCategory($category)->create()->delete();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('delete', $category->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_category_manager_rejects_duplicate_slug_inside_same_team(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();

        Category::factory()->create([
            'team_id' => $team->id,
            'name' => 'Iluminacao Publica',
            'slug' => 'iluminacao-publica',
        ]);

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('create')
            ->set('form.name', 'Iluminacao Publica')
            ->set('form.team_id', $team->id)
            ->call('store')
            ->assertHasErrors(['form.name'])
            ->assertSee('Este nome resulta em um slug ja existente em outra categoria.');
    }

    public function test_same_slug_is_allowed_in_different_teams(): void
    {
        $admin = User::factory()->admin()->create();
        $sec1 = Team::factory()->create();
        $sec2 = Team::factory()->create();

        Category::factory()->create([
            'team_id' => $sec1->id,
            'name' => 'Manutencao',
            'slug' => 'manutencao',
        ]);

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('create')
            ->set('form.name', 'Manutencao')
            ->set('form.team_id', $sec2->id)
            ->call('store')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Manutencao',
            'team_id' => $sec2->id,
        ]);
    }

    public function test_category_without_active_tasks_can_move_to_another_team(): void
    {
        $admin = User::factory()->admin()->create();
        $origin = Team::factory()->create();
        $destination = Team::factory()->create();
        $category = Category::factory()->for($origin)->create([
            'name' => 'Categoria Movel',
            'slug' => 'categoria-movel',
        ]);

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('edit', $category->id)
            ->set('form.team_id', $destination->id)
            ->call('store')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'team_id' => $destination->id,
        ]);
    }

    public function test_category_with_active_task_cannot_move_and_task_remains_coherent(): void
    {
        $admin = User::factory()->admin()->create();
        $origin = Team::factory()->create();
        $destination = Team::factory()->create();
        $category = Category::factory()->for($origin)->create();
        $task = Task::factory()->forCategory($category)->create();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('edit', $category->id)
            ->set('form.team_id', $destination->id)
            ->set('form.name', 'Nome ainda editavel')
            ->call('store')
            ->assertHasErrors(['form.team_id'])
            ->assertSee('A categoria possui tarefas ativas e nao pode ser movida para outra equipe.');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'team_id' => $origin->id,
            'name' => $category->name,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'team_id' => $origin->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_category_with_only_soft_deleted_tasks_can_move_to_another_team(): void
    {
        $admin = User::factory()->admin()->create();
        $origin = Team::factory()->create();
        $destination = Team::factory()->create();
        $category = Category::factory()->for($origin)->create([
            'name' => 'Categoria sem tarefas ativas',
            'slug' => 'categoria-sem-tarefas-ativas',
        ]);
        Task::factory()->forCategory($category)->create()->delete();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('edit', $category->id)
            ->set('form.team_id', $destination->id)
            ->call('store')
            ->assertHasNoErrors();

        $this->assertSame($destination->id, $category->refresh()->team_id);
    }

    public function test_category_with_task_can_still_update_name_and_description(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create();
        Task::factory()->forCategory($category)->create();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('edit', $category->id)
            ->set('form.name', 'Categoria Renomeada')
            ->set('form.description', 'Descricao atualizada')
            ->call('store')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'team_id' => $team->id,
            'name' => 'Categoria Renomeada',
            'description' => 'Descricao atualizada',
        ]);
    }

    public function test_recreating_trashed_category_slug_returns_friendly_validation_error(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();
        $category = Category::factory()->for($team)->create([
            'name' => 'Categoria Arquivada',
            'slug' => 'categoria-arquivada',
        ]);
        $category->delete();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('create')
            ->set('form.team_id', $team->id)
            ->set('form.name', 'Categoria Arquivada')
            ->call('store')
            ->assertHasErrors(['form.name'])
            ->assertSee('Este nome resulta em um slug ja existente em outra categoria.');

        $this->assertSame(1, Category::withTrashed()->where('slug', 'categoria-arquivada')->count());
    }

    public function test_category_name_longer_than_database_limit_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create();

        Livewire::actingAs($admin)
            ->test(CategoryManager::class)
            ->call('create')
            ->set('form.team_id', $team->id)
            ->set('form.name', str_repeat('a', 256))
            ->call('store')
            ->assertHasErrors(['form.name' => 'max']);
    }
}
