<?php

namespace Tests\Feature\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutColis;
use App\Livewire\Compagnie\Colis\ColisShow;
use App\Models\AuditLog;
use App\Models\Colis\Colis;
use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\User;
use App\Models\Ville\Ville;
use App\Services\Colis\ColisService;
use App\Services\Compagnie\CompagnieSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class ColisPieceTest extends TestCase
{
    use RefreshDatabase;

    private const CNIB = [
        'type' => 'cnib', 'number' => 'B1234567', 'last_name' => 'Traoré', 'first_names' => 'Issa',
        'birth_date' => '1990-04-12', 'birth_place' => 'Bobo-Dioulasso', 'issued_at' => '2020-01-05', 'expires_at' => '2030-01-04',
    ];

    private Compagnie $compagnie;

    private User $agent;

    private Colis $colis;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->compagnie = Compagnie::factory()->create();
        $this->agent = User::factory()->avecRole('chef_gare')->create(['compagnie_id' => $this->compagnie->id]);
        $gares = collect(['Ouagadougou', 'Bobo-Dioulasso'])->map(fn (string $ville): int => Gare::factory()->create([
            'compagnie_id' => $this->compagnie->id, 'ville_id' => Ville::factory()->create(['name' => $ville])->id,
        ])->id);
        $this->agent->syncGares([$gares[1]]);
        $this->colis = Colis::create([
            'code' => 'BOB482913', 'code_retrait' => '123456', 'compagnie_id' => $this->compagnie->id,
            'gare_depart_id' => $gares[0], 'gare_arrivee_id' => $gares[1], 'user_id' => $this->agent->id, 'statut' => StatutColis::Arrive,
            'caisse_id' => Caisse::create(['user_id' => $this->agent->id, 'compagnie_id' => $this->compagnie->id, 'montant_ouverture' => 0, 'statut' => 'ouverte', 'opened_at' => now()])->id,
            'expediteur_nom' => 'Awa', 'expediteur_telephone' => '22670000001', 'destinataire_nom' => 'Issa Traoré',
            'destinataire_telephone' => '22676000002', 'description' => 'Carton', 'montant' => 2500,
        ]);
    }

    private function parametre(CompagnieSettingKey $cle, bool $valeur): void
    {
        app(CompagnieSettingService::class)->set($this->compagnie, $cle, $valeur);
    }

    private function photo(string $nom = 'recto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nom, 900, 600);
    }

    public function test_les_informations_de_la_cnib_sont_relevees_et_le_numero_chiffre(): void
    {
        Sanctum::actingAs($this->agent);
        $reponse = $this->postJson('/api/admin/parcels/BOB482913/deliver', ['picked_up_by' => 'Issa Traoré', 'pickup_code' => '123456', 'identity' => self::CNIB])->assertOk();

        $piece = $this->colis->fresh()->piece;
        $this->assertSame(['B1234567', 'Traoré', 'Issa', '1990-04-12', '2030-01-04'],
            [$piece->numero, $piece->nom, $piece->prenoms, $piece->date_naissance->toDateString(), $piece->date_expiration->toDateString()]);
        $this->assertStringNotContainsString('B1234567', $piece->getRawOriginal('numero'));
        $this->assertStringNotContainsString('B1234567', $reponse->getContent());
    }

    public function test_par_defaut_le_code_suffit(): void
    {
        $colis = app(ColisService::class)->remettre($this->colis, $this->agent, 'Issa', '123456');

        $this->assertSame(StatutColis::Retire, $colis->statut);
        $this->assertNull($colis->piece);
    }

    public function test_une_compagnie_peut_exiger_la_piece_a_chaque_retrait(): void
    {
        $this->parametre(CompagnieSettingKey::COLIS_PIECE_OBLIGATOIRE, true);
        Sanctum::actingAs($this->agent);

        $this->getJson('/api/admin/parcels/summary')->assertJsonPath('data.identity_required', true)->assertJsonPath('data.identity_photo', true);
        $this->postJson('/api/admin/parcels/BOB482913/deliver', ['picked_up_by' => 'Issa', 'pickup_code' => '123456'])->assertStatus(409);
        $this->assertSame(StatutColis::Arrive, $this->colis->fresh()->statut);
        $this->postJson('/api/admin/parcels/BOB482913/deliver', ['picked_up_by' => 'Issa', 'pickup_code' => '123456', 'identity' => ['number' => 'B1234567']])->assertOk();
    }

    public function test_une_date_incoherente_est_refusee(): void
    {
        Sanctum::actingAs($this->agent);

        $this->postJson('/api/admin/parcels/BOB482913/deliver', ['picked_up_by' => 'Issa', 'pickup_code' => '123456',
            'identity' => ['expires_at' => '2019-01-01'] + self::CNIB])->assertUnprocessable()->assertJsonValidationErrors('identity.expires_at');
    }

    public function test_les_photos_sont_chiffrees_et_leur_lecture_journalisee(): void
    {
        Sanctum::actingAs($this->agent);
        $url = '/api/admin/parcels/BOB482913/identity-photos';
        $photo = $this->photo();
        $octets = $photo->getContent();

        $this->post($url, ['recto' => $photo], ['Accept' => 'application/json'])->assertStatus(409);
        $this->postJson('/api/admin/parcels/BOB482913/deliver', ['picked_up_by' => 'Issa', 'pickup_code' => '123456'])->assertOk();
        $this->post($url, ['recto' => $photo], ['Accept' => 'application/json'])->assertOk();
        // La preuve ne se remplace pas, mais l'autre face peut encore arriver.
        $this->post($url, ['recto' => $this->photo()], ['Accept' => 'application/json'])->assertStatus(409);
        $this->post($url, ['verso' => $this->photo('verso.jpg')], ['Accept' => 'application/json'])->assertOk();

        $piece = $this->colis->fresh()->piece;
        $this->assertStringNotContainsString($octets, Storage::disk('local')->get($piece->photo_recto));

        $page = $this->actingAs($this->agent, 'web')->get(route('panel.compagnie.colis.piece', [$this->colis, 'recto']))
            ->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->assertSame($octets, $page->getContent());
        $this->assertStringContainsString('no-store', $page->headers->get('cache-control'));
        $this->assertSame(1, AuditLog::where('action', 'colis.piece.consulter')->where('user_id', $this->agent->id)->count());
    }

    public function test_une_photo_est_refusee_si_la_compagnie_ne_photographie_pas(): void
    {
        $this->parametre(CompagnieSettingKey::COLIS_PHOTO_PIECE, false);
        app(ColisService::class)->remettre($this->colis, $this->agent, 'Issa', '123456');
        Sanctum::actingAs($this->agent);

        $this->post('/api/admin/parcels/BOB482913/identity-photos', ['recto' => $this->photo()], ['Accept' => 'application/json'])->assertStatus(409);
    }

    public function test_seul_qui_remet_les_colis_voit_la_piece(): void
    {
        app(ColisService::class)->remettre($this->colis, $this->agent, 'Issa', null, ['numero' => 'B1234567']);
        $embarqueur = User::factory()->avecRole('agent_embarquement')->create(['compagnie_id' => $this->compagnie->id]);
        $embarqueur->syncGares([$this->colis->gare_arrivee_id]);
        $etranger = User::factory()->avecRole('compagnie_admin')->create(['compagnie_id' => Compagnie::factory()->create()->id]);

        $this->actingAs($embarqueur)->get(route('panel.compagnie.colis.show', $this->colis))->assertOk()->assertDontSee('B1234567');
        $this->get(route('panel.compagnie.colis.piece', [$this->colis, 'recto']))->assertForbidden();
        $this->actingAs($etranger)->get(route('panel.compagnie.colis.piece', [$this->colis, 'recto']))->assertNotFound();
        $this->actingAs($this->agent)->get(route('panel.compagnie.colis.show', $this->colis))->assertOk()->assertSee('B1234567');
    }

    public function test_le_guichet_releve_et_photographie_depuis_le_panneau(): void
    {
        $this->actingAs($this->agent);

        Livewire::test(ColisShow::class, ['colis' => (string) $this->colis->id])
            ->set('code_retrait', '123456')
            ->set('piece.numero', 'B1234567')->set('piece.nom', 'Traoré')
            ->set('photo_recto', UploadedFile::fake()->create('cnib.pdf', 10, 'application/pdf'))
            ->call('remettre')->assertHasErrors('photo_recto')
            ->set('photo_recto', $this->photo())
            ->call('remettre')->assertHasNoErrors()
            ->assertSee('Voir la photo du recto')->assertDontSee('Voir la photo du verso');

        $this->assertSame(StatutColis::Retire, $this->colis->fresh()->statut);
        $this->assertSame([], Storage::disk('local')->allFiles('livewire-tmp'));
    }

    public function test_sans_code_le_numero_de_piece_est_exige(): void
    {
        $this->actingAs($this->agent);

        Livewire::test(ColisShow::class, ['colis' => (string) $this->colis->id])
            ->set('sansCode', true)->call('remettre')->assertHasErrors('piece.numero')
            ->set('piece.numero', 'B1234567')->call('remettre')->assertHasNoErrors();

        $this->assertSame('B1234567', $this->colis->fresh()->piece->numero);
    }
}
