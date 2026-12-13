<?php

namespace Tests\Feature\Parc;

use App\Enums\MoyenPayment;
use App\Enums\NatureDepense;
use App\Enums\StatutCare;
use App\Enums\StatutPayement;
use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Enums\TypeIncident;
use App\Enums\TypeNotification;
use App\Exceptions\ParcException;
use App\Livewire\Compagnie\Chauffeur\MonDepart;
use App\Livewire\Compagnie\Compagnie\ChauffeurManager;
use App\Livewire\Compagnie\Finance\DepenseManager;
use App\Livewire\Compagnie\Finance\Rentabilite;
use App\Livewire\Compagnie\Parc\CarnetEntretien;
use App\Livewire\Compagnie\Parc\EntretienManager;
use App\Livewire\Compagnie\Parc\IncidentManager;
use App\Livewire\Compagnie\Voyage\VoyageInstanceShow;
use App\Models\Bagage\Bagage;
use App\Models\Compagnie\Care;
use App\Models\Compagnie\Chauffer;
use App\Models\Compagnie\Compagnie;
use App\Models\Document;
use App\Models\Finance\Depense;
use App\Models\Parc\EntretienIntervention;
use App\Models\Parc\EntretienPlan;
use App\Models\Ticket\Payement;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\ParcNotification;
use App\Notifications\Ticket\TicketNotification;
use App\Services\Finance\RentabiliteService;
use App\Services\Parc\EntretienService;
use App\Services\Parc\IncidentService;
use App\Services\Parc\PrevenirVoyageurs;
use App\Services\Ticket\TicketExpirationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\SceneColis;
use Tests\TestCase;

class ParcTest extends TestCase
{
    use RefreshDatabase;
    use SceneColis;

    private function unCar(int $km = 100000, int $places = 50): Care
    {
        return Care::factory()->create(['compagnie_id' => $this->compagnie->id, 'km_actuel' => $km, 'number_place' => $places]);
    }

    private function entretien(): EntretienService
    {
        return app(EntretienService::class);
    }

    private function vidange(Care $care, array $plus = []): EntretienPlan
    {
        return $this->entretien()->planifier($care, $this->chef(), $plus + [
            'type' => 'vidange', 'tous_les_km' => 10000, 'tous_les_mois' => 6, 'dernier_km' => 100000, 'dernier_at' => today()->toDateString(),
        ])->fresh();
    }

    private ?User $chef = null;

    private function chef(): User
    {
        return $this->chef ??= $this->agent('chef_parc', $this->ouaga);
    }

    /** @return array{0: User, 1: Chauffer} */
    private function chauffeur(): array
    {
        $compte = $this->agent('chauffeur', $this->ouaga);

        return [$compte, Chauffer::create([
            'first_name' => 'Oumar', 'last_name' => 'Traoré', 'date_naissance' => '1980-01-01', 'genre' => 'Homme', 'statut' => 'actif',
            'telephone' => '+226 70 00 00 00', 'compagnie_id' => $this->compagnie->id, 'user_id' => $compte->id,
        ])];
    }

    private function billet(VoyageInstance $depart, int $montant = 6000, ?User $user = null): Ticket
    {
        $billet = Ticket::factory()->create(['voyage_instance_id' => $depart->id, 'statut' => StatutTicket::Payer] + ($user ? ['user_id' => $user->id] : []));
        Payement::create(['ticket_id' => $billet->id, 'montant' => $montant, 'statut' => StatutPayement::Complete, 'moyen_payment' => MoyenPayment::ESPECE]);

        return $billet;
    }

