<?php

namespace App\Services\Voyage;

use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Enums\TypeAlerteVoyage;
use App\Models\Ticket\Ticket;
use App\Models\Voyage\AlerteVoyage;
use App\Models\Voyage\VoyageInstance;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Estime le remplissage final des départs à venir.
 *
 * Méthode : aux billets déjà vendus, on ajoute ce que les départs passés du même
 * voyage ont encore vendu, en moyenne, à partir du même délai avant le départ.
 * Sans assez de départs passés, rien n'est estimé : mieux vaut le dire que deviner.
 */
class PrevisionRemplissageService
{
    public const SEMAINES_HISTORIQUE = 8;

    public const DEPARTS_MINIMUM = 3;

    /** À partir de ce taux prévu, un car supplémentaire se justifie. */
    public const SEUIL_AJOUT = 95;

    /** Sous ce taux prévu, mieux vaut regrouper les passagers. */
    public const SEUIL_REGROUPEMENT = 35;

    private const VENDUS = [StatutTicket::Payer, StatutTicket::Valider, StatutTicket::Pause, StatutTicket::Bloquer, StatutTicket::Suspendre];

    /**
     * @return Collection<int, array{instance: VoyageInstance, depart: Carbon, capacite: int, vendus: int, attente: int, prevision: ?int, marge: int, taux: int, base: int, fiable: bool, conseil: string}>
     */
    public function pourCompagnie(int $compagnieId, int $jours = 7): Collection
    {
        $departs = VoyageInstance::query()
            ->ofCompagnie($compagnieId)
            ->whereIn('statut', [StatutVoyageInstance::DISPONIBLE, StatutVoyageInstance::RETARDE])
            ->whereBetween('date', [today(), today()->addDays($jours)->endOfDay()])
            ->with(['voyage.trajet', 'care'])
            ->orderBy('date')->orderBy('heure')
            ->get()
            ->filter(fn (VoyageInstance $i): bool => $i->getHeureDepart()->isFuture());

        $passes = VoyageInstance::query()
            ->whereIn('voyage_id', $departs->pluck('voyage_id')->unique())
            ->where('statut', '!=', StatutVoyageInstance::ANNULE)
            ->where('date', '>=', today()->subWeeks(self::SEMAINES_HISTORIQUE))
            ->where('date', '<', today())
            ->get()
            ->groupBy('voyage_id');

        $ventes = $this->datesDeVente($departs->pluck('id')->merge($passes->flatten()->pluck('id')));
        $attente = AlerteVoyage::actives()
            ->where('type', TypeAlerteVoyage::Place)
            ->whereIn('voyage_instance_id', $departs->pluck('id'))
            ->selectRaw('voyage_instance_id, SUM(places) as total')
            ->groupBy('voyage_instance_id')
            ->pluck('total', 'voyage_instance_id');

        return $departs->map(fn (VoyageInstance $instance): array => $this->prevoir(
            $instance,
            $passes->get($instance->voyage_id, collect()),
            $ventes,
            (int) $attente->get($instance->id, 0),
        ))->values();
    }

    /**
     * @param  Collection<int, VoyageInstance>  $passes
     * @param  Collection<string, Collection<int, Carbon>>  $ventes
     */
    private function prevoir(VoyageInstance $instance, Collection $passes, Collection $ventes, int $attente): array
    {
        $depart = $instance->getHeureDepart();
        $capacite = (int) ($instance->nb_place ?: ($instance->care?->number_place ?? 50));
        $vendus = $ventes->get($instance->id, collect())->count();
        $delai = (int) now()->diffInMinutes($depart);

        // Le lundi ne se remplit pas comme le samedi : on compare au même jour
        // de semaine dès qu'il y a assez de départs pour le faire.
        $memeJour = $passes->filter(fn (VoyageInstance $p): bool => $p->date->dayOfWeek === $instance->date->dayOfWeek);
        $reference = $memeJour->count() >= self::DEPARTS_MINIMUM ? $memeJour : $passes;

        $ventesRestantes = $reference->map(function (VoyageInstance $p) use ($ventes, $delai): int {
            $memeMoment = $p->getHeureDepart()->subMinutes($delai);

            return $ventes->get($p->id, collect())->filter(fn (Carbon $vente): bool => $vente->gt($memeMoment))->count();
        })->values();

        $base = $ventesRestantes->count();
        $fiable = $base >= self::DEPARTS_MINIMUM;
        // Les voyageurs inscrits à l'alerte « place » sont une demande déjà connue,
        // invisible dans les ventes puisque le car est plein.
        $prevision = $fiable ? (int) round($vendus + $ventesRestantes->avg()) + $attente : null;
        $marge = $fiable ? (int) round($this->ecartType($ventesRestantes)) : 0;
        $taux = $capacite > 0 ? (int) round(100 * ($prevision ?? $vendus) / $capacite) : 0;

        return [
            'instance' => $instance,
            'depart' => $depart,
            'capacite' => $capacite,
            'vendus' => $vendus,
            'attente' => $attente,
            'prevision' => $prevision,
            'marge' => $marge,
            'taux' => $taux,
            'base' => $base,
            'fiable' => $fiable,
            'conseil' => $this->conseil($capacite, $vendus, $attente, $prevision, $marge),
        ];
    }

    /** @return 'ajouter'|'regrouper'|'suivre'|'inconnu' */
    private function conseil(int $capacite, int $vendus, int $attente, ?int $prevision, int $marge): string
    {
        if ($capacite <= 0) {
            return 'inconnu';
        }
        // Constaté, pas estimé : vaut même sans historique.
        if (100 * ($vendus + $attente) / $capacite >= self::SEUIL_AJOUT) {
            return 'ajouter';
        }
        if ($prevision === null) {
            return 'inconnu';
        }
        if (100 * $prevision / $capacite >= self::SEUIL_AJOUT) {
            return 'ajouter';
        }

        // Regrouper dérange des clients : on garde la marge d'erreur contre nous.
        return 100 * ($prevision + $marge) / $capacite < self::SEUIL_REGROUPEMENT ? 'regrouper' : 'suivre';
    }

    /** @return Collection<string, Collection<int, Carbon>> dates de vente par départ */
    private function datesDeVente(Collection $ids): Collection
    {
        return Ticket::query()
            ->whereIn('voyage_instance_id', $ids->unique()->values())
            ->whereIn('statut', self::VENDUS)
            ->toBase()
            ->get(['voyage_instance_id', 'created_at'])
            ->groupBy('voyage_instance_id')
            ->map(fn (Collection $lignes): Collection => $lignes->map(fn (object $l): Carbon => Carbon::parse($l->created_at)));
    }

    /** @param Collection<int, int> $valeurs */
    private function ecartType(Collection $valeurs): float
    {
        $moyenne = $valeurs->avg();

        return sqrt($valeurs->map(fn (int $v): float => ($v - $moyenne) ** 2)->avg());
    }
}
