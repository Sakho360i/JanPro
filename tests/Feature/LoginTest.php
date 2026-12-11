<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_lands_on_its_own_home(): void
    {
        $cases = [
            [Role::Admin, '/admin'],
            [Role::Secretariat, '/admin'],
            [Role::Enseignant, '/enseignant'],
            [Role::Parent, '/parent'],
        ];

        foreach ($cases as [$role, $home]) {
            $user = User::factory()->role($role)->create(['password' => 'mot-de-passe-1']);
            $this->post('/connexion', ['email' => $user->email, 'password' => 'mot-de-passe-1'])->assertRedirect($home);
            $this->post('/deconnexion');
        }
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'mot-de-passe-1']);

        $this->post('/connexion', ['email' => $user->email, 'password' => 'faux'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_disabled_account_cannot_log_in(): void
    {
        $user = User::factory()->create(['password' => 'mot-de-passe-1']);
        $user->is_active = false;
        $user->save();

        $this->post('/connexion', ['email' => $user->email, 'password' => 'mot-de-passe-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_locked_after_five_failures(): void
    {
        $user = User::factory()->create(['password' => 'mot-de-passe-1']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/connexion', ['email' => $user->email, 'password' => 'faux']);
        }

        $this->post('/connexion', ['email' => $user->email, 'password' => 'mot-de-passe-1'])
            ->assertSessionHasErrors(['email' => 'Trop de tentatives. Réessayez dans 15 min.']);
        $this->assertGuest();
    }

    public function test_there_is_no_public_registration(): void
    {
        $this->get('/register')->assertNotFound();
        // /inscription est le formulaire de pré-inscription : il crée un dossier, jamais un compte.
        $this->get('/inscription')->assertOk()->assertDontSee('type="password"', false);
    }
}
