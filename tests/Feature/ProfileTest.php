<?php

namespace Tests\Feature;

use App\Application\System\Data\SystemAccessData;
use App\Application\System\UpdateSystemAccess;
use App\Livewire\Team\TaskManager;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/profile');

        $response
            ->assertOk()
            ->assertSeeVolt('profile.update-profile-information-form')
            ->assertSeeVolt('profile.update-password-form')
            ->assertSeeVolt('profile.delete-user-form');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.update-profile-information-form')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $component
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_personal_settings_actions_are_denied_after_an_account_is_selected_for_public_access(): void
    {
        $user = User::factory()->forTeam(Team::factory()->create())->create();
        $this->actingAs($user);

        $profile = Volt::test('profile.update-profile-information-form');
        $password = Volt::test('profile.update-password-form');
        $deletion = Volt::test('profile.delete-user-form');

        app(UpdateSystemAccess::class)->handle(new SystemAccessData(
            loginRequired: false,
            publicUserId: $user->id,
        ));

        $profile->call('updateProfileInformation')->assertForbidden();
        $password->call('updatePassword')->assertForbidden();
        $deletion->call('deleteUser')->assertForbidden();
    }

    public function test_email_verification_timestamp_is_not_used_or_changed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.update-profile-information-form')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $component
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.delete-user-form')
            ->set('password', 'password')
            ->call('deleteUser');

        $component
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_account_deletion_logs_removed_assignments_and_keeps_other_assignees(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->forTeam($team)->create(['name' => 'Conta excluída']);
        $colleague = User::factory()->forTeam($team)->create(['name' => 'Colega ativo']);
        $task = Task::factory()->forTeam($team)->create();
        $task->assignees()->attach([$user->id, $colleague->id]);

        $this->actingAs($user);
        Volt::test('profile.delete-user-form')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
        $this->assertSame([$colleague->id], $task->assignees()->pluck('users.id')->all());
        $change = $task->histories()->first()->metadata['assignee_ids'];
        $this->assertEqualsCanonicalizing([$user->id, $colleague->id], $change['from']);
        $this->assertSame([$colleague->id], $change['to']);
        $this->assertArrayNotHasKey($user->id, $change['names']);
        Livewire::actingAs($colleague)->test(TaskManager::class, ['team' => $team])
            ->call('edit', $task->id)->call('openHistory')
            ->assertSee('Responsável removido após exclusão da conta.')->assertSee('Colega ativo')->assertDontSee('Conta excluída');
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.delete-user-form')
            ->set('password', 'wrong-password')
            ->call('deleteUser');

        $component
            ->assertHasErrors('password')
            ->assertNoRedirect();

        $this->assertNotNull($user->fresh());
    }

    public function test_last_administrator_cannot_delete_their_account(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Volt::test('profile.delete-user-form')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors('password')
            ->assertNoRedirect();

        $this->assertAuthenticatedAs($admin);
        $this->assertModelExists($admin);
    }
}
