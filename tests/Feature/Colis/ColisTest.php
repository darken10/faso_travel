<?php

namespace Tests\Feature\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutCaisse;
use App\Enums\StatutColis;
use App\Exceptions\ColisException;
use App\Helper\Telephone;
use App\Livewire\Compagnie\Colis\ColisEnregistrement;
use App\Livewire\Compagnie\Colis\ColisRetraits;
use App\Livewire\Compagnie\Colis\ColisShow;
use App\Livewire\Compagnie\Colis\ColisTarifs;
use App\Livewire\Compagnie\Colis\EnvoiShow;
use App\Livewire\Compagnie\Colis\EnvoisManager;
use App\Models\AuditLog;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Models\Colis\ColisTarif;
use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\Role;
use App\Models\User;
use App\Models\Ville\Ville;
use App\Models\Voyage\Trajet;
use App\Models\Voyage\Voyage;
use App\Models\Voyage\VoyageInstance;
use App\Services\Colis\ColisEnvoiService;
use App\Services\Colis\ColisMenuService;
use App\Services\Colis\ColisService;
use App\Services\Colis\ColisTarifService;
use App\Services\Compagnie\CompagnieSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private User $guichetBobo;

    private User $chargeur;

    private Caisse $caisse;

    private VoyageInstance $depart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->compagnie = Compagnie::factory()->create();
        $this->ouaga = $this->gare('Ouagadougou');
        $this->bobo = $this->gare('Bobo-Dioulasso');
        $this->guichetier = $this->agent('guichetier', $this->ouaga);
        $this->bagagiste = $this->agent('bagagiste', $this->bobo);
        $this->guichetBobo = $this->agent('guichetier', $this->bobo);
        $this->chargeur = $this->agent('bagagiste', $this->ouaga);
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
            'description' => 'Carton de vêtements', 'valeur_declaree' => 20000, 'montant' => 2500,
        ]);
    }

    private function sortie(?Gare $vers = null): ColisEnvoi
    {
        return $this->envois()->ouvrir($this->chargeur, $this->ouaga->id, ($vers ?? $this->bobo)->id, vehicule: 'Camion 11 HH 4521');
    }

    private function envois(): ColisEnvoiService
    {
        return app(ColisEnvoiService::class);
    }

    private function arrive(): Colis
    {
        return $this->envois()->recevoir($this->envois()->charger($this->sortie(), $this->enregistrer(), $this->chargeur), $this->bobo->id, $this->bagagiste);
    }

    private function tarif(string $nom, int $prix, bool $pourcentage = true): ColisTarif
    {
        return ColisTarif::create(['compagnie_id' => $this->compagnie->id, 'nom' => $nom, 'prix' => $prix, 'pourcentage_applicable' => $pourcentage]);
    }

    private function refus(callable $geste, string $message): void
    {
        try {
            $geste();
        } catch (ColisException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('Un refus était attendu : '.$message);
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

        $colis = app(ColisService::class)->remettre($colis, $this->guichetBobo, 'Issa Traoré', $colis->code_retrait);

        $this->assertSame(StatutColis::Retire, $colis->statut);
        $this->assertSame(['enregistre', 'embarque', 'arrive', 'retire'], $colis->evenements->map(fn ($e) => $e->statut->value)->all());
    }

    public function test_le_prix_suit_la_categorie_puis_la_valeur(): void
    {
        $reglages = app(CompagnieSettingService::class);
        $reglages->set($this->compagnie->id, CompagnieSettingKey::COLIS_SEUIL_VALEUR, 100000);
        $telephone = $this->tarif('Téléphone', 2000);
        $moto = $this->tarif('Moto', 15000, pourcentage: false);

        $this->refus(fn () => $this->enregistrer(), 'catégorie');
        // Le montant saisi est ignoré : le guichetier n'a pas le droit de changer le prix.
        $this->assertSame(2000, $this->enregistrer(['colis_tarif_id' => $telephone->id, 'valeur_declaree' => 100000, 'montant' => 50])->montant);
        $this->assertSame(25005, $this->enregistrer(['colis_tarif_id' => $telephone->id, 'valeur_declaree' => 250001])->montant);
        $this->assertSame(15000, $this->enregistrer(['colis_tarif_id' => $moto->id, 'valeur_declaree' => 600000])->montant);

        $reglages->set($this->compagnie->id, CompagnieSettingKey::COLIS_PRIX_LIBRE, true);
        $colis = $this->enregistrer(['colis_tarif_id' => $moto->id, 'valeur_declaree' => 600000, 'montant' => 12000]);
        $this->assertSame([12000, 15000, 'Moto'], [$colis->montant, $colis->prix_calcule, $colis->nature]);
    }

    public function test_la_valeur_est_obligatoire_et_la_piece_si_la_compagnie_la_demande(): void
    {
        $this->refus(fn () => $this->enregistrer(['valeur_declaree' => 0]), 'valeur déclarée');
        app(CompagnieSettingService::class)->set($this->compagnie->id, CompagnieSettingKey::COLIS_PIECE_EXPEDITEUR, true);
        $this->refus(fn () => $this->enregistrer(), 'pièce d\'identité');

        $colis = $this->enregistrer(['expediteur_piece_numero' => 'b 1234567']);
        $this->assertSame('B1234567', $colis->fresh()->expediteur_piece_numero);
        $this->assertStringNotContainsString('B1234567', $colis->fresh()->getRawOriginal('expediteur_piece_numero'));
    }

    public function test_la_sortie_refuse_ce_qui_va_ailleurs_sauf_correspondance(): void
    {
        $dedougou = $this->gare('Dédougou');
        $colis = $this->enregistrer(['gare_arrivee_id' => $dedougou->id]);
        $sortie = $this->sortie();

        $this->refus(fn () => $this->envois()->charger($sortie, $colis, $this->chargeur), 'Dédougou');
        $this->refus(fn () => $this->envois()->charger($sortie, $colis, $this->bagagiste), 'votre gare');
        $this->envois()->charger($sortie, $colis, $this->chargeur, correspondance: true);
        $this->refus(fn () => $this->envois()->charger($sortie, $colis, $this->chargeur, true), 'déjà scanné');
        $this->assertSame($sortie->id, $this->sortie()->id);

        $this->assertSame(StatutColis::Enregistre, $this->envois()->retirer($sortie, $colis->fresh(), $this->chargeur)->statut);
        $this->refus(fn () => $this->envois()->terminerSortie($sortie, $this->chargeur), 'Aucun colis');
        $this->refus(fn () => $this->envois()->ouvrir($this->chargeur, $this->ouaga->id, $this->bobo->id, $this->car($this->bobo, $this->ouaga)), 'ne va pas');
        $this->assertSame($this->depart->id, $this->envois()->ouvrir($this->chargeur, $this->ouaga->id, $this->bobo->id, $this->depart)->voyage_instance_id);
    }

    public function test_un_colis_parti_et_non_scanne_est_signale_a_la_gare_de_depart(): void
    {
        $sortie = $this->sortie();
        [$recu, $perdu] = [$this->enregistrer(), $this->enregistrer()];
        $this->envois()->charger($sortie, $recu, $this->chargeur);
        $this->envois()->charger($sortie, $perdu, $this->chargeur);
        $this->envois()->terminerSortie($sortie, $this->chargeur);
        $this->envois()->recevoir($recu, $this->bobo->id, $this->bagagiste);

        $this->refus(fn () => $this->envois()->terminerArrivee($sortie, $this->chargeur), 'votre gare');
        $manquants = $this->envois()->terminerArrivee($sortie, $this->bagagiste);

        $this->assertSame([$perdu->id], $manquants->pluck('id')->all());
        $this->assertSame(StatutColis::Manquant, $perdu->fresh()->statut);
        $this->assertSame(1, $this->guichetier->notifications()->count());
        $this->assertStringContainsString($perdu->codeLisible(), $this->guichetier->notifications()->first()->data['message']);
        $this->assertSame(0, $this->bagagiste->notifications()->count());
        $this->assertSame(1, app(ColisMenuService::class)->compteurs($this->guichetier)['manquants']);
        $this->refus(fn () => $this->envois()->terminerArrivee($sortie, $this->bagagiste), 'déjà pointée');

        // Retrouvé plus tard au fond du camion.
        $this->assertSame(StatutColis::Arrive, $this->envois()->recevoir($perdu->fresh(), $this->bobo->id, $this->bagagiste)->statut);
        $this->assertSame(2, $this->guichetier->notifications()->count());
    }

    public function test_un_colis_dans_la_mauvaise_gare_repart_vers_la_bonne(): void
    {
        $dedougou = $this->gare('Dédougou');
        $colis = $this->enregistrer(['gare_arrivee_id' => $dedougou->id]);
        $this->envois()->charger($this->sortie($dedougou), $colis, $this->chargeur);

        // Déchargé à Bobo par erreur : l'envoi de Dédougou n'y était pas annoncé.
        $colis = $this->envois()->recevoir($colis->fresh(), $this->bobo->id, $this->bagagiste);
        $this->assertSame([StatutColis::Transit, $this->bobo->id], [$colis->statut, $colis->gare_actuelle_id]);
        $this->refus(fn () => $this->envois()->recevoir($colis, $this->bobo->id, $this->bagagiste), 'continuer vers Dédougou');
        $this->refus(fn () => $this->envois()->charger($this->sortie($dedougou), $colis, $this->chargeur), 'noté à Gare Bobo');

        $relance = $this->envois()->ouvrir($this->bagagiste, $this->bobo->id, $dedougou->id, vehicule: 'Car');
        $this->envois()->charger($relance, $colis, $this->bagagiste);
        $agent = $this->agent('bagagiste', $dedougou);
        $this->assertSame(StatutColis::Arrive, $this->envois()->recevoir($colis->fresh(), $dedougou->id, $agent)->statut);
    }

    public function test_la_remise_exige_le_code_ou_une_piece(): void
    {
        $colis = $this->arrive();
        $service = app(ColisService::class);
        $faux = $colis->code_retrait === '000000' ? '111111' : '000000';

        foreach ([[null, null], [null, ['type' => 'cnib']], ...array_fill(0, 5, [$faux, null]), [$colis->code_retrait, null]] as [$code, $piece]) {
            try {
                $service->remettre($colis, $this->guichetBobo, 'Issa', $code, $piece);
                $this->fail('La remise aurait dû être refusée.');
            } catch (ColisException $e) {
                $dernier = $e->getMessage();
            }
        }
        $this->assertStringContainsString('Trop de codes', $dernier);

        $this->assertSame('B1234567', $service->remettre($colis, $this->guichetBobo, 'Issa', null, ['numero' => 'b 1234567'])->piece->numero);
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

    public function test_l_application_agent_scanne_la_sortie_puis_l_arrivee(): void
    {
        [$colis, $perdu] = [$this->enregistrer(), $this->enregistrer()];
        $api = '/api/admin/parcels';

        Sanctum::actingAs($this->chargeur);
        $this->getJson("{$api}/summary")->assertJsonPath('data.to_load', 2)->assertJsonPath('data.can_scan_tickets', false)->assertJsonPath('data.stations.0.id', $this->ouaga->id);
        $this->getJson("{$api}/destinations?station_id={$this->ouaga->id}")->assertJsonPath('data.0.id', $this->bobo->id)->assertJsonPath('data.0.waiting', 2);
        $this->getJson("{$api}/vehicles?station_id={$this->ouaga->id}&destination_id={$this->bobo->id}")->assertJsonPath('data.0.id', $this->depart->id);
        $id = $this->postJson("{$api}/shipments", ['station_id' => $this->ouaga->id, 'destination_id' => $this->bobo->id, 'voyage_instance_id' => $this->depart->id])->assertOk()->json('data.id');
        $reponse = $this->postJson("{$api}/shipments/{$id}/load", ['code' => $colis->contenuQr()])->assertOk()->assertJsonPath('data.result', 'loaded');
        $this->assertStringNotContainsString($colis->code_retrait, $reponse->getContent());
        $this->assertStringNotContainsString('22670112233', $reponse->getContent());
        $this->postJson("{$api}/shipments/{$id}/load", ['code' => $colis->code])->assertStatus(409);
        $this->postJson("{$api}/shipments/{$id}/load", ['code' => $perdu->code])->assertOk();
        $this->postJson("{$api}/shipments/{$id}/depart")->assertOk()->assertJsonPath('data.status', 'parti');

        Sanctum::actingAs($this->bagagiste);
        $this->getJson("{$api}/shipments?direction=in")->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.total', 2);
        $this->postJson("{$api}/receive", ['code' => $colis->code, 'station_id' => $this->bobo->id])->assertOk()->assertJsonPath('data.result', 'arrived');
        $this->postJson("{$api}/receive", ['code' => 'BOB000000', 'station_id' => $this->bobo->id])->assertNotFound();
        $this->postJson("{$api}/receive", ['code' => $perdu->code, 'station_id' => $this->ouaga->id])->assertStatus(409);
        $this->postJson("{$api}/shipments/{$id}/finish")->assertOk()->assertJsonPath('data.missing.0.code', $perdu->code);
    }

    public function test_un_agent_colis_ne_scanne_pas_les_billets_et_inversement(): void
    {
        config(['rbac.enforce' => false]);
        $colis = $this->enregistrer();

        Sanctum::actingAs($this->chargeur);
        $this->getJson('/api/admin/tickets/verify/ABC')->assertForbidden();
        $this->getJson('/api/admin/sync/pull')->assertForbidden();
        $this->getJson('/api/admin/passengers/1')->assertForbidden();

        Sanctum::actingAs($this->agent('rh', $this->ouaga));
        $this->getJson('/api/admin/parcels/'.$colis->code)->assertForbidden();
        $this->getJson('/api/admin/parcels/summary')->assertJsonPath('data.can_view', false)->assertJsonPath('data.can_scan_tickets', true);
        // La remise ne passe plus par le téléphone.
        $this->postJson("/api/admin/parcels/{$colis->code}/deliver")->assertNotFound();
    }

    public function test_une_autre_compagnie_ne_voit_pas_le_colis(): void
    {
        $colis = $this->enregistrer();
        $autre = Compagnie::factory()->create();
        $intrus = $this->agent('compagnie_admin', Gare::factory()->create(['compagnie_id' => $autre->id]), $autre);

        Sanctum::actingAs($intrus);
        $this->getJson('/api/admin/parcels/'.$colis->code)->assertNotFound();
        $this->actingAs($intrus, 'web')->get(route('panel.compagnie.colis.print', $colis))->assertNotFound();
    }

    public function test_le_guichet_enregistre_et_imprime(): void
    {
        config(['rbac.enforce' => true]);
        $this->actingAs($this->guichetier);
        $tarif = $this->tarif('Sac', 1500);

        Livewire::test(ColisEnregistrement::class)
            ->assertSet('gare_depart_id', (string) $this->ouaga->id)
            ->set('gare_arrivee_id', (string) $this->bobo->id)
            ->set('expediteur_nom', 'Awa')->set('expediteur_telephone', '123')
            ->set('destinataire_nom', 'Issa')->set('destinataire_telephone', '76000000')
            ->set('description', 'Sac')->set('colis_tarif_id', (string) $tarif->id)
            ->call('enregistrer')->assertHasErrors(['expediteur_telephone', 'valeur_declaree'])
            ->set('expediteur_telephone', '70000000')->set('valeur_declaree', '30000')->assertSee('1 500 F')
            ->call('enregistrer')->assertHasNoErrors()->assertRedirect();

        $colis = Colis::sole();
        $this->withSession(['imprimer_colis' => true])->get(route('panel.compagnie.colis.show', $colis))->assertOk()
            ->assertSee('x-init="imprimer()"', false)->assertDontSee($colis->code_retrait);
        $this->get(route('panel.compagnie.colis.print', $colis))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, AuditLog::where('action', 'colis.ticket.print')->count());
        $this->get(route('panel.compagnie.colis.tarifs'))->assertForbidden();
    }

    public function test_les_ecrans_du_menu_colis_s_ouvrent(): void
    {
        config(['rbac.enforce' => true]);
        $envoi = $this->sortie();
        $this->envois()->charger($envoi, $this->enregistrer(), $this->chargeur);
        $this->actingAs($this->agent('compagnie_dg', $this->ouaga));

        foreach (['colis', 'colis.enregistrer', 'colis.sorties', 'colis.arrivees', 'colis.retraits', 'colis.manquants', 'colis.tarifs'] as $ecran) {
            $this->get(route('panel.compagnie.'.$ecran))->assertOk()->assertSee('Colis et bagages')->assertSee('Enregistrer un colis')->assertSee('Tarifs des colis');
        }
        $this->get(route('panel.compagnie.colis.envoi', $envoi))->assertOk()->assertSee('Camion 11 HH 4521');
    }

    public function test_une_sortie_et_une_arrivee_se_pointent_aussi_au_clavier(): void
    {
        $colis = $this->enregistrer();
        $this->actingAs($this->agent('chef_gare', $this->ouaga));
        Livewire::test(EnvoisManager::class)->call('ouvrirFormulaire', $this->bobo->id)
            ->set('transport', 'autre')->call('creerSortie')->assertHasErrors('vehicule')
            ->set('vehicule', 'Camion')->call('creerSortie')->assertHasNoErrors()->assertRedirect();
        $envoi = ColisEnvoi::sole();
        Livewire::test(EnvoiShow::class, ['envoi' => $envoi->id])->set('code', $colis->codeLisible())->call('scanner')->assertSee($colis->codeLisible())
            ->call('terminer');

        $this->actingAs($this->agent('chef_gare', $this->bobo));
        Livewire::test(EnvoiShow::class, ['envoi' => $envoi->id])->set('code', $colis->code)->call('scanner')->call('terminer');
        $this->assertSame(StatutColis::Arrive, $colis->fresh()->statut);
        $this->assertSame('pointe', $envoi->fresh()->statut->value);
    }

    public function test_le_client_retire_avec_son_code(): void
    {
        $colis = $this->arrive();
        $this->actingAs($this->guichetBobo);
        $this->get(route('panel.compagnie.colis.print', $colis))->assertForbidden();

        Livewire::test(ColisRetraits::class)->set('search', $colis->code_retrait === '000000' ? '111111' : '000000')->call('chercher')->assertNoRedirect()
            ->set('search', $colis->code_retrait)->call('chercher')->assertRedirect(route('panel.compagnie.colis.show', $colis));
        Livewire::test(ColisShow::class, ['colis' => (string) $colis->id])->assertSet('code_retrait', $colis->code_retrait)->call('remettre')->assertHasNoErrors();
        $this->assertSame(StatutColis::Retire, $colis->fresh()->statut);
    }

    public function test_les_tarifs_se_gerent_a_l_ecran(): void
    {
        $this->actingAs($this->agent('compagnie_admin', $this->ouaga));

        Livewire::test(ColisTarifs::class)->set('nom', 'Moto')->set('prix', '15000')->set('pourcentage_applicable', false)->call('enregistrer')->assertHasNoErrors()
            ->set('nom', 'Moto')->set('prix', '1')->call('enregistrer')->assertHasErrors('nom')
            ->set('seuil', '100000')->set('pourcentage', '10')->call('enregistrerRegle')->assertHasNoErrors();

        $tarif = ColisTarif::sole();
        $this->assertSame([15000, false], [$tarif->prix, $tarif->pourcentage_applicable]);
        $this->assertSame(['seuil' => 100000, 'pourcentage' => 10.0], app(ColisTarifService::class)->regle($this->compagnie->id));
    }

    public function test_les_ecritures_d_un_meme_numero_se_rejoignent(): void
    {
        foreach (['70123456', '70 12 34 56', '+226 70123456', '0022670123456'] as $saisie) {
            $this->assertSame('22670123456', Telephone::normaliser($saisie));
        }
        $this->assertSame('2250701234567', Telephone::normaliser('+225 07 01 23 45 67'));
        $this->assertSame('+226 70 12 34 56', Telephone::afficher('22670123456'));
    }
}
