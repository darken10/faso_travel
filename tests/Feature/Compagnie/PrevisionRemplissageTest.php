<?php

namespace Tests\Feature\Compagnie;

use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Enums\TypeAlerteVoyage;
use App\Livewire\Compagnie\Voyage\PrevisionRemplissage;
use App\Models\Compagnie\Compagnie;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Voyage\AlerteVoyage;
use App\Models\Voyage\Voyage;
use App\Models\Voyage\VoyageInstance;
use App\Services\Voyage\PrevisionRemplissageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrevisionRemplissageTest extends TestCase
{
    use RefreshDatabase;

    private Voyage $voyage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-10 08:00:00');
        $this->voyage = Voyage::factory()->create();
    }

    private function depart(int $jours, array $plus = []): VoyageInstance
    {
        return VoyageInstance::factory()->create($plus + [
            'voyage_id' => $this->voyage->id, 'date' => today()->addDays($jours)->toDateString(), 'heure' => '08:00:00', 'nb_place' => 20,
        ]);
    }

    /** @param int $avant jours entre la vente et le départ */
    private function vendre(VoyageInstance $instance, int $nombre, int $avant, StatutTicket $statut = StatutTicket::Payer): void
    {
        Ticket::factory()->count($nombre)->create([
            'voyage_instance_id' => $instance->id, 'statut' => $statut,
            'created_at' => $instance->getHeureDepart()->subDays($avant),
        ]);
    }

    /** @param list<int> $dernieresVentes billets vendus la veille de chaque départ passé */
    private function historique(array $dernieresVentes): void
    {
        foreach ($dernieresVentes as $i => $nombre) {
            $passe = $this->depart(-($i + 1));
            $this->vendre($passe, 4, 5);
            $this->vendre($passe, $nombre, 1, StatutTicket::Valider);
        }
    }

    private function prevision(): array
    {
        return app(PrevisionRemplissageService::class)->pourCompagnie($this->voyage->compagnie_id)->sole();
    }

    public function test_la_prevision_ajoute_ce_que_les_departs_passes_vendaient_encore(): void
    {
        $this->historique([9, 10, 11]);
        $depart = $this->depart(3);
        $this->vendre($depart, 6, 4);
        $this->vendre($depart, 5, 4, StatutTicket::Annuler);

        $p = $this->prevision();

        // 6 vendus + 10 encore à venir en moyenne ; les 4 ventes précoces passées ne comptent pas.
        $this->assertSame([6, 16, 1, 80, 3, 'suivre'], [$p['vendus'], $p['prevision'], $p['marge'], $p['taux'], $p['base'], $p['conseil']]);
    }

    public function test_un_depart_qui_sera_plein_conseille_un_car_de_plus(): void
    {
        $this->historique([14, 15, 16]);
        $this->vendre($this->depart(3), 6, 4);

        $this->assertSame('ajouter', $this->prevision()['conseil']);
    }

    public function test_un_depart_presque_vide_conseille_de_regrouper(): void
    {
        $this->historique([2, 2, 2]);
        $this->vendre($this->depart(3), 1, 4);

        $this->assertSame('regrouper', $this->prevision()['conseil']);
    }

    public function test_sans_historique_rien_n_est_invente(): void
    {
        $this->historique([10, 10]);
        $this->vendre($this->depart(3), 2, 4);

        $p = $this->prevision();
        $this->assertNull($p['prevision']);
        $this->assertSame('inconnu', $p['conseil']);
    }

    public function test_un_car_deja_plein_et_les_alertes_comptent_sans_historique(): void
    {
        $depart = $this->depart(3);
        $this->vendre($depart, 18, 4);
        $this->assertSame('inconnu', $this->prevision()['conseil']);

        AlerteVoyage::create(['user_id' => User::factory()->create()->id, 'type' => TypeAlerteVoyage::Place, 'voyage_instance_id' => $depart->id, 'places' => 2]);
        $this->assertSame('ajouter', $this->prevision()['conseil']);
    }

    public function test_on_compare_au_meme_jour_de_semaine_quand_c_est_possible(): void
    {
        $depart = $this->depart(3);
        foreach ([7, 14, 21] as $recul) {
            $this->vendre($this->depart(3 - $recul), 12, 1);
        }
        $this->vendre($this->depart(-1), 1, 1);
        $this->vendre($this->depart(-2), 1, 1);

        $p = $this->prevision();
        $this->assertSame([12, 3], [$p['prevision'], $p['base']]);
    }

    public function test_les_departs_annules_et_ceux_des_autres_compagnies_sont_exclus(): void
    {
        $this->depart(2, ['statut' => StatutVoyageInstance::ANNULE]);
        VoyageInstance::factory()->create(['date' => today()->addDays(2)->toDateString()]);

        $this->assertCount(0, app(PrevisionRemplissageService::class)->pourCompagnie($this->voyage->compagnie_id));
    }

    public function test_la_page_affiche_et_filtre_les_conseils(): void
    {
        $this->historique([14, 15, 16]);
        $this->vendre($this->depart(3), 6, 4);
        $gerant = User::factory()->create(['compagnie_id' => $this->voyage->compagnie_id]);

        Livewire::actingAs($gerant)->test(PrevisionRemplissage::class)
            ->assertSee('Ajouter un car')->assertSee('21 passagers')->assertSee('Samedi 13 juin')
            ->set('filtre', 'regrouper')->assertSee('Aucun départ concerné.');
    }
}
