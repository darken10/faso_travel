<?php

namespace Tests\Feature\Api;

use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Ville\Ville;
use App\Models\Voyage\AlerteVoyage;
use App\Models\Voyage\Trajet;
use App\Models\Voyage\Voyage;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\Voyage\AlerteVoyageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlerteVoyageTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Voyage $voyage;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $trajet = Trajet::factory()->create([
            'depart_id' => Ville::factory()->create(['name' => 'Ville A'])->id,
            'arriver_id' => Ville::factory()->create(['name' => 'Ville B'])->id,
        ]);
        $this->voyage = Voyage::factory()->create(['trajet_id' => $trajet->id, 'is_quotidient' => true]);
        $this->client = User::factory()->create();
        Sanctum::actingAs($this->client);
    }

    private function depart(int $dansJours = 3, int $places = 2, array $plus = []): VoyageInstance
    {
        return VoyageInstance::factory()->create($plus + [
            'voyage_id' => $this->voyage->id, 'date' => now()->addDays($dansJours)->toDateString(), 'heure' => '08:00:00', 'nb_place' => $places,
        ]);
    }

    private function remplir(VoyageInstance $instance): void
    {
        foreach (range(1, $instance->nb_place) as $siege) {
            Ticket::factory()->create(['voyage_instance_id' => $instance->id, 'numero_chaise' => $siege, 'statut' => StatutTicket::Payer]);
        }
    }

    private function alerterTrajet(array $plus = [])
    {
        return $this->postJson('/api/v2/trip-alerts', $plus + ['type' => 'trajet', 'departure_city' => 'Ville A', 'arrival_city' => 'Ville B']);
    }

    public function test_une_place_liberee_previent_une_seule_fois(): void
    {
        $depart = $this->depart();
        $this->remplir($depart);
        $this->postJson('/api/v2/trip-alerts', ['type' => 'place', 'trip_id' => $depart->id])
            ->assertOk()->assertJsonPath('data.departure_city', 'Ville A')->assertJsonPath('data.time', '08:00');

        $this->artisan('notifications:alertes-voyage')->assertSuccessful();
        Notification::assertNothingSent();

        Ticket::first()->update(['statut' => StatutTicket::Annuler]);
        $this->artisan('notifications:alertes-voyage');
        $this->artisan('notifications:alertes-voyage');

        Notification::assertSentToTimes($this->client, AlerteVoyageNotification::class, 1);
        Notification::assertSentTo($this->client, AlerteVoyageNotification::class, fn ($n) => $n->toExpo($this->client)['data']['trip_id'] === $depart->id
            && str_contains($n->toExpo($this->client)['body'], '1 place disponible'));
        $this->getJson('/api/v2/trip-alerts')->assertJsonPath('data.0.status', 'available')->assertJsonPath('data.0.trip_id', $depart->id);

        $this->travel(3)->days();
        $this->getJson('/api/v2/trip-alerts')->assertJsonCount(0, 'data');
    }

    public function test_on_attend_le_nombre_de_places_demande(): void
    {
        $depart = $this->depart();
        $this->remplir($depart);
        $this->postJson('/api/v2/trip-alerts', ['type' => 'place', 'trip_id' => $depart->id, 'places' => 2])->assertOk();

        Ticket::first()->update(['statut' => StatutTicket::Annuler]);
        $this->artisan('notifications:alertes-voyage');
        Notification::assertNothingSent();

        Ticket::query()->update(['statut' => StatutTicket::Annuler]);
        $this->artisan('notifications:alertes-voyage');
        Notification::assertSentTo($this->client, AlerteVoyageNotification::class);
    }

    public function test_l_ouverture_d_un_trajet_previent_a_la_bonne_date(): void
    {
        $this->alerterTrajet(['date' => now()->addDays(5)->toDateString()])->assertOk();

        $this->depart(4);
        $this->artisan('notifications:alertes-voyage');
        Notification::assertNothingSent();

        $this->depart(5, plus: ['statut' => StatutVoyageInstance::ANNULE]);
        $this->artisan('notifications:alertes-voyage');
        Notification::assertNothingSent();

        $bon = $this->depart(5);
        $this->artisan('notifications:alertes-voyage');
        Notification::assertSentTo($this->client, AlerteVoyageNotification::class, fn ($n) => $n->instance->id === $bon->id);
        $this->getJson('/api/v2/trip-alerts')->assertJsonPath('data.0.trip_id', $bon->id)->assertJsonPath('data.0.time', '08:00');
    }

    public function test_une_alerte_inutile_est_refusee(): void
    {
        $depart = $this->depart();
        $this->postJson('/api/v2/trip-alerts', ['type' => 'place', 'trip_id' => $depart->id])->assertStatus(409);
        $this->alerterTrajet()->assertStatus(409);
        $this->alerterTrajet(['departure_city' => 'Nulle part'])->assertUnprocessable();
        $this->assertSame(0, AlerteVoyage::count());
    }

    public function test_la_meme_alerte_n_est_pas_doublee(): void
    {
        $this->alerterTrajet()->assertOk();
        $this->alerterTrajet(['places' => 3])->assertOk()->assertJsonPath('data.places', 3);
        $this->assertSame(1, AlerteVoyage::count());
    }

    public function test_chacun_ne_voit_et_ne_supprime_que_ses_alertes(): void
    {
        $id = $this->alerterTrajet()->json('data.id');
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v2/trip-alerts')->assertJsonCount(0, 'data');
        $this->deleteJson("/api/v2/trip-alerts/{$id}")->assertNotFound();

        Sanctum::actingAs($this->client);
        $this->deleteJson("/api/v2/trip-alerts/{$id}")->assertOk();
        $this->assertSame(0, AlerteVoyage::count());
    }
}
