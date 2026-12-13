<?php

namespace Tests\Feature\Edition;

use App\Editions\EditionBordereau;
use App\Enums\StatutCaisse;
use App\Exceptions\EditionException;
use App\Livewire\Compagnie\Edition\EditionActions;
use App\Livewire\Compagnie\Edition\JournalAudit;
use App\Mail\EditionMail;
use App\Models\AuditLog;
use App\Models\Compagnie\Compagnie;
use App\Models\Edition\Edition;
use App\Models\Edition\Exemplaire;
use App\Models\Finance\BordereauVersement;
use App\Models\Finance\Caisse;
use App\Models\User;
use App\Services\BordereauVersementService;
use App\Services\Edition\EditionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class EditionTest extends TestCase
{
    use RefreshDatabase;

    private Compagnie $compagnie;

    private User $agent;

    private User $finance;

    private BordereauVersement $bordereau;

    private EditionService $editions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->compagnie = Compagnie::factory()->create();
        $this->agent = User::factory()->avecRole('guichetier')->create(['compagnie_id' => $this->compagnie->id]);
        $this->finance = User::factory()->avecRole('dsf_finance')->create(['compagnie_id' => $this->compagnie->id, 'numero' => 70112233]);
        $caisse = Caisse::create([
            'user_id' => $this->agent->id, 'compagnie_id' => $this->compagnie->id, 'montant_ouverture' => 500, 'montant_fermeture' => 14500,
            'montant_attendu' => 14500, 'statut' => StatutCaisse::Fermee, 'opened_at' => now()->subHours(8), 'closed_at' => now(),
        ]);
        $this->bordereau = app(BordereauVersementService::class)->emettre($caisse, $this->agent);
        $this->editions = app(EditionService::class);
        $this->actingAs($this->finance);
    }

    public function test_original_puis_trois_duplicatas_dont_le_dernier_est_motive(): void
    {
        [$edition, $modele] = $this->document();

        foreach (['Original', 'Duplicata n° 1', 'Duplicata n° 2'] as $mention) {
            $this->assertSame($mention, $this->editions->imprimer($edition, $modele, $this->finance)->mention());
        }

        $this->assertRefus(fn () => $this->editions->imprimer($edition, $modele, $this->finance), 'motif');
        $this->assertSame('Duplicata n° 3', $this->editions->imprimer($edition, $modele, $this->finance, 'Exemplaires égarés.')->mention());
        $this->assertRefus(fn () => $this->editions->imprimer($edition, $modele, $this->finance, 'Encore un.'), 'déjà imprimés');
        $this->assertSame(4, AuditLog::where('action', 'document.print')->count());
        $this->assertSame('Exemplaires égarés.', AuditLog::latest('id')->first()->motif);
    }

    public function test_un_bordereau_corrige_est_un_nouveau_document(): void
    {
        [$edition, $modele] = $this->document();
        $exemplaire = $this->editions->imprimer($edition, $modele, $this->finance);
        $service = app(BordereauVersementService::class);
        $service->corriger($service->rejeter($this->bordereau, $this->finance, 'Montant faux.'), $this->agent, 14000, 'Recompté.', 'Billet de 500 F égaré.');

        [$nouvelle, $modele] = $this->document();
        $this->assertNotSame($edition->id, $nouvelle->id);
        $this->assertStringEndsWith('-R1', $nouvelle->reference);
        $this->assertSame('Original', $this->editions->imprimer($nouvelle, $modele, $this->finance)->mention());

        // L'ancien papier reste authentique, mais il est signalé comme dépassé.
        $this->app['auth']->forgetGuards();
        $this->get(route('edition.verifier', $exemplaire->jeton))->assertOk()
            ->assertSee('Document authentique')->assertSee('14 500 F CFA')->assertSee('Les chiffres ont changé');
    }

    public function test_le_document_se_lit_dans_l_application_et_chaque_ouverture_est_tracee(): void
    {
        [$edition] = $this->document();
        $this->get(route('panel.compagnie.editions.ouvrir', ['type' => 'bordereau', 'id' => $this->bordereau->id]))
            ->assertRedirect(route('panel.compagnie.bordereaux-versement.show', $this->bordereau));

        $reponse = $this->get(route('panel.compagnie.editions.apercu', $edition))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertStringContainsString('inline', $reponse->headers->get('Content-Disposition'));
        $this->assertSame($this->finance->id, AuditLog::where('action', 'document.view')->sole()->user_id);
        $this->assertSame(0, Exemplaire::count());

        $this->get(route('panel.compagnie.bordereaux-versement.show', $this->bordereau))->assertOk()
            ->assertSee('a ouvert le document')->assertSee('a émis le bordereau');
    }

    public function test_imprimer_depuis_une_liste(): void
    {
        $parametres = ['id' => $this->bordereau->id];
        $composant = Livewire::test(EditionActions::class)
            ->dispatch('edition-imprimer', type: 'bordereau', parametres: $parametres)->assertDispatched('edition-prete');

        $url = collect($composant->effects['dispatches'])->firstWhere('name', 'edition-prete')['params']['url'];
        $hote = parse_url(route('panel.compagnie.dashboard'), PHP_URL_SCHEME).'://'.parse_url(route('panel.compagnie.dashboard'), PHP_URL_HOST);
        $this->get($hote.$url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($hote.strtok($url, '?'))->assertForbidden();
        $this->actingAs(User::factory()->avecRole('dsf_finance')->create(['compagnie_id' => $this->compagnie->id]))->get($hote.$url)->assertForbidden();

        $this->actingAs($this->finance);
        $composant->dispatch('edition-imprimer', type: 'bordereau', parametres: $parametres)
            ->dispatch('edition-imprimer', type: 'bordereau', parametres: $parametres)->assertSet('fenetre', '')
            ->dispatch('edition-imprimer', type: 'bordereau', parametres: $parametres)->assertSet('fenetre', 'motif')
            ->call('imprimer')->assertHasErrors('motif')
            ->set('motif', 'Bourrage papier')->call('imprimer')->assertHasNoErrors()->assertSet('fenetre', '');
        $this->assertSame(4, Exemplaire::count());
    }

    public function test_envoi_par_courriel_a_la_bonne_personne(): void
    {
        Mail::fake();
        $this->actingAs($this->agent);
        Livewire::test(EditionActions::class)
            ->dispatch('edition-envoyer', type: 'bordereau', parametres: ['id' => $this->bordereau->id])
            ->assertSet('destinataireId', $this->finance->id)
            ->call('envoyer')->assertHasNoErrors();

        Mail::assertSent(EditionMail::class, fn (EditionMail $m): bool => $m->hasTo($this->finance->email)
            && str_contains($m->render(), $this->bordereau->numero) && count($m->attachments()) === 1);
        $this->assertSame('document.send', AuditLog::latest('id')->first()->action);
    }

    public function test_envoi_par_whatsapp_avec_un_lien_vers_l_application(): void
    {
        config(['services.nexora.url' => 'https://nexora.test', 'services.nexora.key' => 'cle']);
        Http::fake(['nexora.test/*' => Http::sequence()->push(['id' => 'msg-1'])->push(['message' => 'Solde insuffisant.'], 422)]);
        [$edition, $modele] = $this->document();

        $this->editions->envoyer($edition, $modele, $this->finance, 'whatsapp', $this->agent);
        Http::assertSent(fn ($r): bool => $r['channel'] === 'WHATSAPP' && $r['to'] === '+22670112233' && str_contains($r['body'], '/editions/'.$edition->id));

        // Un envoi refusé n'est pas compté comme une copie sortie.
        $this->assertRefus(fn () => $this->editions->envoyer($edition, $modele, $this->finance, 'whatsapp', $this->agent), 'Solde insuffisant');
        $this->assertSame(1, Exemplaire::count());
    }

    public function test_on_n_envoie_pas_a_quelqu_un_qui_n_a_pas_acces(): void
    {
        $chauffeur = User::factory()->avecRole('chauffeur')->create(['compagnie_id' => $this->compagnie->id]);
        Livewire::test(EditionActions::class)
            ->dispatch('edition-envoyer', type: 'bordereau', parametres: ['id' => $this->bordereau->id])
            ->set('destinataireId', $chauffeur->id)->call('envoyer')->assertHasErrors('destinataireId');
    }

    public function test_une_autre_compagnie_ne_voit_ni_n_imprime_rien(): void
    {
        [$edition] = $this->document();
        $this->actingAs(User::factory()->avecRole('compagnie_dg')->create(['compagnie_id' => Compagnie::factory()->create()->id]));

        $this->get(route('panel.compagnie.editions.show', $edition))->assertNotFound();
        $this->get(route('panel.compagnie.editions.apercu', $edition))->assertNotFound();
        $this->get(route('panel.compagnie.editions.ouvrir', ['type' => 'bordereau', 'id' => $this->bordereau->id]))->assertNotFound();
    }

    public function test_un_code_inconnu_est_signale(): void
    {
        $this->get(route('edition.verifier', str_repeat('a', 24)))->assertNotFound()->assertSee('Document inconnu');
    }

    public function test_les_autres_documents_s_ouvrent(): void
    {
        $this->actingAs(User::factory()->avecRole('compagnie_dg')->create(['compagnie_id' => $this->compagnie->id]));

        foreach ([['caisse', ['id' => $this->bordereau->caisse_id]], ['rapport', ['du' => '2026-12-01', 'au' => '2026-12-31']], ['promos', []]] as [$type, $parametres]) {
            $this->get(route('panel.compagnie.editions.ouvrir', ['type' => $type] + $parametres))->assertRedirect();
            $edition = Edition::latest('id')->first();
            $this->assertSame($type, $edition->type->value);
            $this->get(route('panel.compagnie.editions.show', $edition))->assertOk()->assertSee($edition->reference);
            $this->assertStringStartsWith('%PDF', $this->get(route('panel.compagnie.editions.apercu', $edition))->assertOk()->getContent());
        }

        $this->get(route('panel.compagnie.editions.ouvrir', ['type' => 'rapport', 'du' => 'x', 'au' => 'y']))->assertStatus(422);
    }

    public function test_le_journal_d_audit_est_reserve_a_la_direction_et_au_controle(): void
    {
        $this->get(route('panel.compagnie.journal-audit'))->assertOk()->assertSee('a émis le bordereau');
        Livewire::test(JournalAudit::class)->set('famille', 'document.')->assertDontSee('a émis le bordereau');
        $this->actingAs($this->agent)->get(route('panel.compagnie.journal-audit'))->assertForbidden();
    }

    /** @return array{0: Edition, 1: EditionBordereau} */
    private function document(): array
    {
        $modele = EditionBordereau::depuis(['id' => $this->bordereau->id], $this->compagnie);

        return [$this->editions->enregistrer($modele), $modele];
    }

    private function assertRefus(callable $action, string $message): void
    {
        try {
            $action();
        } catch (EditionException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail('Un refus était attendu : '.$message);
    }
}
