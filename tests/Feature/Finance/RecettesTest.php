<?php

namespace Tests\Feature\Finance;

use App\Enums\CompagnieSettingKey;
use App\Enums\MoyenPayment;
use App\Enums\StatutCaisse;
use App\Enums\StatutPayement;
use App\Enums\StatutTicket;
use App\Mail\RapportMail;
use App\Models\Finance\Recette;
use App\Models\Ticket\Payement;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Services\BordereauVersementService;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Finance\RecettesService;
use App\Services\Report\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\SceneColis;
use Tests\TestCase;

class RecettesTest extends TestCase
{
    use RefreshDatabase;
    use SceneColis;

    private function billet(int $montant, bool $auGuichet): Ticket
    {
        $ticket = Ticket::factory()->create([
            'voyage_instance_id' => $this->depart->id, 'statut' => StatutTicket::Payer,
            'caisse_id' => $auGuichet ? $this->caisse->id : null,
        ]);
        Payement::create(['ticket_id' => $ticket->id, 'montant' => $montant, 'statut' => StatutPayement::Complete, 'moyen_payment' => MoyenPayment::ESPECE]);

        return $ticket;
    }

    public function test_un_versement_comptabilise_n_est_pas_compte_deux_fois(): void
    {
        $this->billet(6000, true);
        $this->enregistrer();
        app(CompagnieSettingService::class)->set($this->compagnie, CompagnieSettingKey::CIRCUIT_VERSEMENT, 'direct');

        $attendu = (int) $this->caisse->fresh()->calculerMontantAttendu();
        $this->caisse->update(['statut' => StatutCaisse::Fermee, 'montant_fermeture' => $attendu, 'montant_attendu' => $attendu, 'closed_at' => now()]);
        $service = app(BordereauVersementService::class);
        $bordereau = $service->emettre($this->caisse->fresh(), $this->guichetier);
        $service->comptabiliser($bordereau, $this->agent('comptable', $this->ouaga), $bordereau->montant_declare);

        Recette::withoutGlobalScopes()->create([
            'compagnie_id' => $this->compagnie->id, 'user_id' => $this->guichetier->id, 'libelle' => 'Location de car', 'montant' => 1000, 'date_recette' => today(),
        ]);

        $recettes = app(RecettesService::class)->periode($this->compagnie->id, now()->startOfDay(), now()->endOfDay());
        $this->assertSame([6000, 2500, 1000], [$recettes['billets'], $recettes['colis'], $recettes['autres']]);
        $this->assertSame(9500, $recettes['total']);
        $this->assertGreaterThan(0, $recettes['versements']);
    }

    public function test_le_rapport_credite_le_vendeur_et_non_l_acheteur(): void
    {
        $this->guichetier->update(['first_name' => 'Awa', 'last_name' => 'Zongo']);
        $auGuichet = $this->billet(6000, true);
        $this->billet(4000, false);
        $this->enregistrer();

        $parAgent = collect(app(ReportService::class)->data($this->compagnie->id, now(), now())['parAgent']);

        $this->assertCount(2, $parAgent);
        $guichet = $parAgent->firstWhere('tickets', 1);
        $this->assertSame(8500, $guichet['montant']);
        $this->assertSame(1, $guichet['colis']);
        $this->assertSame(4000, $parAgent->firstWhere('agent', 'Vente en ligne')['montant']);
        $this->assertNull($parAgent->firstWhere('agent', $auGuichet->user->name));
    }

    public function test_le_rapport_part_aux_adresses_choisies_sinon_a_la_direction(): void
    {
        Mail::fake();
        config(['services.rapports.copie' => '']);
        $dg = $this->agent('compagnie_dg', $this->ouaga);
        User::whereKey($dg->id)->update(['email' => 'direction@example.test']);

        $this->artisan('reports:send')->assertSuccessful();
        Mail::assertSent(RapportMail::class, fn (RapportMail $m): bool => $m->hasTo('direction@example.test') && count($m->to) === 1);

        app(CompagnieSettingService::class)->set($this->compagnie, CompagnieSettingKey::RAPPORT_DESTINATAIRES, 'compta@example.test');
        Mail::fake();
        $this->artisan('reports:send')->assertSuccessful();
        Mail::assertSent(RapportMail::class, fn (RapportMail $m): bool => $m->hasTo('compta@example.test') && ! $m->hasTo('direction@example.test'));
    }
}
