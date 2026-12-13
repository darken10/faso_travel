<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisPerte;
use App\Models\Compagnie\Gare;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Activité des colis sur une période. L'argent revient à la gare qui a encaissé : le prix de
 * l'envoi à celle du dépôt, la garde à celle du retrait.
 */
class ColisActiviteService
{
    /**
     * @param  list<int>  $gares  Vide : toutes les gares de la compagnie.
     * @return array<string, mixed>
     */
    public function periode(int $compagnieId, array $gares, CarbonInterface $debut, CarbonInterface $fin): array
    {
        $dans = fn (string $colonne) => fn (Builder $q) => $q->whereIn('colis.'.$colonne, $gares);
        $deposes = fn (): Builder => Colis::ofCompagnie($compagnieId)->encaisses()->whereBetween('colis.created_at', [$debut, $fin])
            ->when($gares !== [], $dans('gare_depart_id'));
        $arrives = fn (): Builder => Colis::ofCompagnie($compagnieId)->when($gares !== [], $dans('gare_arrivee_id'));
        $retires = fn (): Builder => $arrives()->whereBetween('colis.retire_at', [$debut, $fin]);
        $etat = fn (StatutColis $s, string $colonne): int => Colis::ofCompagnie($compagnieId)->where('statut', $s)->when($gares !== [], $dans($colonne))->count();

        $total = $deposes()->toBase()->selectRaw('count(*) as nombre, coalesce(sum(montant), 0) as montant')->first();
        $delais = $retires()->whereNotNull('arrive_at')->toBase()
            ->selectRaw('avg(timestampdiff(minute, arrive_at, retire_at)) as retrait, avg(timestampdiff(minute, created_at, arrive_at)) as trajet')->first();
        $pertes = ColisPerte::whereBetween('colis_pertes.created_at', [$debut, $fin])
            ->whereHas('colis', fn (Builder $q) => $q->ofCompagnie($compagnieId)->when($gares !== [], $dans('gare_depart_id')));

        return [
            'deposes' => (int) $total->nombre,
            'recettes' => (int) $total->montant,
            'garde' => (int) $retires()->sum('frais_garde'),
            'retires' => $retires()->count(),
            'delai_retrait' => $delais->retrait === null ? null : (int) $delais->retrait,
            'delai_trajet' => $delais->trajet === null ? null : (int) $delais->trajet,
            'perdus' => (clone $pertes)->count(),
            'dedommagements' => (int) (clone $pertes)->sum('montant'),
            // Photographie d'aujourd'hui, quelle que soit la période choisie.
            'a_retirer' => $etat(StatutColis::Arrive, 'gare_arrivee_id'),
            'attente_longue' => $arrives()->where('statut', StatutColis::Arrive)->where('arrive_at', '<', now()->subDays(7))->count(),
            'manquants' => $etat(StatutColis::Manquant, 'gare_actuelle_id'),
            'par_gare' => $this->grouper($deposes(), 'gare_depart_id'),
            'par_destination' => $this->grouper($deposes(), 'gare_arrivee_id'),
        ];
    }

    /** @return Collection<int, array{gare: string, ville: string, nombre: int, montant: int, part: float}> */
    private function grouper(Builder $requete, string $colonne): Collection
    {
        $lignes = $requete->toBase()->select('colis.'.$colonne.' as gare_id', DB::raw('count(*) as nombre'), DB::raw('sum(montant) as montant'))
            ->groupBy('colis.'.$colonne)->orderByDesc('montant')->get();
        $gares = Gare::withoutGlobalScopes()->with('ville')->whereIn('id', $lignes->pluck('gare_id'))->get()->keyBy('id');
        $max = max(1, (int) $lignes->max('montant'));

        return $lignes->map(fn (object $l): array => [
            'gare' => $gares[$l->gare_id]->name ?? 'Gare supprimée',
            'ville' => (string) ($gares[$l->gare_id]?->ville?->name ?? ''),
            'nombre' => (int) $l->nombre,
            'montant' => (int) $l->montant,
            'part' => round($l->montant / $max * 100, 1),
        ]);
    }

    /** « 2 jours 4 h », « 3 h 10 ». */
    public static function duree(?int $minutes): string
    {
        return match (true) {
            $minutes === null => 'Pas encore connu',
            $minutes < 60 => $minutes.' min',
            $minutes < 1440 => intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT),
            default => ($j = intdiv($minutes, 1440)).' jour'.($j > 1 ? 's' : '').(($h = intdiv($minutes % 1440, 60)) ? ' '.$h.' h' : ''),
        };
    }
}