    private function refuse(callable $geste, string $message): void
    {
        try {
            $geste();
        } catch (ParcException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('Un refus était attendu : '.$message);
    }

    // ── Entretien ────────────────────────────────────────────────────────────

    public function test_une_echeance_alerte_au_premier_des_deux_seuils(): void
    {
        $care = $this->unCar();
        $plan = $this->vidange($care);
        $this->assertSame(EntretienPlan::A_JOUR, $plan->niveau());

        $care->update(['km_actuel' => 109200]);
        $this->assertSame(EntretienPlan::BIENTOT, $plan->fresh()->niveau());
        $this->assertStringContainsString('800 km', $plan->fresh()->echeance());

        $care->update(['km_actuel' => 110300]);
        $this->assertSame('dépassé de 300 km', $plan->fresh()->echeance());

        $care->update(['km_actuel' => 101000]);
        $this->travelTo(today()->addMonths(6)->addDays(2));
        $this->assertSame(EntretienPlan::DEPASSE, $plan->fresh()->niveau());

        $this->refuse(fn () => $this->vidange($care, ['tous_les_km' => null, 'tous_les_mois' => null]), 'nombre de kilomètres');
    }

    public function test_un_passage_au_garage_cree_une_seule_depense_et_relance_l_echeance(): void
    {
        $care = $this->unCar();
        $care->update(['statut' => StatutCare::EnPanne]);
        $plan = $this->vidange($care, ['dernier_at' => today()->subMonths(5)->toDateString()]);

        $passage = $this->entretien()->enregistrer($care, $this->chef(), [
            'type' => 'vidange', 'libelle' => 'Vidange', 'date' => today()->toDateString(), 'km' => 110500, 'montant' => 85000, 'garage' => 'Garage du Centre',
        ], $plan, remettreEnService: true);

        $this->assertSame([110500, StatutCare::Disponible], [$care->fresh()->km_actuel, $care->fresh()->statut]);
        $this->assertSame([110500, today()->toDateString()], [$plan->fresh()->dernier_km, $plan->fresh()->dernier_at->toDateString()]);
        $depense = Depense::withoutGlobalScopes()->where('care_id', $care->id)->sole();
        $this->assertSame([85000, NatureDepense::Entretien], [$depense->montant, $depense->nature]);

        $this->entretien()->annuler($passage, $this->chef());
        $this->assertSame(100000, $plan->fresh()->dernier_km);
        $this->assertSame(0, Depense::withoutGlobalScopes()->where('care_id', $care->id)->count());
        $this->assertSame(0, EntretienIntervention::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'entretien.annuler']);
    }

    public function test_le_compteur_refuse_une_faute_de_frappe_sauf_correction(): void
    {
        $care = $this->unCar();
        $this->refuse(fn () => $this->entretien()->releverCompteur($care, 99000), 'déjà à 100 000 km');
        $this->refuse(fn () => $this->entretien()->releverCompteur($care, 1005000), 'Vérifiez');
        $this->entretien()->releverCompteur($care, 99000, corriger: true);
        $this->assertSame(99000, $care->fresh()->km_actuel);
    }

    public function test_la_consommation_se_mesure_d_un_plein_a_l_autre(): void
    {
        $care = $this->unCar();
        $plein = fn (int $km, float $litres) => $this->entretien()->frais($care->fresh(), $this->chef(), NatureDepense::Carburant, ['montant' => 100000, 'date' => today()->toDateString(), 'km' => $km, 'litres' => $litres]);
        $plein(100500, 200);
        $this->assertNull($this->entretien()->consommation($care));
        $plein(101500, 300);
        $this->assertSame(30.0, $this->entretien()->consommation($care));
    }

