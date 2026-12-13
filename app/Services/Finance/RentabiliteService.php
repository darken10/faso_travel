<?php

namespace App\Services\Finance;

use App\Enums\NatureDepense;
use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Models\Finance\Depense;
use App\Models\Ticket\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ce que rapportent les cars et les lignes, une fois leurs frais retirés.
 *
 * L'argent est compté à la date du départ, pas à celle de la vente : le bilan, lui, suit les
 * encaissements. Les deux totaux n'ont donc pas à être égaux.
 *
 * L'aller et le retour d'une même ligne sont réunis : un billet aller-retour est payé en entier sur
 * l'aller, et séparer les deux sens ferait croire que le retour perd de l'argent.
 */
class RentabiliteService
{
    private const VIDE = [
        'departs' => 0, 'passagers' => 0, 'places' => 0, 'km' => 0, 'billets' => 0.0, 'colis' => 0.0, 'bagages' => 0.0,
        'carburant' => 0.0, 'peage' => 0.0, 'entretien' => 0.0, 'autre' => 0.0,
    ];

    public function __construct(private readonly RecettesService $recettes) {}

    /**
     * @return array{cars: Collection<int, array<string, mixed>>, lignes: Collection<int, array<string, mixed>>, total: array<string, mixed>, colis_hors_car: int, depenses_generales: int, frais_sans_depart: int, distances_manquantes: bool}
     */
    public function periode(int $compagnieId, CarbonInterface $du, CarbonInterface $au): array
    {
        // Un départ à venir a déjà des billets, mais pas encore de frais.
        $au = $au->min(today()->endOfDay());
        $departs = $this->departs($compagnieId, $du, $au);
        $cars = $lignes = [];

        foreach ($departs as $d) {
            $this->ajouter($cars, (int) $d->care_id, (array) $d->valeurs);
            $this->ajouter($lignes, $d->ligne, (array) $d->valeurs);
        }

        $parCar = $departs->groupBy('care_id');
        $generales = $sansDepart = 0;
        foreach ($this->depenses($compagnieId, $du, $au) as $f) {
            $depart = $f->voyage_instance_id ? $departs->get($f->voyage_instance_id) : null;
            $care = (int) ($f->care_id ?? $depart?->care_id);
            if (! $care && ! $depart) {
                $generales += (int) $f->total;

                continue;
            }
            $nature = $f->nature ?? NatureDepense::Autre->value;
            $this->ajouter($cars, $care, [$nature => (float) $f->total]);

            if ($depart) {
                $this->ajouter($lignes, $depart->ligne, [$nature => (float) $f->total]);

                continue;
            }
            // Un plein ou une vidange sert à tous les départs du car : chacun en porte sa part de route.
            $siens = $parCar->get($care, collect());
            if ($siens->isEmpty()) {
                $sansDepart += (int) $f->total;

                continue;
            }
            $auKm = $siens->every(fn (object $d): bool => $d->km > 0);
            $poids = $auKm ? $siens->sum('km') : $siens->count();
            foreach ($siens as $d) {
                $this->ajouter($lignes, $d->ligne, [$nature => $f->total * ($auKm ? $d->km : 1) / $poids]);
            }
        }

        $noms = DB::table('cares')->whereIn('id', array_keys($cars))->get(['id', 'immatrculation', 'numero'])->keyBy('id');
        $cars = collect($cars)->map(fn (array $v, int $id): array => $this->conclure($v) + [
            'id' => $id ?: null, 'nom' => $noms->get($id)?->immatrculation ?? 'Sans car affecté', 'numero' => $noms->get($id)?->numero,
        ])->sortByDesc('resultat')->values();

        return [
            'cars' => $cars,
            'lignes' => collect($lignes)->map(fn (array $v, string $nom): array => $this->conclure($v) + ['nom' => $nom])->sortByDesc('resultat')->values(),
            'total' => $this->conclure($cars->reduce(function (array $t, array $c): array {
                foreach (array_keys(self::VIDE) as $cle) {
                    $t[$cle] += $c[$cle];
                }

                return $t;
            }, self::VIDE)),
            'colis_hors_car' => $this->colisHorsCar($compagnieId, $du, $au),
            'depenses_generales' => $generales,
            'frais_sans_depart' => $sansDepart,
            'distances_manquantes' => $departs->contains(fn (object $d): bool => $d->km <= 0),
        ];
    }

