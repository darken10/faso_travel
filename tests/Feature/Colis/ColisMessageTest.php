<?php

namespace Tests\Feature\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutCaisse;
use App\Enums\StatutColis;
use App\Livewire\Compagnie\Colis\ColisRetraits;
use App\Models\Colis\Colis;
use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\User;
use App\Services\Colis\ColisMessageService;
use App\Services\Colis\ColisService;
use App\Services\Compagnie\CompagnieSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ColisMessageTest extends TestCase
{
    use RefreshDatabase;

    private Colis $colis;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.nexora' => ['url' => 'https://nexora.test', 'key' => 'cle', 'modeles' => ['colis_arrive_destinataire' => 'colis-arrive', 'colis_arrive_expediteur' => null]]]);

        $compagnie = Compagnie::factory()->create(['name' => 'Étoile Transport']);
        $agent = User::factory()->create(['compagnie_id' => $compagnie->id]);
        $this->colis = Colis::create([
            'code' => 'BOB482913', 'code_retrait' => '654321', 'compagnie_id' => $compagnie->id, 'user_id' => $agent->id,
            'gare_depart_id' => Gare::factory()->create(['compagnie_id' => $compagnie->id])->id,
            'gare_arrivee_id' => Gare::factory()->create(['compagnie_id' => $compagnie->id, 'name' => 'Gare de Bobo'])->id,
            'caisse_id' => Caisse::create(['user_id' => $agent->id, 'compagnie_id' => $compagnie->id, 'montant_ouverture' => 0, 'statut' => StatutCaisse::Ouverte, 'opened_at' => now()])->id,
            'statut' => StatutColis::Arrive, 'expediteur_nom' => 'Awa', 'expediteur_telephone' => '22670112233',
            'destinataire_nom' => 'Issa', 'destinataire_telephone' => '22676000000', 'description' => 'Carton', 'montant' => 1000,
        ]);
    }

    private function annoncer(array $roles = ['destinataire', 'expediteur']): int
    {
        $service = app(ColisMessageService::class);
        $service->annoncerArrivee([$this->colis], $roles);

        return $service->envoyerEnAttente();
    }

    private function activerWhatsapp(): void
    {
        app(CompagnieSettingService::class)->set($this->colis->compagnie_id, CompagnieSettingKey::NOTIF_WHATSAPP_ACTIVE, true);
    }

    private function accepter(): void
    {
        Http::fake(['nexora.test/api/v1/messages' => fn () => Http::response(['id' => (string) Str::uuid(), 'status' => 'ACCEPTED'], 202)]);
    }

    public function test_les_deux_personnes_recoivent_sms_et_whatsapp(): void
    {
        $this->accepter();
        $this->activerWhatsapp();

        $this->assertSame(4, $this->annoncer());

        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Nexora-Api-Key', 'cle') && $r['channel'] === 'SMS' && $r['to'] === '+22676000000'
            && str_contains($r['body'], '654321') && str_starts_with($r['body'], 'Etoile Transport') && strlen($r['body']) <= 160);
        // Le code de retrait ne va qu'au destinataire.
        Http::assertSent(fn (Request $r) => $r['channel'] === 'SMS' && $r['to'] === '+22670112233' && ! str_contains($r['body'], '654321'));
        Http::assertSent(fn (Request $r) => $r['channel'] === 'WHATSAPP' && $r['to'] === '+22676000000' && $r['templateCode'] === 'colis-arrive' && $r['variables']['code_retrait'] === '654321');
        Http::assertSent(fn (Request $r) => $r['channel'] === 'WHATSAPP' && $r['to'] === '+22670112233' && str_contains($r['body'], 'BOB 482 913'));
    }

    public function test_l_arrivee_n_est_annoncee_que_sur_demande_et_au_destinataire_d_abord(): void
    {
        $this->accepter();
        $this->assertSame(0, app(ColisMessageService::class)->envoyerEnAttente());

        $agent = User::factory()->avecRole('compagnie_admin')->create(['compagnie_id' => $this->colis->compagnie_id]);
        $this->actingAs($agent);
        Livewire::test(ColisRetraits::class)->assertSee('1 à prévenir')->call('prevenir');
        $this->assertSame(['destinataire'], $this->colis->messages()->pluck('role')->all());
        Livewire::test(ColisRetraits::class)->set('destinataires', false)->set('expediteurs', true)->call('prevenir')->call('prevenir');
        $this->assertSame(['destinataire', 'expediteur'], $this->colis->messages()->pluck('role')->all());
    }

    public function test_l_expediteur_apprend_tout_seul_que_le_colis_est_retire(): void
    {
        $this->accepter();
        $agent = User::factory()->avecRole('compagnie_admin')->create(['compagnie_id' => $this->colis->compagnie_id]);

        app(ColisService::class)->remettre($this->colis, $agent, 'Issa Traoré', '654321');
        app(ColisMessageService::class)->envoyerEnAttente();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['to'] === '+22670112233' && str_contains($r['body'], 'retire') && str_contains($r['body'], 'Issa Traore'));
    }

    public function test_un_message_accepte_ne_repart_pas(): void
    {
        $this->accepter();

        $this->assertSame(2, $this->annoncer());
        $this->assertSame(0, $this->annoncer());
        $this->assertSame(0, app(ColisMessageService::class)->relancer($this->colis));
        Http::assertSentCount(2);
    }

    public function test_une_panne_est_reessayee_trois_fois_avec_la_meme_cle(): void
    {
        Http::fake(['*' => Http::response(['code' => 'INTERNAL_ERROR'], 500)]);

        $this->annoncer();
        foreach (range(1, 4) as $_) {
            $this->artisan('colis:envoyer-messages')->assertSuccessful();
        }

        Http::assertSentCount(6);
        $this->assertCount(2, Http::recorded()->map(fn (array $p) => $p[0]->header('Idempotency-Key')[0])->unique());
    }

    public function test_un_refus_definitif_attend_une_relance_de_l_agent(): void
    {
        $refus = true;
        Http::fake(function () use (&$refus) {
            return $refus
                ? Http::response(['code' => 'CONFLICTING_STATE', 'message' => 'Aucune passerelle active.'], 409)
                : Http::response(['id' => (string) Str::uuid(), 'status' => 'ACCEPTED'], 202);
        });
        $this->annoncer();
        $this->artisan('colis:envoyer-messages');
        Http::assertSentCount(2);
        $this->assertSame('Aucune passerelle active.', $this->colis->messages()->first()->erreur);

        $refus = false;
        $this->assertSame(2, app(ColisMessageService::class)->relancer($this->colis));
    }

    public function test_l_etat_reel_est_releve_aupres_de_nexora(): void
    {
        $this->accepter();
        $this->annoncer();
        [$recu, $perdu] = $this->colis->messages()->get()->all();
        Http::fake([
            '*/messages/'.$recu->nexora_id => Http::response(['id' => $recu->nexora_id, 'status' => 'DELIVERED']),
            '*/messages/'.$perdu->nexora_id => Http::response(['id' => $perdu->nexora_id, 'status' => 'FAILED', 'lastError' => 'Numéro inconnu']),
        ]);

        $this->artisan('colis:envoyer-messages')->assertSuccessful();

        $this->assertSame('remis', $recu->fresh()->statut);
        $this->assertSame(['echec', 'Numéro inconnu'], [$perdu->fresh()->statut, $perdu->fresh()->erreur]);
    }

    public function test_sans_nexora_ou_canal_desactive_rien_n_est_prepare(): void
    {
        Http::fake();
        app(CompagnieSettingService::class)->set($this->colis->compagnie_id, CompagnieSettingKey::NOTIF_SMS_ACTIVE, false);
        $this->annoncer();
        app(CompagnieSettingService::class)->set($this->colis->compagnie_id, CompagnieSettingKey::NOTIF_SMS_ACTIVE, true);
        config(['services.nexora.key' => null]);
        $this->annoncer();

        $this->assertSame(0, $this->colis->messages()->count());
        Http::assertNothingSent();
    }
}