    public function test_chaque_alerte_part_une_fois_par_seuil_et_les_papiers_comptent_aussi(): void
    {
        $care = $this->unCar(109500);
        $plan = $this->vidange($care);
        [, $chauffeur] = $this->chauffeur();
        $this->actingAs($this->guichetier);
        Document::create(['documentable_type' => Care::class, 'documentable_id' => $care->id, 'compagnie_id' => $this->compagnie->id, 'titre' => 'Assurance', 'file_path' => 'a.pdf', 'file_name' => 'a.pdf', 'has_expiration' => true, 'date_expiration' => today()->addDays(10)]);
        Document::create(['documentable_type' => Chauffer::class, 'documentable_id' => $chauffeur->id, 'compagnie_id' => $this->compagnie->id, 'titre' => 'Permis', 'file_path' => 'p.pdf', 'file_name' => 'p.pdf', 'has_expiration' => true, 'date_expiration' => today()->addDays(60)]);
        $chef = $this->chef();

        $this->artisan('parc:alerter')->assertSuccessful();
        $this->artisan('parc:alerter')->assertSuccessful();
        $titres = fn () => $chef->notifications()->get()->pluck('data.title')->sort()->values()->all();
        $this->assertSame(['Document à renouveler : Assurance', 'Entretien à prévoir : Vidange'], $titres());

        $care->update(['km_actuel' => 110500]);
        $this->artisan('parc:alerter');
        $this->assertContains('Entretien dépassé : Vidange', $titres());
        $this->assertCount(3, $titres());
        $this->travelTo(today()->addDays(50));
        $this->artisan('parc:alerter');
        $this->assertContains('Document à renouveler : Permis', $titres());
        $this->assertContains('Document expiré : Assurance', $titres());
        $this->assertSame(0, $this->guichetier->notifications()->count());
        $this->assertSame(EntretienPlan::DEPASSE, $plan->fresh()->alerte_niveau);
    }

    public function test_le_carnet_se_tient_depuis_la_fiche_du_car(): void
    {
        config(['rbac.enforce' => true]);
        $care = $this->unCar();
        $this->actingAs($this->chef())->get(route('panel.compagnie.cares.show', ['careId' => $care->id]))->assertOk()->assertSee('Entretiens à échéance');

        $carnet = Livewire::actingAs($this->chef())->test(CarnetEntretien::class, ['careId' => $care->id])
            ->call('ouvrir', 'plan')->set('f.tous_les_km', '10000')->call('enregistrerPlan')->assertHasNoErrors()->assertSee('Dans 10 000 km');
        $plan = EntretienPlan::sole();
        $carnet->call('ouvrir', 'passage', $plan->id)->set('f.km', '')->call('enregistrerPassage')->assertHasErrors('geste')
            ->set('f.km', '101000')->set('f.montant', '80000')->call('enregistrerPassage')->assertHasNoErrors()->assertSee('80 000 F')
            ->call('ouvrir', 'frais')->set('f.nature', 'peage')->set('f.montant', '3000')->call('enregistrerFrais')->assertHasNoErrors();
        $this->assertSame(83000, (int) Depense::withoutGlobalScopes()->where('care_id', $care->id)->sum('montant'));

        Livewire::test(EntretienManager::class)->set('tout', true)->set('recherche', 'VIDANGE '.mb_substr($care->immatrculation, 0, 4))->assertSee('Dans 10 000 km');

        // Un auditeur lit, sans écrire ; une autre compagnie ne trouve rien.
        Livewire::actingAs($this->agent('auditeur', $this->ouaga))->test(CarnetEntretien::class, ['careId' => $care->id])->assertDontSee('Ajouter une échéance')->call('supprimerPlan', $plan->id)->assertForbidden();
        $this->actingAs($this->agent('chef_parc', $this->ouaga, Compagnie::factory()->create()))->get(route('panel.compagnie.cares.show', ['careId' => $care->id]))->assertNotFound();
    }

    public function test_un_car_en_panne_ne_s_affecte_pas(): void
    {
        $care = $this->unCar();
        $care->update(['statut' => StatutCare::EnPanne]);
        $ecran = Livewire::actingAs($this->agent('exploitation', $this->ouaga))->test(VoyageInstanceShow::class, ['instanceId' => $this->depart->id])
            ->set('assignCareId', $care->id)->call('saveAssignment')->assertHasErrors('assignCareId');
        $this->assertNotSame($care->id, $this->depart->fresh()->care_id);

        $this->entretien()->remettreEnService($care);
        $ecran->call('saveAssignment')->assertHasNoErrors();
        $this->assertSame($care->id, $this->depart->fresh()->care_id);
    }

    // ── Chauffeur ────────────────────────────────────────────────────────────

