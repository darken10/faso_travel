<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEvenement;
use App\Models\Finance\Caisse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ce qu'un guichetier a fait des colis pendant sa session de caisse, et ce qui reste à sa gare.
 * Le bordereau rend compte des deux : l'argent, et les colis confiés.
 */
class ColisCaisseService
{
    private const OPERATIONS = ['enregistre' => 'Dépôt', 'retire' => 'Remise', 'annule' => 'Annulation'];

    /**
     * @return array{operations: Collection<int, array<string, mixed>>, resume: list<array{libelle: string, nombre: int, detail: string}>, stocks: list<array{libelle: string, debut: int, entrees: int, sorties: int, autres: int, fin: int}>}
     */
    public function activite(Caisse $caisse): array
    {
        $operations = $this->operations($caisse);

        return ['operations' => $operations, 'resume' => $this->resume($operations), 'stocks' => $operations->isEmpty() ? [] : $this->stocks($caisse)];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function operations(Caisse $caisse): Collection
    {
        return ColisEvenement::where('caisse_id', $caisse->id)->whereIn('statut', array_keys(self::OPERATIONS))
            ->with(['colis.gareDepart.ville', 'colis.gareArrivee.ville'])->orderBy('id')->get()->toBase()
            ->map(function (ColisEvenement $e): array {
                $colis = $e->colis;
                $retire = $e->statut === StatutColis::Retire;

                return [
                    'date' => $e->created_at,
                    'statut' => $e->statut,
                    'operation' => self::OPERATIONS[$e->statut->value],
                    'colis_id' => $colis->id,
                    'reference' => $colis->codeLisible(),
                    'personne' => (string) ($retire ? $colis->retire_par : $colis->expediteur_nom),
                    'trajet' => $colis->gareDepart?->ville?->name.' - '.$colis->gareArrivee?->ville?->name,
                    'contenu' => (string) ($colis->nature ?: $colis->description),
                    'valeur' => (int) $colis->valeur_declaree,
                    // Le prix d'un colis annulé a été rendu au client : il ne compte plus dans la caisse.
                    'montant' => match ($e->statut) {
                        StatutColis::Enregistre => (int) $colis->montant,
                        StatutColis::Annule => -(int) $colis->montant,
                        default => (int) $colis->frais_garde,
                    },
                    'sans_code' => $retire && filled($e->note),
                ];
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $operations
     * @return list<array{libelle: string, nombre: int, detail: string}>
     */
    private function resume(Collection $operations): array
    {
        $f = fn (int $n): string => number_format($n, 0, ',', ' ').' F';
        $par = $operations->groupBy('operation');
        $lignes = [];

        if ($depots = $par->get('Dépôt')) {
            $lignes[] = ['libelle' => 'Colis déposés', 'nombre' => $depots->count(), 'detail' => $f($depots->sum('montant')).' encaissés, valeur déclarée '.$f($depots->sum('valeur'))];
        }
        if ($remises = $par->get('Remise')) {
            $sansCode = $remises->where('sans_code', true)->count();
            $lignes[] = ['libelle' => 'Colis remis aux clients', 'nombre' => $remises->count(), 'detail' => implode(', ', array_filter([
                $remises->sum('montant') ? $f($remises->sum('montant')).' de garde' : null,
                $sansCode ? $sansCode.' sur pièce d\'identité, sans code' : null,
            ]))];
        }
        if ($annules = $par->get('Annulation')) {
            $lignes[] = ['libelle' => 'Colis annulés', 'nombre' => $annules->count(), 'detail' => $f(-$annules->sum('montant')).' rendus aux clients'];
        }

        return $lignes;
    }

    /**
     * Colis présents à la gare à l'ouverture et à la clôture, tous guichets confondus.
     *
     * @return list<array{libelle: string, debut: int, entrees: int, sorties: int, autres: int, fin: int}>
     */
    private function stocks(Caisse $caisse): array
    {
        $gares = $caisse->gareIds();
        if ($gares === [] || $caisse->opened_at === null) {
            return [];
        }
        [$debut, $fin] = [$caisse->opened_at, $caisse->closed_at ?? now()];

        $partis = ColisEvenement::where('statut', StatutColis::Embarque)->where('created_at', '>', $debut)->where('created_at', '<=', $fin)
            ->whereHas('colis', fn ($q) => $q->whereIn('gare_depart_id', $gares))->whereIn('gare_id', $gares)->distinct()->count('colis_id');
        $entre = fn (string $gare, string $date): int => Colis::where('compagnie_id', $caisse->compagnie_id)
            ->whereIn($gare, $gares)->where($date, '>', $debut)->where($date, '<=', $fin)->count();

        return [
            $this->stock('À envoyer', $caisse, StatutColis::Enregistre, 'gare_depart_id', $entre('gare_depart_id', 'created_at'), $partis),
            $this->stock('À remettre aux clients', $caisse, StatutColis::Arrive, 'gare_arrivee_id', $entre('gare_arrivee_id', 'arrive_at'), $entre('gare_arrivee_id', 'retire_at')),
        ];
    }

    /** @return array{libelle: string, debut: int, entrees: int, sorties: int, autres: int, fin: int} */
    private function stock(string $libelle, Caisse $caisse, StatutColis $etat, string $gare, int $entrees, int $sorties): array
    {
        $debut = $this->presents($caisse, $etat, $gare, $caisse->opened_at);
        $fin = $this->presents($caisse, $etat, $gare, $caisse->closed_at ?? now());

        // Annulations, pertes et déroutements : ce que les entrées et les sorties n'expliquent pas.
        return [...compact('libelle', 'debut', 'entrees', 'sorties'), 'autres' => $fin - ($debut + $entrees - $sorties), 'fin' => $fin];
    }

    /** Colis qui étaient dans cet état, à cette gare, à ce moment : leur dernier événement le dit. */
    private function presents(Caisse $caisse, StatutColis $etat, string $gare, Carbon $quand): int
    {
        $derniers = ColisEvenement::selectRaw('MAX(colis_evenements.id)')
            ->join('colis', 'colis.id', '=', 'colis_evenements.colis_id')
            ->where('colis.compagnie_id', $caisse->compagnie_id)->whereIn('colis.'.$gare, $caisse->gareIds())
            ->where('colis_evenements.created_at', '<=', $quand)->groupBy('colis_evenements.colis_id');

        return ColisEvenement::whereIn('id', $derniers)->where('statut', $etat)->count();
    }
}
