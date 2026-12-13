<?php

namespace Tests\Feature\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisMessage;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\Caisse;
use App\Models\Finance\Depense;
use App\Services\Colis\ColisActiviteService;
use App\Services\Colis\ColisClientService;
use App\Services\Colis\ColisGardeService;
use App\Services\Colis\ColisMessageService;
use App\Services\Colis\ColisPerteService;
use App\Services\Colis\ColisPieceService;
use App\Services\Colis\ColisService;
use App\Services\Compagnie\CompagnieSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SceneColis;
use Tests\TestCase;

/** Ce qui arrive à un colis qui ne suit pas le chemin ordinaire : il attend, ou il est perdu. */
class SuiviColisTest extends TestCase
{
    use RefreshDatabase;
    use SceneColis;

    private function regler(CompagnieSettingKey $cle, int|bool $valeur): void
    {
        app(CompagnieSettingService::class)->set($this->compagnie, $cle, $valeur);
    }

    private function caisseBobo(): Caisse
    {
        return Caisse::withoutGlobalScopes()->where('user_id', $this->guichetBobo->id)->sole();
    }

    private function manquant(): Colis
    {
        $envoi = $this->sortie();
        $colis = $this->envois()->charger($envoi, $this->enregistrer(), $this->chargeur);
        $this->envois()->terminerSortie($envoi->fresh(), $this->chargeur);
        $this->envois()->terminerArrivee($envoi->fresh(), $this->bagagiste);

        return $colis->fresh();
    }

    public function test_la_garde_commence_apres_les_jours_gratuits_et_s_encaisse_a_la_remise(): void
    {
        $this->regler(CompagnieSettingKey::COLIS_GARDE_JOURS_GRATUITS, 7);
        $this->regler(CompagnieSettingKey::COLIS_GARDE_PRIX_JOUR, 200);
        $colis = $this->arrive();
        $garde = app(ColisGardeService::class);

        $colis->forceFill(['arrive_at' => now()->subDays(7)])->save();
        $this->assertSame(0, $garde->due($colis)['montant']);

        $colis->forceFill(['arrive_at' => now()->subDays(10)])->save();
        $this->assertSame(['jours' => 3, 'prix_jour' => 200, 'montant' => 600], $garde->due($colis));

        $service = app(ColisService::class);
        $this->refus(fn () => $service->remettre($colis, $this->guichetBobo, 'Issa', $colis->code_retrait, null, 400), 'ont changé');

        $avant = $this->caisseBobo()->calculerMontantAttendu();
        $remis = $service->remettre($colis, $this->guichetBobo, 'Issa', $colis->code_retrait, null, 600);
        $this->assertSame(600, $remis->frais_garde);
        $this->assertEquals($avant + 600, $this->caisseBobo()->calculerMontantAttendu());
    }

    public function test_un_responsable_peut_offrir_la_garde(): void
    {
        $this->regler(CompagnieSettingKey::COLIS_GARDE_PRIX_JOUR, 200);
        $colis = $this->arrive();
        $service = app(ColisService::class);
        $this->refus(fn () => $service->offrirGarde($colis, $this->guichetBobo, 'Geste commercial'), 'pas de frais de garde');

        $colis->forceFill(['arrive_at' => now()->subDays(20)])->save();
        $offert = $service->offrirGarde($colis, $this->guichetBobo, 'Geste commercial');

        $this->assertSame(0, app(ColisGardeService::class)->due($offert)['montant']);
        $this->assertSame(0, (int) $service->remettre($offert, $this->guichetBobo, 'Issa', $colis->code_retrait)->frais_garde);
    }

    public function test_un_colis_perdu_est_dedommage_une_seule_fois(): void
    {
        $perte = app(ColisPerteService::class);
        $colis = $this->manquant();
        $this->assertSame(StatutColis::Manquant, $colis->statut);

        // Au plus la valeur déclarée (20 000) et le prix de l'envoi (2 500).
        $this->refus(fn () => $perte->declarer($colis, $this->guichetBobo, 'Introuvable après enquête', 22501), 'ne peut pas dépasser');
        $perdu = $perte->declarer($colis, $this->guichetBobo, 'Introuvable après enquête', 4000);
        $this->assertSame(StatutColis::Perdu, $perdu->statut);

        $payer = fn () => $perte->payer($perdu, $this->guichetBobo, 'Awa Ouédraogo', 'cnib', 'B 123 4567');
        $avant = $this->caisseBobo()->calculerMontantAttendu();
        $payer();

        $this->assertEquals($avant - 4000, $this->caisseBobo()->calculerMontantAttendu());
        $this->assertSame(4000, (int) Depense::withoutGlobalScopes()->where('compagnie_id', $this->compagnie->id)->sum('montant'));
        $this->refus($payer, 'déjà été versé');
        $this->refus(fn () => $perte->retablir($perdu, $this->guichetBobo, 'Retrouvé au dépôt'), 'déjà été dédommagé');
    }

