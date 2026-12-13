<?php

namespace Tests\Feature\Colis;

use App\Enums\StatutCaisse;
use App\Enums\StatutColis;
use App\Exceptions\ColisException;
use App\Helper\Telephone;
use App\Livewire\Compagnie\Colis\ColisManager;
use App\Livewire\Compagnie\Colis\ColisShow;
use App\Models\Colis\Colis;
use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\Role;
use App\Models\User;
use App\Models\Ville\Ville;
use App\Models\Voyage\Trajet;
use App\Models\Voyage\Voyage;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\Colis\ColisNotification;
use App\Services\Colis\ColisService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class ColisTest extends TestCase
{
    use RefreshDatabase;

    private Compagnie $compagnie;

    private Gare $ouaga;

    private Gare $bobo;

    private User $guichetier;

    private User $bagagiste;

    private Caisse $caisse;

    private VoyageInstance $depart;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->compagnie = Compagnie::factory()->create();
        $this->ouaga = $this->gare('Ouagadougou');
        $this->bobo = $this->gare('Bobo-Dioulasso');
        $this->guichetier = $this->agent('guichetier', $this->ouaga);
        $this->bagagiste = $this->agent('bagagiste', $this->bobo);
        $this->caisse = Caisse::create([
            'user_id' => $this->guichetier->id, 'compagnie_id' => $this->compagnie->id,
            'montant_ouverture' => 5000, 'statut' => StatutCaisse::Ouverte, 'opened_at' => now(),
        ]);
        $this->depart = $this->car($this->ouaga, $this->bobo);
    }

    private function gare(string $ville): Gare
    {
        return Gare::factory()->create([
            'compagnie_id' => $this->compagnie->id, 'name' => 'Gare '.$ville,
            'ville_id' => Ville::factory()->create(['name' => $ville])->id,
        ]);
    }

    private function agent(string $role, Gare $gare, ?Compagnie $compagnie = null): User
    {
        $user = User::factory()->create(['compagnie_id' => ($compagnie ?? $this->compagnie)->id]);
        $user->syncRoles([Role::where('name', $role)->whereNull('compagnie_id')->value('id')]);
        $user->syncGares([$gare->id => ['is_principale' => true]]);

        return $user;
    }

    private function car(Gare $de, Gare $a, array $plus = []): VoyageInstance
    {
        $trajet = Trajet::factory()->create(['depart_id' => $de->ville_id, 'arriver_id' => $a->ville_id]);
        $voyage = Voyage::factory()->create(['compagnie_id' => $this->compagnie->id, 'trajet_id' => $trajet->id]);

        return VoyageInstance::factory()->create($plus + ['voyage_id' => $voyage->id, 'date' => today()->addDay()->toDateString(), 'heure' => '08:00:00']);
    }

    private function enregistrer(array $plus = []): Colis
    {
        return app(ColisService::class)->enregistrer($this->guichetier, $plus + [
            'gare_depart_id' => $this->ouaga->id, 'gare_arrivee_id' => $this->bobo->id,
            'expediteur_nom' => 'Awa Ouédraogo', 'expediteur_telephone' => '70 11 22 33',
            'destinataire_nom' => 'Issa Traoré', 'destinataire_telephone' => '+226 01 22 33 44',
            'description' => 'Carton de vêtements', 'montant' => 2500,
        ]);
    }

    private function arrive(): Colis
    {
        $service = app(ColisService::class);

        return $service->receptionner($service->embarquer($this->enregistrer(), $this->depart, $this->guichetier), $this->bagagiste);
    }

    public function test_le_code_commence_par_la_destination_et_l_argent_entre_en_caisse(): void
    {
        $colis = $this->enregistrer();

        $this->assertMatchesRegularExpression('/^BOB\d{6}$/', $colis->code);
        $this->assertStringStartsWith('BOB', $this->enregistrer()->code);
        $this->assertSame(5000, $this->caisse->totalVentes());
        $this->assertSame(10000, $this->caisse->calculerMontantAttendu());
        $this->assertNotSame($colis->code_retrait, $colis->getRawOriginal('code_retrait'));
    }

    public function test_deux_villes_aux_memes_lettres_ont_des_prefixes_differents(): void
    {
        $codes = collect(['Bobo-Dioulasso', 'Bobonaré', 'Bob', 'Bobo'])
            ->map(fn (string $ville): string => substr($this->enregistrer(['gare_arrivee_id' => $this->gare($ville)->id])->code, 0, 3));

        $this->assertCount(4, $codes->unique());
    }

    public function test_sans_caisse_ouverte_rien_n_est_enregistre(): void
    {
        $this->caisse->update(['statut' => StatutCaisse::Fermee]);

        $this->expectException(ColisException::class);
        $this->enregistrer();
    }

    public function test_le_colis_va_du_guichet_au_destinataire(): void
    {
        $colis = $this->arrive();
        $this->assertSame(StatutColis::Arrive, $colis->statut);

        $colis = app(ColisService::class)->remettre($colis, $this->bagagiste, 'Issa Traoré', $colis->code_retrait);

        $this->assertSame(StatutColis::Retire, $colis->statut);
        $this->assertSame(['enregistre', 'embarque', 'arrive', 'retire'], $colis->evenements->map(fn ($e) => $e->statut->value)->all());
    }

    public function test_un_colis_ne_monte_pas_dans_un_car_qui_va_ailleurs(): void
    {
        $this->expectExceptionMessage('ne fait pas le trajet');
        app(ColisService::class)->embarquer($this->enregistrer(), $this->car($this->bobo, $this->ouaga), $this->guichetier);
    }

    public function test_la_remise_exige_le_code_ou_une_piece(): void
    {
        $colis = $this->arrive();
        $service = app(ColisService::class);
        $faux = $colis->code_retrait === '000000' ? '111111' : '000000';

        foreach ([[null, null], ...array_fill(0, 5, [$faux, null]), [$colis->code_retrait, null]] as [$code, $piece]) {
            try {
                $service->remettre($colis, $this->bagagiste, 'Issa', $code, $piece);
                $this->fail('La remise aurait dû être refusée.');
            } catch (ColisException $e) {
                $dernier = $e->getMessage();
            }
        }
        $this->assertStringContainsString('Trop de codes', $dernier);

        $this->assertSame('CNIB B123', $service->remettre($colis, $this->bagagiste, 'Issa', null, 'CNIB B123')->piece_identite);
    }

    public function test_l_annulation_rend_l_argent_tant_que_la_caisse_est_ouverte(): void
    {
        $service = app(ColisService::class);
        $service->annuler($this->enregistrer(), $this->guichetier, 'Client reparti');
        $this->assertSame(0, $this->caisse->totalVentes());

        $autre = $this->enregistrer();
        $this->caisse->update(['statut' => StatutCaisse::Fermee]);
        $this->expectExceptionMessage('fermée');
        $service->annuler($autre, $this->guichetier, 'Trop tard');
    }

    public function test_seul_un_numero_verifie_rattache_un_colis_au_voyageur(): void
    {
        // Numéro local commençant par 0 : la colonne entière a perdu le zéro.
        $verifie = User::factory()->create(['numero' => 1223344, 'phone_verified_at' => now()]);
        $declare = User::factory()->create(['numero' => 1223344, 'phone_verified_at' => null]);
        $colis = $this->enregistrer();

        Notification::assertSentTo($verifie, ColisNotification::class, fn ($n) => $n->destinataire && ! str_contains(json_encode($n->toArray($verifie)), $colis->code_retrait));
        Notification::assertNotSentTo($declare, ColisNotification::class);

        Sanctum::actingAs($verifie);
        $this->getJson('/api/v2/parcels')->assertOk()
            ->assertJsonPath('data.parcels.0.details.pickup_code', $colis->code_retrait)
            ->assertJsonPath('data.parcels.0.role', 'recipient');

        Sanctum::actingAs($declare);
        $this->getJson('/api/v2/parcels')->assertJsonPath('data.phone_verified', false)->assertJsonCount(0, 'data.parcels');
        $this->getJson('/api/v2/parcels/'.strtolower($colis->codeLisible()))->assertOk()
            ->assertJsonPath('data.code', $colis->code)->assertJsonPath('data.details', null);
        $this->getJson('/api/v2/parcels/BOB000')->assertNotFound();
    }

    public function test_l_application_agent_recoit_et_remet_un_colis_scanne(): void
    {
        $colis = app(ColisService::class)->embarquer($this->enregistrer(), $this->depart, $this->guichetier);
        Sanctum::actingAs($this->bagagiste);

        $this->getJson('/api/admin/parcels/summary')->assertJsonPath('data.can_deliver', true)->assertJsonPath('data.in_transit', 1);
        $this->getJson('/api/admin/parcels/'.urlencode($colis->contenuQr()))->assertOk()
            ->assertJsonPath('data.actions', ['receive'])->assertJsonMissing(['pickup_code' => $colis->code_retrait]);
        $this->postJson("/api/admin/parcels/{$colis->code}/receive")->assertOk()->assertJsonPath('data.actions', ['deliver']);
        $this->postJson("/api/admin/parcels/{$colis->code}/receive")->assertStatus(409);
        $this->postJson("/api/admin/parcels/{$colis->code}/deliver", ['picked_up_by' => 'Issa', 'pickup_code' => $colis->code_retrait])
            ->assertOk()->assertJsonPath('data.status', 'retire');
    }

    public function test_sans_le_droit_l_application_agent_refuse_meme_en_observation(): void
    {
        config(['rbac.enforce' => false]);
        $colis = $this->enregistrer();

        Sanctum::actingAs($this->agent('rh', $this->ouaga));
        $this->getJson('/api/admin/parcels/'.$colis->code)->assertForbidden();
        $this->getJson('/api/admin/parcels/summary')->assertJsonPath('data.can_view', false);

        // Un embarqueur charge les colis mais n'en remet pas.
        Sanctum::actingAs($this->agent('agent_embarquement', $this->ouaga));
        $this->postJson("/api/admin/parcels/{$colis->code}/deliver", ['picked_up_by' => 'X'])->assertForbidden();
        $this->postJson("/api/admin/parcels/{$colis->code}/load", ['voyage_instance_id' => $this->depart->id])->assertOk();
    }

    public function test_une_autre_compagnie_ne_voit_pas_le_colis(): void
    {
        $colis = $this->enregistrer();
        $autre = Compagnie::factory()->create();
        $intrus = $this->agent('compagnie_admin', Gare::factory()->create(['compagnie_id' => $autre->id]), $autre);

        Sanctum::actingAs($intrus);
        $this->getJson('/api/admin/parcels/'.$colis->code)->assertNotFound();
        $this->actingAs($intrus)->get(route('panel.compagnie.colis.print', $colis))->assertNotFound();
    }

    public function test_le_guichet_enregistre_charge_et_imprime_depuis_le_panneau(): void
    {
        config(['rbac.enforce' => true]);
        $this->actingAs($this->guichetier);

        Livewire::test(ColisManager::class)->call('openCreate')
            ->assertSet('gare_depart_id', (string) $this->ouaga->id)
            ->set('gare_arrivee_id', (string) $this->bobo->id)
            ->set('expediteur_nom', 'Awa')->set('expediteur_telephone', '123')
            ->set('destinataire_nom', 'Issa')->set('destinataire_telephone', '76000000')
            ->set('description', 'Sac')->set('montant', '1500')
            ->call('save')->assertHasErrors('expediteur_telephone')
            ->set('expediteur_telephone', '70000000')->call('save')->assertHasNoErrors()->assertRedirect();

        $colis = Colis::sole();
        $this->get(route('panel.compagnie.colis'))->assertOk()->assertSee($colis->codeLisible());
        $this->get(route('panel.compagnie.colis.show', $colis))->assertOk()->assertSee('Charger le colis')->assertDontSee($colis->code_retrait);
        $this->get(route('panel.compagnie.colis.print', $colis))->assertOk()->assertHeader('content-type', 'application/pdf');

        $dg = $this->agent('compagnie_dg', $this->ouaga);
        $this->actingAs($dg);
        Livewire::test(ColisShow::class, ['colis' => (string) $colis->id])->set('voyage_instance_id', $this->depart->id)->call('embarquer')->assertHasNoErrors();
        $this->assertSame(StatutColis::Embarque, $colis->fresh()->statut);
    }

    public function test_les_ecritures_d_un_meme_numero_se_rejoignent(): void
    {
        foreach (['70123456', '70 12 34 56', '+226 70123456', '0022670123456'] as $saisie) {
            $this->assertSame('22670123456', Telephone::normaliser($saisie));
        }
        $this->assertSame('2250701234567', Telephone::normaliser(701234567, '+225'));
        $this->assertSame('+226 70 12 34 56', Telephone::afficher('22670123456'));
    }
}
