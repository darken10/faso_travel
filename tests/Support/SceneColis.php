<?php

namespace Tests\Support;

use App\Enums\StatutCaisse;
use App\Exceptions\ColisException;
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
use App\Services\Colis\ColisService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

/** Une compagnie, deux gares, un car, et un compte pour chaque geste du parcours d'un colis. */
trait SceneColis
{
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
        [$this->caisse] = array_map(fn (User $agent): Caisse => Caisse::create([
            'user_id' => $agent->id, 'compagnie_id' => $this->compagnie->id,
            'montant_ouverture' => 5000, 'statut' => StatutCaisse::Ouverte, 'opened_at' => now(),
        ]), [$this->guichetier, $this->guichetBobo]);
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
        $voyage = Voyage::factory()->create(['compagnie_id' => $this->compagnie->id, 'trajet_id' => $trajet->id, 'depart_id' => $de->id, 'arrive_id' => $a->id]);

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
}