    /** @return Collection<string, object> départs effectués, par identifiant, avec ce qu'ils ont rapporté */
    private function departs(int $compagnieId, CarbonInterface $du, CarbonInterface $au): Collection
    {
        $dansLaPeriode = fn ($q) => $q->where('voyages.compagnie_id', $compagnieId)
            ->whereBetween('voyage_instances.date', [$du->toDateString(), $au->toDateString()])
            ->whereNull('voyage_instances.deleted_at')->where('voyage_instances.statut', '!=', StatutVoyageInstance::ANNULE->value);

        $parDepart = fn (Builder $q, string $cle) => $dansLaPeriode($q
            ->join('voyage_instances', 'voyage_instances.id', '=', $cle)->join('voyages', 'voyages.id', '=', 'voyage_instances.voyage_id'))
            ->groupBy('voyage_instances.id')->toBase();

        $billets = $parDepart($this->recettes->billets($compagnieId)->join('tickets', 'tickets.id', '=', 'payements.ticket_id'), 'tickets.voyage_instance_id')
            ->selectRaw('voyage_instances.id, sum(payements.montant) as total')->pluck('total', 'id');
        $passagers = $parDepart(Ticket::query()->whereIn('tickets.statut', [StatutTicket::Payer, StatutTicket::Valider]), 'tickets.voyage_instance_id')
            ->selectRaw('voyage_instances.id, count(*) as total')->pluck('total', 'id');
        $bagages = $parDepart($this->recettes->bagages($compagnieId)->join('tickets', 'tickets.id', '=', 'bagages.ticket_id'), 'tickets.voyage_instance_id')
            ->selectRaw('voyage_instances.id, sum(bagages.montant) as total')->pluck('total', 'id');
        $colis = $parDepart($this->trajetsDesColis($compagnieId), 'colis_envois.voyage_instance_id')
            ->selectRaw('voyage_instances.id, sum(colis.montant / etapes.nombre) as total')->pluck('total', 'id');

        return $dansLaPeriode(DB::table('voyage_instances')->join('voyages', 'voyages.id', '=', 'voyage_instances.voyage_id'))
            ->join('trajets', 'trajets.id', '=', 'voyages.trajet_id')
            ->leftJoin('villes as de', 'de.id', '=', 'trajets.depart_id')->leftJoin('villes as a', 'a.id', '=', 'trajets.arriver_id')
            ->get(['voyage_instances.id', 'voyage_instances.care_id', 'voyage_instances.nb_place', 'trajets.distance', 'de.name as de', 'a.name as a'])
            ->map(function (object $d) use ($billets, $passagers, $bagages, $colis): object {
                $villes = collect([$d->de ?? '?', $d->a ?? '?'])->sort(SORT_FLAG_CASE | SORT_STRING)->values();

                return (object) [
                    'id' => $d->id, 'care_id' => (int) $d->care_id, 'km' => (int) $d->distance, 'ligne' => $villes->implode(' - '),
                    'valeurs' => [
                        'departs' => 1, 'places' => (int) $d->nb_place, 'passagers' => (int) ($passagers[$d->id] ?? 0), 'km' => (int) $d->distance,
                        'billets' => (float) ($billets[$d->id] ?? 0), 'bagages' => (float) ($bagages[$d->id] ?? 0), 'colis' => (float) ($colis[$d->id] ?? 0),
                    ],
                ];
            })->keyBy('id');
    }

    /** Un colis qui change de car en chemin partage son prix entre ses étapes. */
    private function trajetsDesColis(int $compagnieId): Builder
    {
        return $this->recettes->colis($compagnieId)
            ->join('colis_envoi_lignes', 'colis_envoi_lignes.colis_id', '=', 'colis.id')
            ->join('colis_envois', 'colis_envois.id', '=', 'colis_envoi_lignes.colis_envoi_id')
            ->joinSub(DB::table('colis_envoi_lignes')->selectRaw('colis_id, count(*) as nombre')->groupBy('colis_id'), 'etapes', 'etapes.colis_id', '=', 'colis.id');
    }

    private function colisHorsCar(int $compagnieId, CarbonInterface $du, CarbonInterface $au): int
    {
        return (int) round((float) $this->trajetsDesColis($compagnieId)->whereNull('colis_envois.voyage_instance_id')
            ->whereBetween('colis_envois.created_at', [$du, $au])->toBase()->selectRaw('sum(colis.montant / etapes.nombre) as total')->value('total'));
    }

    /** @return Collection<int, object> */
    private function depenses(int $compagnieId, CarbonInterface $du, CarbonInterface $au): Collection
    {
        return Depense::withoutGlobalScopes()->where('compagnie_id', $compagnieId)
            ->whereBetween('date_depense', [$du->toDateString(), $au->toDateString()])
            ->groupBy('care_id', 'voyage_instance_id', 'nature')->toBase()
            ->selectRaw('care_id, voyage_instance_id, nature, sum(montant) as total')->get();
    }

    /** @param  array<int|string, array<string, int|float>>  $groupes */
    private function ajouter(array &$groupes, int|string $cle, array $valeurs): void
    {
        $groupes[$cle] ??= self::VIDE;
        foreach ($valeurs as $nom => $valeur) {
            $groupes[$cle][$nom] += $valeur;
        }
    }

    /** @return array<string, mixed> */
    private function conclure(array $v): array
    {
        $v = array_map(fn ($n): int => (int) round($n), $v);
        $recettes = $v['billets'] + $v['colis'] + $v['bagages'];
        $frais = $v['carburant'] + $v['peage'] + $v['entretien'] + $v['autre'];

        return $v + [
            'recettes' => $recettes, 'frais' => $frais, 'resultat' => $recettes - $frais,
            'remplissage' => $v['places'] > 0 ? (int) round($v['passagers'] * 100 / $v['places']) : null,
        ];
    }
}
