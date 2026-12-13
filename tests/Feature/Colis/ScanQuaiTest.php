<?php

namespace Tests\Feature\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\MoyenPayment;
use App\Enums\StatutColis;
use App\Enums\StatutTicket;
use App\Exceptions\BagageException;
use App\Livewire\Compagnie\Bagage\BagageEnregistrement;
use App\Livewire\Compagnie\Bagage\BagagesManager;
use App\Models\Bagage\Bagage;
use App\Models\ScanHorsLigne;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Services\Bagage\BagagePdfService;
use App\Services\Bagage\BagageService;
use App\Services\Compagnie\CompagnieSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Support\SceneColis;
use Tests\TestCase;

/** Scans du quai, colis et bagages, avec et sans réseau. */
class ScanQuaiTest extends TestCase
{
    use RefreshDatabase;
    use SceneColis;

    private function scans(User $agent, array ...$scans): array
    {
        Sanctum::actingAs($agent);

        return $this->postJson('/api/admin/dock/scans', ['scans' => array_map(fn (array $s): array => $s + ['id' => (string) Str::uuid()], $scans)])
            ->assertOk()->json('data');
    }

    private function billet(string $nom = 'Awa Ouédraogo'): Ticket
    {
        $user = User::factory()->create(['first_name' => Str::before($nom, ' '), 'last_name' => Str::after($nom, ' '), 'name' => $nom]);

        return Ticket::factory()->create(['user_id' => $user->id, 'voyage_instance_id' => $this->depart->id, 'statut' => StatutTicket::Payer, 'is_my_ticket' => true, 'date' => today()->addDay()]);
    }

    private function bagage(array $pieces = ['Valise', 'Sac'], float $poids = 30): Bagage
    {
        $reglages = app(CompagnieSettingService::class);
        $reglages->set($this->compagnie, CompagnieSettingKey::BAGAGE_GRATUIT_KG, 20);
        $reglages->set($this->compagnie, CompagnieSettingKey::PRIX_KG_SUPPLEMENTAIRE, 150);

        return app(BagageService::class)->enregistrer($this->guichetier, $this->billet(), $pieces, $poids);
    }

    public function test_un_lot_renvoye_n_agit_qu_une_fois(): void
    {
        $sortie = $this->sortie();
        $colis = $this->enregistrer();
        $scan = ['id' => (string) Str::uuid(), 'type' => 'load', 'code' => 'COLIS:'.$colis->code, 'shipment_id' => $sortie->id];

        $premier = $this->scans($this->chargeur, $scan, ['type' => 'load', 'code' => 'ZZZ000000', 'shipment_id' => $sortie->id]);
        $this->assertSame(['ok', 'refused'], array_column($premier, 'status'));
        $this->assertSame(['loaded', $colis->code], [$premier[0]['result'], $premier[0]['parcel']['code']]);
        $this->assertEquals($premier[0], $this->scans($this->chargeur, $scan)[0]);
        $this->assertSame(1, $colis->evenements()->where('statut', StatutColis::Embarque)->count());

        // Le même identifiant ne donne rien à un autre agent.
        $this->assertSame('refused', $this->scans($this->bagagiste, $scan)[0]['status']);
    }

    public function test_une_journee_sans_reseau_arrive_dans_l_ordre(): void
    {
        $sortie = $this->sortie();
        [$a, $b] = [$this->enregistrer(), $this->enregistrer()];
        $geste = fn (string $type, $colis): array => ['type' => $type, 'code' => $colis->code, 'shipment_id' => $sortie->id];
        $this->assertSame(['ok', 'ok', 'ok'], array_column($this->scans($this->chargeur, $geste('load', $a), $geste('load', $b), $geste('unload', $b)), 'status'));
        $this->envois()->terminerSortie($sortie, $this->chargeur);

        $arrivee = $this->scans($this->bagagiste, ['type' => 'receive', 'code' => $a->code, 'station_id' => $this->bobo->id]);
        $this->assertSame(['ok', 'arrived'], [$arrivee[0]['status'], $arrivee[0]['result']]);
        $this->assertSame(StatutColis::Enregistre, $b->fresh()->statut);

        // Un droit absent est un refus définitif, pas une panne à renvoyer sans fin.
        $this->assertSame('refused', $this->scans($this->guichetier, $geste('load', $b))[0]['status']);
    }

