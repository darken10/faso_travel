<?php

namespace Tests\Feature\Auth;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SessionExpireeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Le contrôle CSRF est neutralisé par Laravel pendant les tests : on lève
        // donc nous-mêmes l'exception, sur les URL réelles.
        foreach (['login', 'logout', 'autre-formulaire'] as $uri) {
            Route::post($uri, fn () => throw new TokenMismatchException('CSRF token mismatch.'))->middleware('web');
        }
    }

    public function test_un_jeton_expire_a_la_connexion_reaffiche_le_formulaire(): void
    {
        $this->post('/login', ['email' => 'awa@example.test', 'password' => 'secret'])
            ->assertRedirect('/login?session=expiree')
            ->assertSessionHasInput('email', 'awa@example.test')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_un_jeton_expire_a_la_deconnexion_renvoie_a_la_connexion(): void
    {
        $this->post('/logout')->assertRedirect('/login?session=expiree');
    }

    public function test_l_avis_s_affiche_meme_sans_cookie_de_session(): void
    {
        $this->get('/login?session=expiree')->assertOk()->assertSee('Votre session a expiré');
        $this->get('/login')->assertOk()->assertDontSee('Votre session a expiré');
    }

    public function test_les_autres_formulaires_et_le_json_gardent_le_419(): void
    {
        $this->post('/autre-formulaire')->assertStatus(419);
        $this->postJson('/login')->assertStatus(419);
    }

    public function test_le_cookie_de_session_a_un_drapeau_secure_explicite(): void
    {
        // null = décision requête par requête, cause des 419 en mélangeant http et https.
        $this->assertIsBool(config('session.secure'));
    }
}