    public function test_le_chauffeur_ne_voit_que_ses_departs_et_rien_de_l_argent(): void
    {
        config(['rbac.enforce' => true]);
        [$compte, $chauffeur] = $this->chauffeur();
        $this->depart->update(['chauffer_id' => $chauffeur->id, 'care_id' => $this->unCar()->id]);
        $autre = $this->car($this->bobo, $this->ouaga);
        $autre->update(['chauffer_id' => null]);
        $passager = User::factory()->create(['first_name' => 'Awa', 'last_name' => 'Zongo']);
        $this->billet($this->depart, user: $passager);

        $this->actingAs($compte)->get(route('panel.compagnie.dashboard'))->assertRedirect(route('panel.compagnie.mes-departs'));
        $this->get(route('panel.compagnie.mes-departs'))->assertOk()->assertSee('Ouagadougou - Bobo-Dioulasso')->assertDontSee('Bobo-Dioulasso - Ouagadougou');
        $this->get(route('panel.compagnie.mes-departs.show', ['depart' => $this->depart->id]))->assertOk()->assertSee('AWA Zongo')->assertDontSee('6 000');
        $this->get(route('panel.compagnie.mes-departs.show', ['depart' => $autre->id]))->assertNotFound();
        foreach (['instances', 'voyages', 'documents', 'cares', 'rentabilite', 'incidents'] as $interdit) {
            $this->get(route('panel.compagnie.'.$interdit))->assertForbidden();
        }
    }

    public function test_une_panne_previent_la_gare_et_chaque_voyageur_une_fois(): void
    {
        Notification::fake();
        Bus::fake();
        [$compte, $chauffeur] = $this->chauffeur();
        $care = $this->unCar();
        $this->depart->update(['chauffer_id' => $chauffeur->id, 'care_id' => $care->id, 'date' => today()->toDateString()]);
        $famille = User::factory()->create();
        $this->billet($this->depart, user: $famille);
        $this->billet($this->depart, user: $famille);
        $annule = $this->billet($this->depart);
        $annule->update(['statut' => StatutTicket::Annuler]);
        $chefGare = $this->agent('chef_gare', $this->bobo);
        $ailleurs = $this->agent('chef_gare', $this->gare('Dori'));

        Livewire::actingAs($compte)->test(MonDepart::class, ['depart' => $this->depart->id])
            ->call('ouvrir', 'signaler')->call('signaler')->assertHasErrors('minutes')->set('type', 'panne')->set('lieu', 'Boromo')->call('signaler')->assertHasNoErrors()
            ->call('ouvrir', 'signaler')->set('type', 'panne')->set('minutes', '')->call('signaler')->assertHasErrors('geste');
        Bus::assertDispatchedAfterResponseTimes(PrevenirVoyageurs::class, 1);
        Bus::dispatchedAfterResponse(PrevenirVoyageurs::class)->first()->handle(app(IncidentService::class));

        $this->assertSame(StatutCare::EnPanne, $care->fresh()->statut);
        $this->assertSame(StatutVoyageInstance::RETARDE, $this->depart->fresh()->statut);
        // L'achat et l'annulation ont déjà leurs propres notifications : seules celles du retard comptent ici.
        $retards = fn (User $u) => Notification::sent($u, TicketNotification::class, fn ($n) => $n->toExpo($u)['data']['type'] === TypeNotification::VOYAGE_RETARDE->value);
        $this->assertCount(1, $retards($famille));
        $this->assertStringContainsString('est en panne', $retards($famille)->first()->toExpo($famille)['body']);
        $this->assertCount(0, $retards($annule->user));
        Notification::assertSentToTimes($chefGare, ParcNotification::class, 1);
        Notification::assertNotSentTo([$ailleurs, $compte], ParcNotification::class);
    }

