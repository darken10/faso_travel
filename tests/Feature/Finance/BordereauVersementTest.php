<?php

namespace Tests\Feature\Finance;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutBordereauRecap;
use App\Enums\StatutBordereauVersement;
use App\Enums\StatutCaisse;
use App\Livewire\Compagnie\Caisse\BordereauShow;
use App\Livewire\Compagnie\Caisse\BordereauxRecap;
use App\Livewire\Compagnie\Caisse\BordereauxVersement;
use App\Livewire\Compagnie\Caisse\DetailCaisse;
use App\Livewire\Compagnie\Caisse\GestionCaisse;
use App\Livewire\Compagnie\Caisse\RecapShow;
use App\Models\AuditLog;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\BordereauRecap;
use App\Models\Finance\BordereauVersement;
use App\Models\Finance\Caisse;
use App\Models\Finance\Recette;
use App\Models\User;
use App\Services\BordereauRecapService;
use App\Services\BordereauVersementService;
use App\Services\Compagnie\CompagnieSettingService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BordereauVersementTest extends TestCase
{
    use RefreshDatabase;

    private Compagnie $compagnie;

    private User $agent;

    private User $finance;

    private User $comptable;

    private BordereauVersementService $service;

    private BordereauRecapService $recaps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->compagnie = Compagnie::factory()->create();
        $this->agent = $this->compte('guichetier');
        $this->finance = $this->compte('dsf_finance');
        $this->comptable = $this->compte('comptable');
        $this->service = app(BordereauVersementService::class);
        $this->recaps = app(BordereauRecapService::class);
    }

    public function test_le_versement_passe_par_la_finance_puis_un_recapitulatif(): void
    {
        $bordereau = $this->service->emettre($this->caisse(), $this->agent);
        $this->assertSame(StatutBordereauVersement::Emis, $bordereau->statut);
        $this->assertMatchesRegularExpression('/^BV-\d{8}-\d{6}$/', $bordereau->numero);

        $bordereau = $this->service->prendreEnCharge($bordereau, $this->finance, 14400, 'Billet de 100 F manquant.');
        $this->assertSame(-100, $bordereau->ecartReception());

        $autre = $this->valide(10000);
        $recap = $this->recaps->transmettre($this->finance, [$bordereau->id, $autre->id], 'BC-1');
        $this->assertSame([24500, 24400], [$recap->montant_declare, $recap->montant_recu]);
        $this->assertSame(StatutBordereauVersement::TransmisComptabilite, $bordereau->refresh()->statut);

        $recap = $this->recaps->comptabiliser($recap, $this->comptable, 24400);
        $this->assertSame(StatutBordereauRecap::Comptabilise, $recap->statut);
        $this->assertSame(StatutBordereauVersement::Comptabilise, $bordereau->refresh()->statut);
        $this->assertSame(14400, $bordereau->montant_comptabilise);
        $this->assertSame(24400, (int) Recette::sole()->montant);
        $this->assertSame(
            ['caisse.bordereau.emit', 'caisse.bordereau.receive', 'caisse.bordereau.emit', 'caisse.bordereau.receive', 'caisse.bordereau.transfer', 'caisse.bordereau.account'],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_un_bordereau_rejete_revient_au_guichetier_puis_repart(): void
    {
        $bordereau = $this->service->emettre($this->caisse(), $this->agent);
        $bordereau = $this->service->rejeter($bordereau, $this->finance, 'Il manque un billet de 5 000 F.');

        $this->assertSame(StatutBordereauVersement::Rejete, $bordereau->statut);
        $this->assertSame('Bordereau à corriger', $this->agent->notifications()->sole()->data['title']);

        $bordereau = $this->service->corriger($bordereau, $this->agent, 9500, 'Montant recompté.', 'Billet de 5 000 F égaré.');
        $this->assertSame([StatutBordereauVersement::Emis, 9500, 2], [$bordereau->statut, $bordereau->montant_declare, $bordereau->version]);
        $this->assertEqualsCanonicalizing(['Versement à recevoir', 'Bordereau corrigé'], $this->finance->notifications()->get()->pluck('data.title')->all());
    }

    public function test_un_recapitulatif_rejete_rend_ses_bordereaux_et_garde_ses_montants(): void
    {
        $bordereau = $this->valide(14500);
        $recap = $this->recaps->rejeter($this->recaps->transmettre($this->finance, [$bordereau->id]), $this->comptable, 'Total à revoir.');
        $this->assertSame(StatutBordereauRecap::Rejete, $recap->statut);

        $bordereau = $this->service->prendreEnCharge($bordereau->refresh(), $this->finance, 14000, 'Recompté avec la comptabilité.');
        $nouveau = $this->recaps->transmettre($this->finance, [$bordereau->id], remplace: $recap);

        $this->assertSame($recap->id, $nouveau->remplace_id);
        $this->assertSame(14500, $recap->lignes()->sole()->montant_recu);
        $this->assertSame(14000, $nouveau->lignes()->sole()->montant_recu);
        $this->assertSame(0, Recette::count());
    }

    public function test_circuit_direct_sans_agent_financier(): void
    {
        app(CompagnieSettingService::class)->set($this->compagnie, CompagnieSettingKey::CIRCUIT_VERSEMENT, 'direct');
        $bordereau = $this->service->emettre($this->caisse(), $this->agent);

        // Le réglage change en route : ce bordereau garde le circuit de son émission.
        app(CompagnieSettingService::class)->set($this->compagnie, CompagnieSettingKey::CIRCUIT_VERSEMENT, 'finance');
        $this->assertEchoue(fn () => $this->service->prendreEnCharge($bordereau, $this->finance, 14500));

        $bordereau = $this->service->comptabiliser($bordereau, $this->comptable, 14500);
        $this->assertSame(StatutBordereauVersement::Comptabilise, $bordereau->statut);
        $this->assertSame(14500, (int) $bordereau->recette->montant);
    }

    public function test_les_controles_de_separation_et_de_justification(): void
    {
        $bordereau = $this->service->emettre($this->caisse(), $this->agent);
        $this->assertEchoue(fn () => $this->service->prendreEnCharge($bordereau, $this->agent, 14500), 'vendeur ne peut pas réceptionner');
        $this->assertEchoue(fn () => $this->service->prendreEnCharge($bordereau, $this->finance, 14000), 'note est obligatoire');
        $this->assertEchoue(fn () => $this->service->rejeter($bordereau, $this->finance, ' '), 'corriger');
        $this->assertEchoue(fn () => $this->service->comptabiliser($bordereau, $this->comptable, 14500), 'n’attend pas la comptabilité');
        $this->assertEchoue(fn () => $this->recaps->transmettre($this->finance, [$bordereau->id]), 'plus disponible');

        $this->service->prendreEnCharge($bordereau, $this->finance, 14500);
        $this->assertEchoue(fn () => $this->recaps->transmettre($this->compte('dsf_finance'), [$bordereau->id]), 'qui a compté');
        $recap = $this->recaps->transmettre($this->finance, [$bordereau->id]);
        $this->assertEchoue(fn () => $this->recaps->comptabiliser($recap, $this->finance, 14500), 'ne peut pas se prononcer');
        $this->assertEchoue(fn () => $this->service->rejeter($bordereau->refresh(), $this->finance, 'Trop tard.'), 'ne peut plus');
    }

    public function test_les_ecrans_du_circuit(): void
    {
        $bordereau = $this->service->emettre($this->caisse(), $this->agent);

        $this->actingAs($this->finance);
        Livewire::test(BordereauxVersement::class)->assertSee($bordereau->numero)->assertSee('Rejeter')
            ->call('ouvrirAction', 'reception', $bordereau->id)->call('confirmerAction')->assertHasNoErrors();
        Livewire::test(BordereauxRecap::class)->assertSet('choisis', [(string) $bordereau->id])->call('transmettre')->assertRedirect();
        $recap = BordereauRecap::sole();

        $this->actingAs($this->comptable);
        $this->get(route('panel.compagnie.bordereaux-recap.show', $recap))->assertOk()->assertSee($this->agent->name);
        Livewire::test(RecapShow::class, ['recap' => $recap->id])
            ->call('ouvrirAction', 'rejet')->set('note', '')->call('confirmerAction')->assertHasErrors('action')
            ->call('ouvrirAction', 'validation')->call('confirmerAction')->assertHasNoErrors();
        $this->assertSame(StatutBordereauRecap::Comptabilise, $recap->refresh()->statut);
    }

    public function test_un_guichetier_ne_voit_que_ses_bordereaux_et_ne_decide_de_rien(): void
    {
        $bordereau = $this->service->emettre($this->caisse(), $this->agent);
        $this->actingAs($this->compte('guichetier'));
        $this->get(route('panel.compagnie.bordereaux-versement.show', $bordereau))->assertForbidden();

        $this->actingAs($this->agent);
        Livewire::test(BordereauShow::class, ['bordereau' => $bordereau->id])->assertDontSee('Rejeter')
            ->call('ouvrirAction', 'reception', $bordereau->id)->assertForbidden();

        $this->actingAs(User::factory()->avecRole('comptable')->create(['compagnie_id' => Compagnie::factory()->create()->id]));
        $this->get(route('panel.compagnie.bordereaux-versement.show', $bordereau))->assertNotFound();
    }

    public function test_un_ecart_de_caisse_s_explique_et_figure_sur_le_bordereau(): void
    {
        $this->actingAs($this->agent);
        $caisse = Caisse::create(['user_id' => $this->agent->id, 'compagnie_id' => $this->compagnie->id, 'montant_ouverture' => 500, 'statut' => StatutCaisse::Ouverte, 'opened_at' => now()]);

        // En trop comme en moins.
        Livewire::test(GestionCaisse::class)->set('montant_fermeture', 400)->call('fermerCaisse')->assertHasErrors('motif_ecart')
            ->set('montant_fermeture', 700)->call('fermerCaisse')->assertHasErrors('motif_ecart')
            ->set('motif_ecart', 'Monnaie non réclamée par un client.')->call('fermerCaisse')->assertHasNoErrors();
        $bordereau = $this->service->emettre($caisse->refresh(), $this->agent);
        $this->assertSame('Monnaie non réclamée par un client.', $bordereau->motif_ecart);
        $this->assertStringContainsString('Monnaie non réclamée', view('exports.partials.bordereau-corps', ['bordereau' => $bordereau, 'ventes' => collect(), 'sorties' => collect(), 'activite' => ['operations' => collect(), 'resume' => [], 'stocks' => []], 'ligne' => null, 'compagnie' => $this->compagnie])->render());

        // Caisse fermée avant cette règle : le motif se demande à l'émission.
        $ancienne = $this->caisse();
        $ancienne->update(['montant_attendu' => 15000]);
        $this->assertEchoue(fn () => $this->service->emettre($ancienne, $this->agent), 'écart');
        Livewire::test(DetailCaisse::class, ['caisse' => $ancienne])->call('emettreBordereau')->assertSet('demanderMotif', true)
            ->set('motifEcart', 'Erreur de rendu de monnaie.')->call('emettreBordereau')->assertHasNoErrors();
        $this->assertSame('Erreur de rendu de monnaie.', $ancienne->bordereauVersement()->first()->motif_ecart);
    }

    private function assertEchoue(callable $action, string $message = ''): void
    {
        try {
            $action();
        } catch (DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail('Un refus était attendu : '.$message);
    }

    private function compte(string $role): User
    {
        return User::factory()->avecRole($role)->create(['compagnie_id' => $this->compagnie->id]);
    }

    private function valide(int $montant): BordereauVersement
    {
        return $this->service->prendreEnCharge($this->service->emettre($this->caisse($montant), $this->agent), $this->finance, $montant);
    }

    private function caisse(int $montant = 14500): Caisse
    {
        return Caisse::create([
            'user_id' => $this->agent->id, 'compagnie_id' => $this->compagnie->id,
            'montant_ouverture' => 500, 'montant_fermeture' => $montant, 'montant_attendu' => $montant,
            'statut' => StatutCaisse::Fermee, 'opened_at' => now()->subHours(8), 'closed_at' => now(),
        ]);
    }
}
