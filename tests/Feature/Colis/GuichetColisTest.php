<?php

namespace Tests\Feature\Colis;

use App\Editions\EditionBordereau;
use App\Editions\EditionCaisse;
use App\Editions\EditionRecapitulatif;
use App\Enums\CompagnieSettingKey;
use App\Enums\StatutBordereauRecap;
use App\Enums\StatutBordereauVersement;
use App\Enums\StatutCaisse;
use App\Enums\StatutColis;
use App\Livewire\Compagnie\Caisse\BordereauxVersement;
use App\Livewire\Compagnie\Caisse\DetailCaisse;
use App\Livewire\Compagnie\Caisse\GestionCaisse;
use App\Livewire\Compagnie\Colis\ColisEnregistrement;
use App\Livewire\Compagnie\Colis\ColisRetraits;
use App\Livewire\Compagnie\Colis\ColisShow;
use App\Models\Finance\BordereauVersement;
use App\Models\Finance\Caisse;
use App\Models\Finance\Recette;
use App\Models\User;
use App\Services\BordereauRecapService;
use App\Services\BordereauVersementService;
use App\Services\Colis\ColisCaisseService;
use App\Services\Colis\ColisService;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Edition\EditionService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\SceneColis;
use Tests\TestCase;

/** Le guichet colis : caisse ouverte, dépôts et remises, caisse fermée, bordereau, versement. */
class GuichetColisTest extends TestCase
{
    use RefreshDatabase;
    use SceneColis;

    private function caisseDe(User $agent): Caisse
    {
        return Caisse::withoutGlobalScopes()->where('user_id', $agent->id)->latest('id')->first();
    }

    private function circuit(string $circuit): void
    {
        app(CompagnieSettingService::class)->set($this->compagnie, CompagnieSettingKey::CIRCUIT_VERSEMENT, $circuit);
    }

    private function bordereau(): BordereauVersement
    {
        $this->enregistrer();
        $caisse = $this->caisse->fresh();
        $caisse->update(['statut' => StatutCaisse::Fermee, 'montant_fermeture' => 7500, 'montant_attendu' => 7500, 'closed_at' => now()]);

        return app(BordereauVersementService::class)->emettre($caisse, $this->guichetier);
    }