    public function test_la_caisse_ne_verse_pas_ce_qu_elle_n_a_pas_et_une_erreur_se_corrige(): void
    {
        $perte = app(ColisPerteService::class);
        $perdu = $perte->declarer($this->manquant(), $this->guichetBobo, 'Introuvable après enquête', 20000);

        $this->refus(fn () => $perte->payer($perdu, $this->guichetBobo, 'Awa', 'cnib', 'B1234567'), 'pas assez');
        $this->assertSame(0, Depense::withoutGlobalScopes()->count());

        $this->assertSame(StatutColis::Manquant, $perte->retablir($perdu, $this->guichetBobo, 'Retrouvé au dépôt')->statut);
    }

    public function test_les_relances_suivent_l_anciennete_et_s_arretent_a_trois(): void
    {
        config(['services.nexora' => ['url' => 'https://nexora.test', 'key' => 'cle', 'modeles' => []]]);
        Http::fake();
        $service = app(ColisMessageService::class);
        $colis = $this->arrive();
        $relances = fn (): array => ColisMessage::where('colis_id', $colis->id)->where('canal', 'sms')
            ->where('evenement', 'like', ColisMessage::RELANCE.'%')->orderBy('id')->get()->map(fn (ColisMessage $m) => $m->evenement.' '.$m->role)->all();

        $service->relancerNonRetires();
        $this->assertSame([], $relances());

        $colis->forceFill(['arrive_at' => now()->subDays(3)])->save();
        $service->relancerNonRetires();
        $service->relancerNonRetires();
        $this->assertSame([ColisMessage::RELANCE.'1 destinataire'], $relances());

        $colis->forceFill(['arrive_at' => now()->subDays(40)])->save();
        $service->relancerNonRetires();
        $service->relancerNonRetires();
        $this->assertSame([ColisMessage::RELANCE.'1 destinataire', ColisMessage::RELANCE.'3 destinataire', ColisMessage::RELANCE.'3 expediteur'], $relances());
    }

    public function test_un_client_connu_se_retrouve_par_son_numero(): void
    {
        $clients = app(ColisClientService::class);
        $this->enregistrer();

        $this->assertNull($clients->expediteur($this->guichetier, '70 11'));
        $this->assertSame('Awa Ouédraogo', $clients->expediteur($this->guichetier, '+226 70112233')['nom']);
        $this->assertSame('Issa Traoré', $clients->destinatairesHabituels($this->guichetier, '70112233')->sole()['nom']);

        // Une autre compagnie n'en sait rien.
        $ailleurs = $this->agent('guichetier', $this->ouaga, Compagnie::factory()->create());
        $this->assertNull($clients->expediteur($ailleurs, '70112233'));
    }

    public function test_les_photos_de_piece_s_effacent_et_la_preuve_reste(): void
    {
        Storage::fake('local');
        $this->regler(CompagnieSettingKey::COLIS_PIECE_CONSERVATION_JOURS, 90);
        $colis = $this->arrive();
        app(ColisService::class)->remettre($colis, $this->guichetBobo, 'Issa', null, ['type' => 'cnib', 'numero' => 'B1234567', 'nom' => 'Traoré', 'prenoms' => 'Issa', 'date_naissance' => '1990-04-12']);
        Storage::disk('local')->put('pieces/recto.jpg', 'image');
        $colis->piece()->first()->update(['photo_recto' => 'pieces/recto.jpg']);

        $this->assertSame(0, app(ColisPieceService::class)->effacerAnciennes());

        $colis->fresh()->forceFill(['retire_at' => now()->subDays(91)])->save();
        $this->assertSame(1, app(ColisPieceService::class)->effacerAnciennes());
        $piece = $colis->piece()->first();
        Storage::disk('local')->assertMissing('pieces/recto.jpg');
        $this->assertNull($piece->photo_recto);
        $this->assertNull($piece->date_naissance);
        $this->assertSame('B1234567', $piece->numero);
        $this->assertSame(0, app(ColisPieceService::class)->effacerAnciennes());
    }

    public function test_l_activite_range_l_argent_dans_la_gare_qui_l_a_recu(): void
    {
        $this->enregistrer();
        $colis = $this->arrive();
        app(ColisService::class)->remettre($colis, $this->guichetBobo, 'Issa', $colis->code_retrait);
        $activite = fn (array $gares): array => app(ColisActiviteService::class)->periode($this->compagnie->id, $gares, now()->startOfDay(), now()->endOfDay());

        $tout = $activite([]);
        $this->assertSame([2, 5000, 1], [$tout['deposes'], $tout['recettes'], $tout['retires']]);
        $bobo = $activite([$this->bobo->id]);
        $this->assertSame([0, 0, 1], [$bobo['deposes'], $bobo['recettes'], $bobo['retires']]);
        $this->assertSame(2, $tout['par_gare']->sole()['nombre']);
    }
}
