<?php

namespace Tests\Feature\Auth;

use App\Application\System\Data\SystemAccessData;
use App\Application\System\UpdateSystemAccess;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_directs_users_to_the_administrator(): void
    {
        $response = $this->get('/forgot-password');

        $response
            ->assertSeeVolt('pages.auth.forgot-password')
            ->assertOk()
            ->assertSee('entre em contato com o administrador do sistema')
            ->assertSee('Voltar ao login')
            ->assertDontSee('wire:submit="sendPasswordResetLink"', false);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->get('/reset-password/'.$token)
            ->assertSeeVolt('pages.auth.reset-password')
            ->assertOk();
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        Volt::test('pages.auth.reset-password', ['token' => $token])
            ->set('email', $user->email)
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('resetPassword')
            ->assertRedirect('/login')
            ->assertHasNoErrors();
    }

    public function test_password_reset_is_disabled_for_the_public_account(): void
    {
        $visitor = User::factory()->forTeam(Team::factory()->create())->create();
        $token = Password::createToken($visitor);
        app(UpdateSystemAccess::class)->handle(new SystemAccessData(
            loginRequired: false,
            publicUserId: $visitor->id,
        ));

        $this->get(route('login'))->assertOk();
        Volt::test('pages.auth.reset-password', ['token' => $token])
            ->set('email', $visitor->email)
            ->set('password', 'different-password')
            ->set('password_confirmation', 'different-password')
            ->call('resetPassword')
            ->assertForbidden();

        $this->assertTrue(Hash::check('password', $visitor->refresh()->password));
    }
}