    public function test_un_accident_laisse_la_gare_ecrire_aux_voyageurs(): void
    {
        Bus::fake();
        [$compte, $chauffeur] = $this->chauffeur();
        $this->depart->update(['chauffer_id' => $chauffeur->id, 'care_id' => $this->unCar()->id, 'date' => today()->toDateString()]);
        $incident = app(IncidentService::class)->signaler($compte, $this->depart->fresh(), TypeIncident::Accident);
        Bus::assertNotDispatchedAfterResponse(PrevenirVoyageurs::class);

        $chefGare = $this->agent('chef_gare', $this->ouaga);
        Livewire::actingAs($this->agent('chef_gare', $this->gare('Dori')))->test(IncidentManager::class)->assertSee('Aucun incident en cours');
        Livewire::actingAs($chefGare)->test(IncidentManager::class)->assertSee('pas encore été prévenus')
            ->call('ouvrir', 'message', $incident->id)->set('texte', 'Un car de remplacement arrive à 11 h.')->call('envoyer')->assertHasNoErrors()
            ->call('ouvrir', 'cloture', $incident->id)->set('texte', 'Transbordement fait')->set('enService', false)->call('clore')->assertHasNoErrors();
        Bus::assertDispatchedAfterResponse(PrevenirVoyageurs::class);
        $this->assertSame(StatutCare::EnPanne, $incident->care->fresh()->statut);
        $this->assertSame($chefGare->id, $incident->fresh()->resolu_par);
        Livewire::actingAs($this->guichetier)->test(IncidentManager::class)->set('clos', true)->assertSee('Transbordement fait');
    }

    public function test_un_signalement_est_refuse_hors_de_propos_et_le_retard_repousse_l_expiration_des_billets(): void
    {
        Notification::fake();
        [$compte, $chauffeur] = $this->chauffeur();
        $this->depart->update(['chauffer_id' => $chauffeur->id, 'date' => today()->addDays(5)->toDateString()]);
        $service = app(IncidentService::class);
        $this->refuse(fn () => $service->signaler($this->guichetier, $this->depart->fresh(), TypeIncident::Retard, ['retard_minutes' => 30]), 'pas le vôtre');
        $this->refuse(fn () => $service->signaler($compte, $this->depart->fresh(), TypeIncident::Retard, ['retard_minutes' => 30]), 'la veille');
        $this->depart->update(['date' => today()->toDateString()]);
        $this->refuse(fn () => $service->signaler($compte, $this->depart->fresh(), TypeIncident::Retard), 'durée du retard');

        $incident = $service->signaler($compte, $this->depart->fresh(), TypeIncident::Retard, ['retard_minutes' => 90]);
        $this->assertStringContainsString('environ 1 h 30 de retard', $service->messageVoyageurs($incident));
        $this->assertSame('09:30', app(TicketExpirationService::class)->departAt($this->billet($this->depart)->fresh())->format('H:i'));
    }

    public function test_un_compte_chauffeur_ne_se_relie_qu_a_une_fiche(): void
    {
        [$compte] = $this->chauffeur();
        $libre = $this->agent('chauffeur', $this->ouaga);
        $fiche = fn (int $id) => Livewire::actingAs($this->chef())->test(ChauffeurManager::class)->call('openCreate')
            ->set('first_name', 'Ali')->set('last_name', 'Sow')->set('date_naissance', '1990-01-01')->set('genre', 'Homme')->set('user_id', $id)->call('save');
        $fiche($compte->id)->assertHasErrors('user_id');
        $fiche($this->guichetier->id)->assertHasErrors('user_id');
        $fiche($libre->id)->assertHasNoErrors();
        $this->assertSame($libre->id, Chauffer::where('first_name', 'Ali')->sole()->user_id);
    }

    // ── Rentabilité ──────────────────────────────────────────────────────────

