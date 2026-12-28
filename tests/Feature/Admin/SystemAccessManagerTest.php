<?php

namespace Tests\Feature\Admin;

use App\Application\System\Data\SystemAccessData;
use App\Application\System\Queries\GetPublicAccessUser;
use App\Application\System\UpdateSystemAccess;
use App\Domain\Tasks\TaskStatus;
use App\Livewire\Admin\SystemAccessManager;
use App\Livewire\Admin\UserManager;
use App\Livewire\Team\TaskManager;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use RuntimeException;
use Tests\TestCase;

class SystemAccessManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_team_changes_require_confirmation_for_the_selected_destination(): void
    {
        $primary = Team::factory()->create();
        $second = Team::factory()->create(['name' => 'Atendimento']);
        $third = Team::factory()->create(['name' => 'Financeiro']);
        $publicUser = User::factory()->forTeam($primary)->create();
        $admin = User::factory()->admin()->create();
        app(UpdateSystemAccess::class)->handle(new SystemAccessData(false, $publicUser->id));
        $task = Task::factory()->forTeam($primary)->create();
        $task->assignees()->attach($publicUser);

        $panel = Livewire::actingAs($admin)->test(UserManager::class)
            ->call('openTeamEdit', $publicUser->id)->assertSee('Esta conta permite a leitura')
            ->set('editTeamIds', [(string) $primary->id, (string) $second->id])
            ->assertDontSee('Confirmo que visitantes')->call('saveTeams')->assertHasNoErrors()
            ->call('openTeamEdit', $publicUser->id)
            ->set('editTeamIds', [(string) $third->id])->assertSee('Confirmo que visitantes')->assertSee('Financeiro')
            ->set('confirmPublicTeamChange', true)
            ->set('editTeamIds', [(string) $second->id])->assertSet('confirmPublicTeamChange', false)
            ->call('saveTeams')->assertHasErrors('editTeamIds')->assertSet('isTeamEditOpen', true);

        $this->assertSame($primary->id, $publicUser->refresh()->team_id);
        $this->assertDatabaseHas('task_user', ['task_id' => $task->id, 'user_id' => $publicUser->id]);
        $panel->set('confirmPublicTeamChange', true)->call('saveTeams')->assertHasNoErrors();
        $this->assertSame($second->id, $publicUser->refresh()->team_id);
        auth()->logout();
        $this->get(route('teams.tasks', $primary))->assertForbidden();
        $this->get(route('teams.tasks', $second))->assertOk();
        $this->get(route('teams.tasks', $third))->assertForbidden();
    }

    public function test_public_account_selected_after_opening_the_editor_still_requires_confirmation(): void
    {
        $user = User::factory()->forTeam(Team::factory()->create())->create();
        $target = Team::factory()->create();
        $panel = Livewire::actingAs(User::factory()->admin()->create())->test(UserManager::class)
            ->call('openTeamEdit', $user->id)->set('editTeamIds', [(string) $target->id]);

        app(UpdateSystemAccess::class)->handle(new SystemAccessData(false, $user->id));
        $panel->call('saveTeams')->assertHasErrors('editTeamIds')->assertSee('Confirmo que visitantes');
        $this->assertSame($user->team_id, $user->fresh()->team_id);
    }

    public function test_access_changes_reuse_one_record_and_revoke_public_reading(): void
    {
        $user = User::factory()->forTeam(Team::factory()->create())->create();
        $settings = app(UpdateSystemAccess::class);
        $settings->handle(new SystemAccessData(false, $user->id));
        $id = DB::table('system_settings')->value('id');
        $settings->handle(new SystemAccessData(true, null));

        $this->assertDatabaseCount('system_settings', 1);
        $this->assertDatabaseHas('system_settings', ['id' => $id, 'login_required' => true, 'public_user_id' => null]);
        $this->get(route('teams.tasks', $user->team_id))->assertRedirect(route('login'));
    }

    public function test_settings_migration_consolidates_identical_rows_and_rejects_conflicting_values(): void
    {
        $migration = require database_path('migrations/2026_12_28_000000_enforce_single_system_setting.php');
        $migration->down();
        DB::table('system_settings')->insert([['login_required' => true], ['login_required' => true]]);
        $migration->up();
        $this->assertDatabaseCount('system_settings', 1);

        $migration->down();
        DB::table('system_settings')->insert(['login_required' => false]);
        try {
            $migration->up();
            $this->fail('Configurações divergentes exigem revisão.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('configurações de acesso divergentes', $e->getMessage());
            $this->assertDatabaseCount('system_settings', 2);
        }
    }

    public function test_admin_can_enable_public_access_through_a_common_team_user(): void
    {
        $admin = User::factory()->admin()->create();
        $publicUser = User::factory()->forTeam(Team::factory()->create())->unverified()->create();
        $otherTeam = Team::factory()->create();

        Livewire::actingAs($admin)
            ->test(SystemAccessManager::class)
            ->set('loginRequired', false)
            ->set('publicUserId', (string) $publicUser->id)
            ->call('save')
            ->assertSee('Configuração de acesso atualizada.');

        $this->assertDatabaseHas('system_settings', ['login_required' => false, 'public_user_id' => $publicUser->id]);
        $this->assertSame($publicUser->id, app(GetPublicAccessUser::class)->handle()?->id);

        auth()->logout();

        $this->get(route('teams.tasks', $publicUser->team))
            ->assertOk()
            ->assertDontSee('data-testid="user-settings-dialog"', false);
        $this->assertAuthenticatedAs($publicUser);
        $this->get('/')
            ->assertRedirect(route('teams.tasks', $publicUser->team));
        $this->get(route('profile'))->assertForbidden();
        $this->get(route('teams.tasks', $otherTeam))->assertForbidden();
    }

    public function test_public_panel_restores_visitor_access_after_opening_login(): void
    {
        $team = Team::factory()->create();
        $visitor = User::factory()->forTeam($team)->create();
        app(UpdateSystemAccess::class)->handle(new SystemAccessData(
            loginRequired: false,
            publicUserId: $visitor->id,
        ));

        $this->get(route('login'))->assertOk();
        $this->assertGuest();

        $this->get('/')->assertRedirect(route('teams.tasks', $team));
        $this->assertAuthenticatedAs($visitor);

        $this->get(route('login'))->assertOk();
        $this->assertGuest();

        $this->get(route('teams.tasks', $team))->assertOk();
        $this->assertAuthenticatedAs($visitor);
    }

    public function test_public_session_only_reads_primary_team_tasks_and_alerts(): void
    {
        $primary = Team::factory()->create();
        $secondary = Team::factory()->create();
        $visitor = User::factory()->forTeam($primary)->create();
        $visitor->additionalTeams()->attach($secondary);
        $task = Task::factory()->forTeam($primary)->withStatus(TaskStatus::Pending)->create([
            'due_date' => today()->subDay(),
        ]);
        Task::factory()->forTeam($secondary)->withStatus(TaskStatus::Pending)->create(['due_date' => today()->subDay()]);
        $attachment = $task->attachments()->create([
            'path' => 'task-attachments/manual.pdf',
            'original_name' => 'manual.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1,
        ]);
        app(UpdateSystemAccess::class)->handle(new SystemAccessData(false, $visitor->id));

        $this->get(route('teams.tasks', $primary))->assertOk()->assertSee('1 notificação');
        $this->get(route('teams.tasks', $secondary))->assertForbidden();
        $this->get(route('teams.reports.general', $primary))->assertForbidden();
        $this->get(route('teams.tasks.attachments.download', [$primary, $task, $attachment]))->assertForbidden();
        $this->postJson(route('livewire.upload-file'))->assertForbidden();

        Livewire::actingAs($visitor)->test(TaskManager::class, ['team' => $primary])
            ->call('edit', $task->id)
            ->assertSet('form.attachments', [])
            ->assertSee('Detalhes da tarefa')
            ->assertDontSee('Salvar Alterações');

        foreach ([
            'save' => [],
            'openHistory' => [],
            'startInlineEdit' => [$task->id, 'due_date'],
            'cycleStatus' => [$task->id],
            'delete' => [$task->id],
            'addChecklistItem' => [],
            'removeAttachment' => [$attachment->id],
        ] as $action => $arguments) {
            Livewire::test(TaskManager::class, ['team' => $primary])
                ->call('edit', $task->id)
                ->call($action, ...$arguments)
                ->assertForbidden();
        }
        $this->assertSame(TaskStatus::Pending, $task->refresh()->status);

        $this->assertFalse($visitor->can('create', [Task::class, $primary]));
        $this->assertFalse($visitor->can('update', $task));
        $this->assertFalse($visitor->can('delete', $task));
    }

    public function test_public_access_cannot_use_an_administrator_account(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(SystemAccessManager::class)
            ->set('loginRequired', false)
            ->set('publicUserId', (string) $admin->id)
            ->call('save')
            ->assertHasErrors('publicUserId');
    }

    public function test_a_team_user_can_sign_in_during_public_access(): void
    {
        $admin = User::factory()->admin()->create();
        $publicUser = User::factory()->forTeam(Team::factory()->create())->create();
        $member = User::factory()->forTeam($publicUser->team)->create();

        Livewire::actingAs($admin)
            ->test(SystemAccessManager::class)
            ->set('loginRequired', false)
            ->set('publicUserId', (string) $publicUser->id)
            ->call('save');

        auth()->logout();

        $this->get('/')->assertRedirect(route('teams.tasks', $publicUser->team));
        $this->get(route('teams.tasks', $publicUser->team))
            ->assertOk()
            ->assertSee('Deseja fazer login?')
            ->assertSee('Fazer login')
            ->assertSee('data-testid="login-trigger"', false);
        $this->assertAuthenticatedAs($publicUser);

        $this->get(route('login'))->assertOk();
        $this->assertGuest();

        Volt::test('pages.auth.login')
            ->set('form.email', $member->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('teams.tasks', $member->team, absolute: false));

        $this->assertAuthenticatedAs($member);
        $this->get('/')->assertRedirect(route('teams.tasks', $member->team));
        $this->assertAuthenticatedAs($member);

        $task = Task::factory()->forTeam($member->team)->withStatus(TaskStatus::Pending)->create();
        Livewire::test(TaskManager::class, ['team' => $member->team])
            ->call('cycleStatus', $task->id)
            ->assertDispatched('task-status-updated');
        $this->assertSame(TaskStatus::InProgress, $task->refresh()->status);

        $this->actingAs($admin)
            ->get(route('teams.tasks', $publicUser->team))
            ->assertOk()
            ->assertDontSee('Deseja fazer login?');
    }
}
