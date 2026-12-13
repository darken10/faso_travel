<?php

namespace Tests\Feature\Api;

use App\Enums\StatutTicket;
use App\Events\PayementEffectuerEvent;
use App\Events\SendClientTicketByMailEvent;
use App\Models\Finance\PromoCode;
use App\Models\Ticket\Payement;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AchatGroupeTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private VoyageInstance $voyage;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([PayementEffectuerEvent::class, SendClientTicketByMailEvent::class]);
        config(['services.orange_money.simulation' => true]);

        $this->voyage = VoyageInstance::factory()->create([
            'date' => now()->addDays(2)->toDateString(), 'heure' => '08:00:00', 'nb_place' => 10, 'prix' => 5000,
        ]);
        $this->client = User::factory()->create();
        Sanctum::actingAs($this->client);
    }

    private function tiers(int $siege, string $prenom = 'Issa'): array
    {
        return ['seat_number' => $siege, 'is_for_self' => false, 'first_name' => $prenom, 'last_name' => 'Exemple', 'sexe' => 'Homme', 'lien_relation' => 'Enfant', 'phone' => '70 00 00 00'];
    }

    private function acheter(array $passagers, array $plus = [])
    {
        return $this->postJson('/api/v2/payement/orange-money/group', $plus + [
            'phone_number' => '70000000', 'otp' => '123456', 'trip_id' => $this->voyage->id,
            'trip_type' => 'one-way', 'passengers' => $passagers,
        ]);
    }

    public function test_un_seul_paiement_cree_un_billet_par_passager(): void
    {
        $this->acheter([['seat_number' => 3, 'is_for_self' => true], $this->tiers(4), $this->tiers(5, 'Fati')], ['expected_total' => 15000])
            ->assertOk()
            ->assertJsonPath('data.montant', 15000)
            ->assertJsonCount(3, 'data.ticket_ids');

        $billets = Ticket::where('voyage_instance_id', $this->voyage->id)->orderBy('numero_chaise')->get();
        $this->assertSame([3, 4, 5], $billets->pluck('numero_chaise')->all());
        $this->assertTrue($billets->every(fn ($b) => $b->statut === StatutTicket::Payer && $b->user_id === $this->client->id));
        $this->assertSame(3, $billets->pluck('code_qr')->unique()->count());
        $this->assertSame(1, Payement::distinct()->count('trans_id'));
        $this->assertSame(15000, (int) Payement::sum('montant'));
        $this->assertSame(150, $this->client->fresh()->loyalty_points);
    }

    public function test_le_paiement_est_confirme_par_une_seule_notification_push(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => []])]);
        $this->client->pushTokens()->create(['token' => 'ExponentPushToken[test]', 'platform' => 'android']);

        $this->acheter([$this->tiers(4), $this->tiers(5, 'Fati')])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r[0]['title'] === 'Paiement confirmé'
            && str_starts_with($r[0]['body'], 'Vos 2 tickets') && str_contains($r[0]['body'], '10 000 XOF')
            && $r[0]['data']['type'] === 'purchase_confirmed');
        $this->assertSame(1, $this->client->notifications()->count());
    }

    public function test_un_siege_deja_pris_ne_debite_personne(): void
    {
        config(['services.orange_money.simulation' => false, 'services.orange_money.api_url' => 'https://om.test']);
        Http::fake();
        Ticket::factory()->create(['voyage_instance_id' => $this->voyage->id, 'numero_chaise' => 4, 'statut' => StatutTicket::Payer]);

        $this->acheter([$this->tiers(3), $this->tiers(4)])->assertStatus(409)->assertJsonPath('success', false);

        Http::assertNothingSent();
        $this->assertSame(1, Ticket::count());
    }

    public function test_un_paiement_refuse_libere_les_sieges_et_le_code_promo(): void
    {
        config(['services.orange_money.simulation' => false, 'services.orange_money.api_url' => 'https://om.test']);
        Http::fake(['*' => Http::response(['status' => 'FAILED'])]);
        $promo = $this->promo();

        $this->acheter([$this->tiers(3), $this->tiers(4)], ['promo_code' => 'FAMILLE'])->assertStatus(422);

        $this->assertSame(0, Ticket::where('statut', '!=', StatutTicket::Annuler)->count());
        $this->assertSame(0, Payement::count());
        $this->assertSame(0, $promo->fresh()->used_count);
    }

    public function test_le_fournisseur_recoit_le_montant_total(): void
    {
        config(['services.orange_money.simulation' => false, 'services.orange_money.api_url' => 'https://om.test']);
        Http::fake(['*' => Http::response(['status' => 'SUCCESS', 'transaction_id' => 'OM-1'])]);

        $this->acheter([$this->tiers(1), $this->tiers(2)])->assertOk()->assertJsonPath('data.transaction_id', 'OM-1');

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['amount'] === 10000);
    }

    public function test_la_reduction_est_appliquee_une_fois_et_repartie(): void
    {
        $promo = $this->promo();

        $this->acheter([$this->tiers(1), $this->tiers(2), $this->tiers(3)], ['promo_code' => 'famille', 'expected_total' => 14000])
            ->assertOk()->assertJsonPath('data.montant', 14000);

        $this->assertSame(1000, (int) Ticket::sum('reduction'));
        $this->assertSame(14000, (int) Payement::sum('montant'));
        $this->assertSame(1, $promo->fresh()->used_count);
    }

    public function test_un_montant_affiche_perime_est_refuse(): void
    {
        $this->acheter([$this->tiers(1)], ['expected_total' => 4000])->assertStatus(409);
        $this->assertSame(0, Ticket::count());
    }

    public function test_les_demandes_incoherentes_sont_refusees(): void
    {
        $soi = fn (int $s) => ['seat_number' => $s, 'is_for_self' => true];
        $this->acheter([$soi(1), $soi(2)])->assertStatus(422);
        $this->acheter([$this->tiers(1), $this->tiers(1)])->assertStatus(422);
        $this->acheter([['seat_number' => 1, 'is_for_self' => false]])->assertStatus(422);
        $this->acheter(array_map(fn ($i) => $this->tiers($i), range(1, 9)))->assertStatus(422);
        $this->acheter([$this->tiers(11)])->assertStatus(422);
        $this->assertSame(0, Ticket::count());
    }

    public function test_un_voyage_parti_n_est_plus_vendu(): void
    {
        $this->voyage->update(['date' => now()->subDay()->toDateString()]);
        $this->acheter([$this->tiers(1)])->assertStatus(409);
    }

    public function test_le_code_promo_est_verifie_sur_le_montant_du_groupe(): void
    {
        $this->promo();
        $this->postJson('/api/v2/promo/validate', ['code' => 'FAMILLE', 'trip_id' => $this->voyage->id, 'passengers' => 3])
            ->assertOk()->assertJsonPath('final', 14000);
    }

    private function promo(): PromoCode
    {
        return PromoCode::create([
            'compagnie_id' => $this->voyage->voyage->compagnie_id, 'code' => 'FAMILLE', 'type' => 'montant',
            'valeur' => 1000, 'active' => true, 'used_count' => 0,
        ]);
    }
}