    public function test_la_rentabilite_par_car_et_par_ligne(): void
    {
        $care = $this->unCar(places: 10);
        $oisif = $this->unCar();
        $dori = $this->gare('Dori');
        $jour = ['care_id' => $care->id, 'date' => today()->toDateString(), 'nb_place' => 10];
        [$aller, $retour, $versDori] = [$this->car($this->ouaga, $this->bobo, $jour), $this->car($this->bobo, $this->ouaga, $jour), $this->car($this->ouaga, $dori, $jour)];
        $aller->voyage->trajet->update(['distance' => 300]);
        $retour->voyage->trajet->update(['distance' => 300]);
        $versDori->voyage->trajet->update(['distance' => 200]);
        $futur = $this->car($this->ouaga, $this->bobo, ['date' => today()->addDay()->toDateString()] + $jour);

        $billet = $this->billet($aller, 10000);
        $this->billet($versDori, 4000);
        $this->billet($futur, 99000);
        $this->billet($aller, 50000)->update(['statut' => StatutTicket::Annuler]);
        Bagage::create(['compagnie_id' => $this->compagnie->id, 'ticket_id' => $billet->id, 'poids' => 30, 'poids_facture' => 10, 'prix_kg' => 100, 'montant' => 1000]);
        // Un colis en deux étapes : la moitié du prix à chacune, dont une dans un camion hors programme.
        $colis = $this->enregistrer();
        $envoi = $this->envois()->ouvrir($this->chargeur, $this->ouaga->id, $this->bobo->id, $aller);
        $this->envois()->charger($envoi, $colis, $this->chargeur);
        \DB::table('colis_envoi_lignes')->insert(['colis_envoi_id' => $this->sortie()->id, 'colis_id' => $colis->id, 'statut' => 'charge', 'created_at' => now(), 'updated_at' => now()]);

        $this->entretien()->frais($care, $this->chef(), NatureDepense::Carburant, ['montant' => 8000, 'date' => today()->toDateString()]);
        $this->entretien()->frais($care, $this->chef(), NatureDepense::Peage, ['montant' => 500, 'date' => today()->toDateString(), 'voyage_instance_id' => $versDori->id]);
        $this->entretien()->frais($oisif, $this->chef(), NatureDepense::Autre, ['montant' => 700, 'date' => today()->toDateString()]);
        Depense::create(['compagnie_id' => $this->compagnie->id, 'libelle' => 'Loyer', 'montant' => 90000, 'date_depense' => today(), 'user_id' => $this->guichetier->id]);

        $r = app(RentabiliteService::class)->periode($this->compagnie->id, today()->startOfDay(), today()->addWeek());

        $car = $r['cars']->firstWhere('id', $care->id);
        $this->assertSame([3, 2, 14000, 1250, 1000], [$car['departs'], $car['passagers'], $car['billets'], $car['colis'], $car['bagages']]);
        $this->assertSame([8500, 16250 - 8500, 7], [$car['frais'], $car['resultat'], $car['remplissage']]);

        // 800 km en tout : 600 pour Bobo aller et retour, 200 pour Dori.
        $bobo = $r['lignes']->firstWhere('nom', 'Bobo-Dioulasso - Ouagadougou');
        $this->assertSame([2, 12250, 6000], [$bobo['departs'], $bobo['recettes'], $bobo['carburant']]);
        $ligneDori = $r['lignes']->firstWhere('nom', 'Dori - Ouagadougou');
        $this->assertSame([2000, 500, 1500], [$ligneDori['carburant'], $ligneDori['peage'], $ligneDori['resultat']]);

        $this->assertSame([1250, 90000, 700, 9200], [$r['colis_hors_car'], $r['depenses_generales'], $r['frais_sans_depart'], $r['total']['frais']]);
        $this->assertFalse($r['distances_manquantes']);

        Livewire::actingAs($this->agent('compagnie_dg', $this->ouaga))->test(Rentabilite::class)->assertOk()->assertSee('Dori - Ouagadougou')
            ->set('vue', 'cars')->assertSee($care->immatrculation);
    }

    public function test_une_depense_se_rattache_a_un_car_de_sa_compagnie(): void
    {
        $care = $this->unCar();
        $etranger = Care::factory()->create(['compagnie_id' => Compagnie::factory()->create()->id]);
        $ecran = Livewire::actingAs($this->agent('comptable', $this->ouaga))->test(DepenseManager::class)->call('openCreate')
            ->set('libelle', 'Gasoil')->set('montant', 50000)->set('care_id', $etranger->id)->set('nature', 'carburant')->call('save')->assertHasErrors('care_id')
            ->set('care_id', $care->id)->set('nature', '')->call('save')->assertHasErrors('nature')
            ->set('nature', 'carburant')->call('save')->assertHasNoErrors();
        $this->assertSame(NatureDepense::Carburant, Depense::where('care_id', $care->id)->sole()->nature);
        $ecran->assertSee($care->immatrculation);
    }
}
