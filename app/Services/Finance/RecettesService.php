<?php

namespace App\Services\Finance;

use App\Enums\StatutPayement;
use App\Enums\StatutTicket;
use App\Models\Bagage\Bagage;
use App\Models\Colis\Colis;
use App\Models\Finance\Recette;
use App\Models\Ticket\Payement;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ce que la compagnie a encaissé. Le bilan et les rapports lisent ici, pour annoncer les mêmes
 * chiffres.
 *
 * Un versement de caisse n'est pas une recette de plus : c'est l'argent des billets, des colis
 * et des bagages, déjà comptés à la vente, qui change de main. Il est donné à part.
 */
class RecettesService
{
    /**
     * @return array{billets: int, colis: int, garde: int, bagages: int, autres: int, total: int, versements: int}
     */
    public function periode(int $compagnieId, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): array
    {
        $jours = fn (Builder $q): Builder => $q
            ->when($debut, fn (Builder $q) => $q->whereDate('date_recette', '>=', $debut->toDateString()))
            ->when($fin, fn (Builder $q) => $q->whereDate('date_recette', '<=', $fin->toDateString()));
        $recettes = fn (): Builder => $jours(Recette::withoutGlobalScopes()->where('compagnie_id', $compagnieId));

        $detail = [
            'billets' => (int) $this->billets($compagnieId, $debut, $fin)->sum('montant'),
            'colis' => (int) $this->colis($compagnieId, $debut, $fin)->sum('montant'),
            'garde' => (int) $this->garde($compagnieId, $debut, $fin)->sum('frais_garde'),
            'bagages' => (int) $this->bagages($compagnieId, $debut, $fin)->sum('montant'),
            'autres' => (int) $recettes()->horsVersements()->sum('montant'),
        ];

        return $detail + ['total' => array_sum($detail), 'versements' => (int) $recettes()->versements()->sum('montant')];
    }

    /** Paiements aboutis de billets encore valables. */
    public function billets(int $compagnieId, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): Builder
    {
        return $this->entre(Payement::query()
            ->where('payements.statut', StatutPayement::Complete)
            ->whereHas('ticket', fn (Builder $q) => $q->ofCompagnie($compagnieId)->whereIn('statut', [StatutTicket::Payer, StatutTicket::Valider])),
            'created_at', $debut, $fin);
    }

    public function colis(int $compagnieId, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): Builder
    {
        return $this->entre(Colis::ofCompagnie($compagnieId)->encaisses(), 'created_at', $debut, $fin);
    }

    /** La garde s'encaisse à la remise, souvent bien après le dépôt. */
    public function garde(int $compagnieId, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): Builder
    {
        return $this->entre(Colis::ofCompagnie($compagnieId)->where('frais_garde', '>', 0), 'retire_at', $debut, $fin);
    }

    public function bagages(int $compagnieId, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): Builder
    {
        return $this->entre(Bagage::ofCompagnie($compagnieId)->encaisses(), 'created_at', $debut, $fin);
    }

    private function entre(Builder $requete, string $colonne, ?CarbonInterface $debut, ?CarbonInterface $fin): Builder
    {
        return $requete
            ->when($debut, fn (Builder $q) => $q->where($q->qualifyColumn($colonne), '>=', $debut))
            ->when($fin, fn (Builder $q) => $q->where($q->qualifyColumn($colonne), '<=', $fin));
    }
}