    public function test_une_panne_ne_marque_pas_le_scan_comme_traite(): void
    {
        $colis = $this->enregistrer();
        $scan = ['id' => (string) Str::uuid(), 'type' => 'receive', 'code' => $colis->code, 'station_id' => $this->bobo->id];
        $this->mock(\App\Services\Colis\ColisEnvoiService::class)->shouldReceive('recevoir')->andThrow(new \RuntimeException('base indisponible'));

        $this->assertSame('retry', $this->scans($this->bagagiste, $scan)[0]['status']);
        $this->assertSame(0, ScanHorsLigne::count());
    }

    public function test_les_vieux_scans_s_effacent(): void
    {
        foreach ([40, 1] as $jours) {
            (new ScanHorsLigne(['id' => (string) Str::uuid(), 'user_id' => $this->chargeur->id, 'reponse' => ['status' => 'ok']]))->forceFill(['created_at' => now()->subDays($jours)])->save();
        }
        $this->artisan('model:prune', ['--model' => [ScanHorsLigne::class]]);
        $this->assertSame(1, ScanHorsLigne::count());
    }

    public function test_le_supplement_entre_en_caisse_et_la_franchise_vaut_pour_tout_le_billet(): void
    {
        $bagage = $this->bagage();
        $this->assertSame([10.0, 1500], [$bagage->poids_facture, $bagage->montant]);
        $this->assertSame(1500, $this->caisse->totalBagages());

        // Deuxième pesée du même passager : la franchise est déjà consommée.
        $suite = app(BagageService::class)->enregistrer($this->guichetier, $bagage->ticket, ['Carton'], 5);
        $this->assertSame(750, $suite->montant);

        app(BagageService::class)->annuler($suite, $this->guichetier, 'Le passager renonce');
        $this->assertSame(1500, $this->caisse->fresh()->totalBagages());
    }

    public function test_l_agent_charge_puis_rend_les_bagages(): void
    {
        [$valise, $sac] = $this->bagage()->pieces()->get()->all();
        Sanctum::actingAs($this->chargeur);
        $this->getJson('/api/admin/parcels/summary')->assertJsonPath('data.can_scan_luggage', true);
        $this->getJson('/api/admin/luggage/trips?direction=out')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.total', 2)->assertJsonPath('data.0.done', 0);

        $charge = $this->scans($this->chargeur, ['type' => 'bag_load', 'code' => 'BAGAGE:'.$valise->code, 'trip_id' => $this->depart->id],
            ['type' => 'bag_load', 'code' => $valise->code, 'trip_id' => $this->depart->id]);
        $this->assertSame(['ok', 'refused'], array_column($charge, 'status'));
        $this->assertSame('1 sur 2', $charge[0]['bag']['position']);

        Sanctum::actingAs($this->bagagiste);
        $this->getJson('/api/admin/luggage/trips/'.$this->depart->id.'?direction=in')->assertOk()->assertJsonCount(2, 'data.bags')->assertJsonPath('data.bags.0.step', 'charge');
        $rendu = $this->scans($this->bagagiste, ['type' => 'bag_return', 'code' => $valise->code], ['type' => 'bag_return', 'code' => $sac->code]);
        $this->assertSame(['ok', 'refused'], array_column($rendu, 'status'));
        $this->assertSame(BagageException::NON_CHARGE, $rendu[1]['reason']);
        $this->assertSame('ok', $this->scans($this->bagagiste, ['type' => 'bag_return', 'code' => $sac->code, 'force' => true])[0]['status']);
        $this->assertSame('remis', $sac->fresh()->etape());
    }

    public function test_un_bagage_ne_part_pas_dans_un_autre_car(): void
    {
        $piece = $this->bagage()->pieces()->first();
        $autre = $this->car($this->ouaga, $this->bobo);
        $refus = $this->scans($this->chargeur, ['type' => 'bag_load', 'code' => $piece->code, 'trip_id' => $autre->id])[0];
        $this->assertSame('refused', $refus['status']);
        $this->assertStringContainsString('ne part pas dans ce car', $refus['message']);
    }

    public function test_les_ecrans_et_l_etiquette_des_bagages(): void
    {
        $billet = $this->billet('Mariam Sanou');
        $this->actingAs($this->guichetier);
        Livewire::test(BagageEnregistrement::class)->set('recherche', $billet->numero_ticket)->call('chercher')->assertSet('ticketId', $billet->id)
            ->set('descriptions', ['Valise rouge'])->set('poids', '12')->call('enregistrer', 0)->assertHasNoErrors();
        $bagage = Bagage::sole();
        Livewire::test(BagagesManager::class)->set('search', 'Mariam')->assertSee($bagage->pieces()->first()->codeLisible());
        $this->assertStringStartsWith('%PDF', $this->get(route('panel.compagnie.bagages.print', $bagage))->assertOk()->getContent());
    }
}
