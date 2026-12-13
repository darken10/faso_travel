<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Models\User;

/** Ce qui attend un geste dans les gares d'un compte : pastilles du menu. */
class ColisMenuService
{
    /** @return array{attendus: int, a_retirer: int, manquants: int} */
    public function compteurs(User $user): array
    {
        if (! $user->peutOuObserve('colis.envoi.view')) {
            return ['attendus' => 0, 'a_retirer' => 0, 'manquants' => 0];
        }

        $compagnieId = (int) $user->compagnie_id;
        $gares = $user->gareIds();
        $ici = fn (string $colonne) => fn ($q) => $q->whereIn($colonne, $gares);
        $parStatut = Colis::ofCompagnie($compagnieId)
            ->whereIn('statut', [StatutColis::Arrive, StatutColis::Manquant])
            // Un manquant concerne sa gare de départ : c'est la dernière où on l'a vu.
            ->when($gares !== [], $ici('gare_actuelle_id'))
            ->toBase()->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');

        return [
            'attendus' => ColisEnvoi::ofCompagnie($compagnieId)->attendus()->when($gares !== [], $ici('gare_arrivee_id'))->count(),
            'a_retirer' => (int) ($parStatut[StatutColis::Arrive->value] ?? 0),
            'manquants' => (int) ($parStatut[StatutColis::Manquant->value] ?? 0),
        ];
    }
}
