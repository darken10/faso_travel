<?php

namespace App\Services\Meteo;

use App\Models\Compagnie\Gare;
use App\Models\Ville\Ville;
use App\Models\Voyage\VoyageInstance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Prévisions météo d'un voyage : ville de départ à l'heure du départ, ville de
 * destination à l'heure d'arrivée.
 *
 * Les prévisions sont mises en cache par lieu et par jour : tous les passagers
 * d'un même car partagent un seul appel au fournisseur.
 */
class MeteoService
{
    public const DISPONIBLE = 'available';

    public const TROP_TOT = 'too_early';

    public const PASSE = 'past';

    public const INDISPONIBLE = 'unavailable';

    /** @return array{departure: array<string, mixed>, arrival: array<string, mixed>} */
    public function pourVoyage(VoyageInstance $instance): array
    {
        $voyage = $instance->voyage;

        $heure = $instance->heure ?? $voyage->heure;
        $depart = CarbonImmutable::parse($instance->date)->startOfDay();
        if ($heure) {
            $depart = $depart->setTimeFrom(CarbonImmutable::parse($heure));
        }

        // Un trajet de nuit arrive le lendemain : c'est ce jour-là qui compte à destination.
        $duree = $voyage->temps ? CarbonImmutable::parse($voyage->temps) : null;
        $arrivee = $duree ? $depart->addMinutes($duree->hour * 60 + $duree->minute) : $depart;

        return [
            'departure' => $this->pourLieu($voyage->trajet?->depart, $voyage->gareDepart, $depart),
            'arrival' => $this->pourLieu($voyage->trajet?->arriver, $voyage->gareArriver, $arrivee),
        ];
    }

    /** @return array<string, mixed> */
    private function pourLieu(?Ville $ville, ?Gare $gare, CarbonImmutable $moment): array
    {
        $base = [
            'city' => $ville?->name ?? '',
            'date' => $moment->toDateString(),
            'time' => $moment->format('H:i'),
            'available_from' => null,
            'forecast' => null,
        ];

        $aujourdhui = CarbonImmutable::today();
        $horizon = (int) config('services.meteo.horizon_jours');

        if ($moment->startOfDay()->lt($aujourdhui)) {
            return ['status' => self::PASSE] + $base;
        }

        if ($moment->startOfDay()->gt($aujourdhui->addDays($horizon))) {
            return [
                'status' => self::TROP_TOT,
                'available_from' => $moment->subDays($horizon)->toDateString(),
            ] + $base;
        }

        $coordonnees = $this->coordonnees($ville, $gare);
        $jour = $coordonnees ? $this->previsionsDuJour($coordonnees, $moment->toDateString()) : null;

        if ($jour === null) {
            return ['status' => self::INDISPONIBLE] + $base;
        }

        $heure = $moment->hour;

        return [
            'status' => self::DISPONIBLE,
            'forecast' => [
                'condition' => self::condition((int) $jour['codes'][$heure]),
                'temperature' => (int) round($jour['temperatures'][$heure]),
                'rain_probability' => (int) ($jour['pluie'][$heure] ?? 0),
                'wind_speed' => (int) round($jour['vent'][$heure] ?? 0),
                'temperature_min' => (int) round(min($jour['temperatures'])),
                'temperature_max' => (int) round(max($jour['temperatures'])),
                'day_rain_probability' => (int) max($jour['pluie']),
            ],
        ] + $base;
    }

    /** @return array{0: float, 1: float}|null */
    private function coordonnees(?Ville $ville, ?Gare $gare): ?array
    {
        foreach ([$ville, $gare] as $lieu) {
            $lat = (float) $lieu?->lat;
            $lng = (float) $lieu?->lng;

            // (0, 0) signifie « non renseigné » dans nos tables.
            if ($lat !== 0.0 || $lng !== 0.0) {
                return [round($lat, 2), round($lng, 2)];
            }
        }

        return null;
    }

    /**
     * @param  array{0: float, 1: float}  $coordonnees
     * @return array{codes: array, temperatures: array, pluie: array, vent: array}|null
     */
    private function previsionsDuJour(array $coordonnees, string $date): ?array
    {
        [$lat, $lng] = $coordonnees;
        $cle = "meteo:{$lat}:{$lng}:{$date}";

        $cache = Cache::get($cle);
        if ($cache !== null) {
            return $cache ?: null;
        }

        $previsions = $this->interrogerFournisseur($lat, $lng, $date);

        // Un échec est retenu brièvement (false) : une panne du fournisseur ne doit
        // pas faire attendre chaque ouverture de billet.
        Cache::put($cle, $previsions ?? false, $previsions ? now()->addHours(3) : now()->addMinutes(5));

        return $previsions;
    }

    /** @return array{codes: array, temperatures: array, pluie: array, vent: array}|null */
    private function interrogerFournisseur(float $lat, float $lng, string $date): ?array
    {
        try {
            $horaire = Http::timeout(5)->get(config('services.meteo.url'), array_filter([
                'latitude' => $lat,
                'longitude' => $lng,
                'hourly' => 'temperature_2m,weather_code,precipitation_probability,wind_speed_10m',
                'timezone' => config('app.timezone'),
                'start_date' => $date,
                'end_date' => $date,
                'apikey' => config('services.meteo.key'),
            ], fn ($valeur) => $valeur !== null && $valeur !== ''))->throw()->json('hourly');
        } catch (\Throwable $e) {
            // Classe seule : le message d'une erreur HTTP contient l'URL, donc la clé.
            Log::warning('Météo : fournisseur injoignable', ['exception' => $e::class]);

            return null;
        }

        $temperatures = array_filter($horaire['temperature_2m'] ?? [], 'is_numeric');
        $codes = array_filter($horaire['weather_code'] ?? [], 'is_numeric');

        // En limite d'horizon, le fournisseur peut renvoyer des heures vides.
        if (count($temperatures) < 24 || count($codes) < 24) {
            return null;
        }

        return [
            'codes' => $codes,
            'temperatures' => $temperatures,
            'pluie' => ($horaire['precipitation_probability'] ?? []) ?: [0],
            'vent' => $horaire['wind_speed_10m'] ?? [],
        ];
    }

    /** Regroupe les codes météo WMO en conditions affichables. */
    private static function condition(int $code): string
    {
        return match (true) {
            $code <= 1 => 'clear',
            $code === 2 => 'partly_cloudy',
            $code === 3 => 'cloudy',
            $code <= 48 => 'fog',
            $code <= 57 => 'drizzle',
            $code >= 95 => 'storm',
            in_array($code, [71, 73, 75, 77, 85, 86], true) => 'snow',
            default => 'rain',
        };
    }
}
