<?php

namespace Tests\Feature\Api;

use App\Models\Ville\Ville;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MeteoVoyageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-13 09:00:00');
    }

    private function voyage(string $date, string $heure = '22:00:00', string $temps = '05:00:00'): VoyageInstance
    {
        $instance = VoyageInstance::factory()->create(['date' => $date, 'heure' => $heure]);
        $instance->voyage->update(['temps' => $temps]);

        $trajet = $instance->voyage->trajet;
        $depart = Ville::factory()->create(['name' => 'Ouagadougou', 'lat' => 12.37, 'lng' => -1.53]);
        $arrivee = Ville::factory()->create(['name' => 'Bobo-Dioulasso', 'lat' => 11.18, 'lng' => -4.28]);
        $trajet->forceFill(['depart_id' => $depart->id, 'arriver_id' => $arrivee->id])->save();

        return $instance->fresh();
    }

    /** Température = heure de la journée, pour vérifier l'heure lue. */
    private function fournisseur(int $code = 61): void
    {
        Http::fake(['*' => Http::response(['hourly' => [
            'temperature_2m' => range(0, 23),
            'weather_code' => array_fill(0, 24, $code),
            'precipitation_probability' => array_fill(0, 24, 40),
            'wind_speed_10m' => array_fill(0, 24, 12.4),
        ]])]);
    }

    public function test_donne_la_meteo_du_depart_et_de_la_destination_au_bon_moment(): void
    {
        $this->fournisseur();
        $instance = $this->voyage('2026-12-15');

        // Trajet de nuit : départ le 15 à 22 h, arrivée le 16 à 3 h.
        $this->getJson("/api/v2/trips/{$instance->id}/weather")
            ->assertOk()
            ->assertJsonPath('data.departure.city', 'Ouagadougou')
            ->assertJsonPath('data.departure.date', '2026-12-15')
            ->assertJsonPath('data.departure.forecast.temperature', 22)
            ->assertJsonPath('data.departure.forecast.condition', 'rain')
            ->assertJsonPath('data.arrival.city', 'Bobo-Dioulasso')
            ->assertJsonPath('data.arrival.date', '2026-12-16')
            ->assertJsonPath('data.arrival.time', '03:00')
            ->assertJsonPath('data.arrival.forecast.temperature', 3)
            ->assertJsonPath('data.arrival.forecast.temperature_max', 23);

        Http::assertSent(fn (Request $r) => $r['latitude'] == 11.18 && $r['start_date'] === '2026-12-16');
    }

    public function test_les_previsions_sont_mises_en_cache(): void
    {
        $this->fournisseur();
        $instance = $this->voyage('2026-12-15');

        $this->getJson("/api/v2/trips/{$instance->id}/weather")->assertOk();
        $this->getJson("/api/v2/trips/{$instance->id}/weather")->assertOk();

        Http::assertSentCount(2); // départ + destination, une seule fois chacun
    }

    public function test_un_voyage_trop_lointain_annonce_la_date_de_disponibilite(): void
    {
        Http::fake();
        $instance = $this->voyage('2027-01-10', '08:00:00');

        $this->getJson("/api/v2/trips/{$instance->id}/weather")
            ->assertOk()
            ->assertJsonPath('data.departure.status', 'too_early')
            ->assertJsonPath('data.departure.available_from', '2026-12-26');

        Http::assertNothingSent();
    }

    public function test_un_voyage_passe_n_interroge_pas_le_fournisseur(): void
    {
        Http::fake();
        $instance = $this->voyage('2026-12-01', '08:00:00');

        $this->getJson("/api/v2/trips/{$instance->id}/weather")
            ->assertOk()
            ->assertJsonPath('data.departure.status', 'past');

        Http::assertNothingSent();
    }

    public function test_une_panne_du_fournisseur_ne_casse_pas_la_reponse(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $instance = $this->voyage('2026-12-15');

        $this->getJson("/api/v2/trips/{$instance->id}/weather")
            ->assertOk()
            ->assertJsonPath('data.departure.status', 'unavailable')
            ->assertJsonPath('data.departure.forecast', null);
    }

    public function test_un_voyage_inconnu_renvoie_404(): void
    {
        $this->getJson('/api/v2/trips/inconnu/weather')->assertNotFound();
    }
}
