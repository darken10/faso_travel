<?php

namespace Tests\Feature\Auth;

use App\Enums\OtpChannelType;
use App\Enums\StatutUser;
use App\Enums\UserRole;
use App\Http\Middleware\VerifierOrigine;
use App\Models\Compagnie\Compagnie;
use App\Models\User;
use App\Services\Otp\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class ConnexionWebTest extends TestCase
{
    use RefreshDatabase;

    private function cookie(string $url, ?string $nom = null): Cookie
    {
        $nom ??= config('session.cookie');

        return collect($this->get($url)->headers->getCookies())->firstOrFail(fn (Cookie $c): bool => $c->getName() === $nom);
    }

    public function test_le_cookie_suit_l_adresse_visitee_meme_avec_le_env_d_une_autre_machine(): void
    {
        // Configuration exacte trouvée en production.
        config(['app.domain' => 'liptra.net', 'session.domain' => '.liptra.test', 'session.secure' => false, 'app.url' => 'http://app.liptra.test']);

        $cookie = $this->cookie('https://app.liptra.net/login');

        $this->assertSame('.liptra.net', $cookie->getDomain());
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_hors_du_domaine_le_cookie_reste_propre_a_l_hote(): void
    {
        config(['session.domain' => '.liptra.test']);

        $this->assertNull($this->cookie('http://127.0.0.1/login')->getDomain());
    }

    public function test_en_production_une_page_http_passe_en_https(): void
    {
        config(['app.domain' => 'liptra.net']);

        $this->get('http://app.liptra.net/login?a=1')->assertRedirect('https://app.liptra.net/login?a=1')->assertStatus(301);
        $this->withHeader('X-Forwarded-Proto', 'https')->get('http://app.liptra.net/login')->assertOk();
    }

    public function test_un_ancien_cookie_en_double_est_efface(): void
    {
        $nom = config('session.cookie');
        $domaine = config('app.domain');
        $cookies = $this->withHeader('Cookie', "$nom=vieux; $nom=neuf")->withHeader('X-Forwarded-Proto', 'https')
            ->get("http://app.$domaine/login")->headers->getCookies();

        $this->assertTrue(collect($cookies)->contains(fn (Cookie $c): bool => $c->getName() === $nom && $c->getDomain() === null && $c->isCleared()));
        $this->assertTrue(collect($cookies)->contains(fn (Cookie $c): bool => $c->getName() === $nom && $c->getDomain() === ".$domaine" && ! $c->isCleared()));
    }

    /** @return array<string, array{array<string, string>, bool}> */
    public static function origines(): array
    {
        return [
            'notre page' => [['Sec-Fetch-Site' => 'same-origin', 'Origin' => 'https://app.liptra.net'], true],
            'notre page, sans Sec-Fetch-Site' => [['Origin' => 'https://app.liptra.net'], true],
            'un autre site' => [['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://pirate.example'], false],
            'un sous-domaine voisin' => [['Sec-Fetch-Site' => 'same-site', 'Origin' => 'https://blog.liptra.net'], false],
            'un nom qui ressemble' => [['Origin' => 'https://app.liptra.net.pirate.example'], false],
            'origine masquée' => [['Origin' => 'null'], false],
            'aucune information' => [[], false],
        ];
    }

    /** @param array<string, string> $entetes */
    #[DataProvider('origines')]
    public function test_sans_jeton_seule_notre_propre_page_est_acceptee(array $entetes, bool $attendu): void
    {
        $requete = Request::create('https://app.liptra.net/login', 'POST');
        $requete->headers->add($entetes);
        $requete->setLaravelSession($this->app['session']->driver());
        $methode = new \ReflectionMethod(VerifierOrigine::class, 'tokensMatch');

        $this->assertSame($attendu, $methode->invoke($this->app->make(VerifierOrigine::class), $requete));
    }

    public function test_un_gerant_se_connecte_depuis_n_importe_quelle_porte(): void
    {
        $gerant = User::factory()->create(['compagnie_id' => Compagnie::factory()->create()->id]);
        $domaine = config('app.domain');

        foreach (['app', 'compagnie', 'admin'] as $porte) {
            $this->withHeader('X-Forwarded-Proto', 'https')->post("http://$porte.$domaine/login", ['email' => $gerant->email, 'password' => 'password'])->assertRedirectContains('/dashboard');
            $this->assertAuthenticatedAs($gerant);
            $this->get("http://$porte.$domaine/dashboard")->assertRedirect("http://compagnie.$domaine/");
            $this->app['auth']->guard('web')->logout();
        }
    }

    public function test_le_telephone_s_ecrit_avec_ou_sans_indicatif(): void
    {
        $client = User::factory()->create(['numero' => 70112233]);

        foreach (['70112233', '70 11 22 33', '+226 70 11 22 33', '0022670112233'] as $saisie) {
            $this->post('/login', ['email' => $saisie, 'password' => 'password']);
            $this->assertAuthenticatedAs($client);
            $this->app['auth']->guard('web')->logout();
        }
    }

    public function test_un_compte_bloque_n_entre_nulle_part(): void
    {
        $user = User::factory()->create();
        $jeton = $user->createToken('access_token')->plainTextToken;
        $this->withToken($jeton)->getJson('/api/v2/user/profile')->assertSuccessful();
        $user->forceFill(['statut' => StatutUser::Bloquer])->save();
        $this->app['auth']->forgetGuards();

        $this->withToken($jeton)->getJson('/api/v2/user/profile')->assertUnauthorized();
        $this->withoutToken();
        $this->postJson('/api/v2/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnauthorized();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_un_compte_bloque_en_cours_de_session_est_deconnecte(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['statut' => StatutUser::Suspendre])->save();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/login?session=suspendue');
        $this->assertGuest('web');
    }

    public function test_changer_le_mot_de_passe_ferme_les_autres_sessions(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/dashboard');
        $user->forceFill(['password' => Hash::make('nouveau-secret')])->save();
        $this->app['auth']->forgetGuards();

        $this->get('/dashboard')->assertRedirectContains('/login');
    }

    public function test_un_compte_verifie_par_telephone_n_est_pas_renvoye_vers_l_email(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice'));

        $user->forceFill(['phone_verified_at' => now()])->save();
        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirectContains('://app.');
    }

    public function test_un_cookie_refuse_est_explique(): void
    {
        $this->get('/dashboard?connexion=1')->assertRedirect('/login?session=cookies');
        $this->get('/login?session=cookies')->assertOk()->assertSee('a refusé le cookie');
    }

    public function test_l_inscription_ne_laisse_pas_choisir_ses_droits(): void
    {
        $compagnie = Compagnie::factory()->create();

        $this->postJson('/api/v2/auth/register', [
            'name' => 'Intrus', 'email' => 'intrus@example.test', 'password' => 'secret-123', 'password_confirmation' => 'secret-123',
            'role' => UserRole::Root->value, 'compagnie_id' => $compagnie->id,
        ])->assertCreated();

        $user = User::where('email', 'intrus@example.test')->firstOrFail();
        $this->assertSame(UserRole::User, $user->role);
        $this->assertNull($user->compagnie_id);
    }

    public function test_le_mot_de_passe_se_reinitialise_avec_le_code_envoye(): void
    {
        config(['otp.log_only' => true]);
        $user = User::factory()->create(['numero' => 70112233]);
        $base = 'http://app.'.config('app.domain').'/mot-de-passe-oublie/telephone';

        $this->post($base, ['phone' => '70 11 22 33', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $code = Cache::get("otp:password_reset:user:{$user->id}")['otp'];
        $this->get($base.'/verifier')->assertOk()->assertDontSee($code);

        $nouveau = ['password' => 'nouveau-secret', 'password_confirmation' => 'nouveau-secret'];
        $this->post($base.'/verifier', $nouveau + ['code' => $code === '000000' ? '000001' : '000000'])->assertSessionHasErrors('code');
        $this->post($base.'/verifier', $nouveau + ['code' => $code])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('nouveau-secret', $user->fresh()->password));
    }

    public function test_cinq_erreurs_detruisent_le_code(): void
    {
        config(['otp.log_only' => true]);
        $user = User::factory()->create();
        $service = app(OtpService::class);
        $service->send($user, OtpChannelType::Sms, 'password_reset');
        $code = Cache::get("otp:password_reset:user:{$user->id}")['otp'];

        foreach (range(1, 5) as $_) {
            $service->verify($user, 'xxxxxx', 'password_reset');
        }

        $this->assertNull($service->verify($user, $code, 'password_reset'));
    }

    public function test_un_numero_inconnu_recoit_la_meme_reponse(): void
    {
        $this->post('http://app.'.config('app.domain').'/mot-de-passe-oublie/telephone', ['phone' => '70998877', 'channel' => 'sms'])
            ->assertRedirect(route('password.phone.verify-form'))->assertSessionHasNoErrors();
    }

    public function test_trop_d_essais_affiche_un_message_clair(): void
    {
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => 'awa@example.test', 'password' => 'x'])
                ->assertSessionHasErrors(['email' => 'Identifiant ou mot de passe incorrect.']);
        }

        $this->post('/login', ['email' => 'awa@example.test', 'password' => 'x'])
            ->assertRedirect('/login')->assertSessionHasErrors(['email' => "Trop d'essais. Attendez une minute avant de recommencer."]);
    }
}