    private function impossible(callable $geste, string $message): void
    {
        try {
            $geste();
        } catch (DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('Un refus était attendu : '.$message);
    }

    public function test_sans_caisse_ouverte_le_guichet_ne_remet_rien(): void
    {
        $colis = $this->arrive();
        $this->caisseDe($this->guichetBobo)->update(['statut' => StatutCaisse::Fermee]);

        $this->refus(fn () => app(ColisService::class)->remettre($colis, $this->guichetBobo, 'Issa', $colis->code_retrait), 'Ouvrez votre caisse');
        $this->actingAs($this->guichetBobo);
        Livewire::test(ColisShow::class, ['colis' => (string) $colis->id])->assertSee('la remise figure sur votre bordereau');
        Livewire::test(ColisRetraits::class)->assertSee('Votre caisse est fermée');

        // La direction ne tient pas de caisse : elle n'est pas bloquée.
        $remis = app(ColisService::class)->remettre($colis, $this->agent('compagnie_dg', $this->bobo), 'Issa', $colis->code_retrait);
        $this->assertSame(StatutColis::Retire, $remis->statut);
    }

    public function test_la_caisse_rend_compte_des_colis_et_du_stock_de_la_gare(): void
    {
        Caisse::withoutGlobalScopes()->update(['opened_at' => now()->subHours(4)]);
        $this->travel(-3)->hours();
        $annule = $this->enregistrer(['description' => 'Sac de mil']);
        $this->enregistrer();
        $colis = $this->arrive();
        app(ColisService::class)->annuler($annule, $this->guichetier, 'Le client renonce');
        $this->travel(1)->hours();
        app(ColisService::class)->remettre($colis, $this->guichetBobo, 'Issa Traoré', null, ['numero' => 'B1234567']);

        $ouaga = app(ColisCaisseService::class)->activite($this->caisse->fresh());
        $this->assertSame(['Dépôt' => 3, 'Annulation' => 1], $ouaga['operations']->countBy('operation')->all());
        $this->assertSame([3, 1], array_column($ouaga['resume'], 'nombre'));
        // L'argent des opérations est celui de la caisse : les 2 500 F du colis annulé sont rendus.
        $this->assertSame($this->caisse->totalVentes(), $ouaga['operations']->sum('montant'));
        $this->assertSame(['libelle' => 'À envoyer', 'debut' => 0, 'entrees' => 3, 'sorties' => 1, 'autres' => -1, 'fin' => 1], $ouaga['stocks'][0]);

        $bobo = app(ColisCaisseService::class)->activite($this->caisseDe($this->guichetBobo));
        $this->assertTrue($bobo['operations']->sole()['sans_code']);
        $this->assertStringContainsString('sans code', $bobo['resume'][0]['detail']);
        $this->assertSame(['entrees' => 1, 'sorties' => 1, 'fin' => 0], array_intersect_key($bobo['stocks'][1], ['entrees' => 0, 'sorties' => 0, 'fin' => 0]));
    }

    public function test_la_journee_se_termine_par_un_bordereau_avec_billetage(): void
    {
        $this->actingAs($this->guichetier);
        $colis = $this->enregistrer();
        Livewire::test(ColisEnregistrement::class)->assertSee('Caisse ouverte');

        Livewire::test(GestionCaisse::class)->assertSee('Colis déposés')
            ->set('montant_fermeture', 7500)->set('billetage.5000', 1)->call('fermerCaisse')->assertHasErrors('montant_fermeture')
            ->set('billetage.2000', 1)->set('billetage.500', 1)->call('fermerCaisse')->assertHasNoErrors()
            ->assertRedirect(route('panel.compagnie.caisse.detail', $this->caisse));

        Livewire::test(DetailCaisse::class, ['caisse' => $this->caisse->fresh()])->assertSee($colis->codeLisible())->assertSee('Colis déposés')
            ->call('emettreBordereau')->assertHasNoErrors();
        $bordereau = BordereauVersement::sole();

        $edition = EditionBordereau::depuis(['id' => $bordereau->id], $this->compagnie);
        $html = view($edition->vue(), $edition->donnees() + ['entete' => ['compagnie' => $this->compagnie, 'couleur' => '#1d4ed8'] + array_fill_keys(['logo', 'adresse', 'telephone', 'email', 'titre', 'reference', 'mention', 'auteur', 'qr'], '')])->render();
        foreach (['Activité colis', 'Colis déposés', 'Billetage', 'Détail des colis', $colis->codeLisible(), 'La direction financière', 'Colis présents à la gare'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
        // Le PDF complet se fabrique.
        $service = app(EditionService::class);
        $this->assertStringStartsWith('%PDF', $service->consulter($service->enregistrer($edition), $edition));
        $caisse = EditionCaisse::depuis(['id' => $this->caisse->id], $this->compagnie);
        $this->assertStringStartsWith('%PDF', $service->consulter($service->enregistrer($caisse), $caisse));
    }

    public function test_la_caisse_se_tient_dans_une_gare_de_l_agent(): void
    {
        $this->guichetier->syncGares([$this->ouaga->id => ['is_principale' => true], $this->bobo->id => ['is_principale' => false]]);
        $this->caisse->update(['statut' => StatutCaisse::Fermee]);
        $ailleurs = $this->gare('Koudougou');
        $this->actingAs($this->guichetier->fresh());

        Livewire::test(GestionCaisse::class)->assertSet('gare_id', $this->ouaga->id)
            ->set('gare_id', $ailleurs->id)->call('ouvrirCaisse')->assertHasErrors('gare_id')
            ->set('gare_id', $this->bobo->id)->call('ouvrirCaisse')->assertHasNoErrors();
        $this->assertSame([$this->bobo->id], $this->caisseDe($this->guichetier)->gareIds());
    }

    public function test_l_argent_passe_par_le_chef_de_caisse_puis_la_direction_financiere(): void
    {
        $this->circuit('chef_caisse_finance');
        [$chef, $finance, $comptable] = array_map(fn (string $r): User => $this->agent($r, $this->ouaga), ['chef_caisse', 'dsf_finance', 'comptable']);
        $bordereau = $this->bordereau();
        $service = app(BordereauVersementService::class);
        $this->assertSame('Versement à recevoir', $chef->notifications()->sole()->data['title']);
        $this->assertSame(0, $finance->notifications()->count());

        $this->impossible(fn () => $service->prendreEnCharge($bordereau, $finance, 7500), 'attend le chef de caisse');
        $this->actingAs($chef);
        Livewire::test(BordereauxVersement::class)->call('ouvrirAction', 'reception', $bordereau->id)->call('confirmerAction')->assertHasNoErrors()
            ->assertSee('Compté par le chef de caisse');

        $recaps = app(BordereauRecapService::class);
        $recap = $recaps->transmettre($chef, [$bordereau->id]);
        $this->assertSame('Transmis à la direction financière', $recap->statut->label($recap->circuit));
        $this->impossible(fn () => $recaps->comptabiliser($recap, $comptable, 7500), 'attend la direction financière');
        $recap = $recaps->comptabiliser($recap, $finance, 7500);
        $this->assertSame(StatutBordereauRecap::Comptabilise, $recap->statut);
        $this->assertSame(7500, (int) Recette::sole()->montant);

        $modele = EditionRecapitulatif::depuis(['id' => $recap->id], $this->compagnie);
        $edition = app(EditionService::class);
        $this->assertStringStartsWith('%PDF', $edition->consulter($edition->enregistrer($modele), $modele));
    }

    public function test_l_argent_va_droit_a_la_direction_financiere(): void
    {
        $this->circuit('finance_direct');
        $bordereau = $this->bordereau();
        $service = app(BordereauVersementService::class);

        $this->impossible(fn () => $service->comptabiliser($bordereau, $this->agent('comptable', $this->ouaga), 7500), 'attend la direction financière');
        $bordereau = $service->comptabiliser($bordereau, $this->agent('dsf_finance', $this->ouaga), 7500);
        $this->assertSame(StatutBordereauVersement::Comptabilise, $bordereau->statut);
    }

    public function test_un_recapitulatif_ne_melange_pas_deux_circuits(): void
    {
        $chef = $this->agent('chef_caisse', $this->ouaga);
        $service = app(BordereauVersementService::class);
        $ids = [];
        foreach (['chef_caisse', 'chef_caisse_finance'] as $circuit) {
            $this->circuit($circuit);
            $caisse = Caisse::create(['user_id' => $this->guichetier->id, 'compagnie_id' => $this->compagnie->id, 'montant_ouverture' => 0, 'montant_fermeture' => 0, 'montant_attendu' => 0, 'statut' => StatutCaisse::Fermee, 'opened_at' => now(), 'closed_at' => now()]);
            $ids[] = $service->prendreEnCharge($service->emettre($caisse, $this->guichetier), $chef, 0)->id;
        }
        $this->impossible(fn () => app(BordereauRecapService::class)->transmettre($chef, $ids), 'même circuit');
    }

    public function test_le_guichetier_colis_tient_son_guichet_sans_vendre_de_billets(): void
    {
        $agent = $this->agent('guichetier_colis', $this->ouaga);
        $this->actingAs($agent);

        $this->get(route('panel.compagnie.vente-ticket'))->assertForbidden();
        foreach (['dashboard', 'caisse', 'colis', 'colis.enregistrer', 'colis.retraits', 'bagages.enregistrer', 'bordereaux-versement', 'notifications'] as $page) {
            $this->get(route('panel.compagnie.'.$page))->assertOk();
        }
    }
}
