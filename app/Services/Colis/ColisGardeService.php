<?php

namespace App\Services\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Services\Compagnie\CompagnieSettingService;

/** Frais de garde d'un colis qui attend trop longtemps son destinataire. */
class ColisGardeService
{
    public function __construct(private readonly CompagnieSettingService $reglages) {}

    /** @return array{jours: int, prix_jour: int, montant: int} Jours facturés et somme due aujourd'hui. */
    public function due(Colis $colis): array
    {
        $prix = (int) $this->reglages->get((int) $colis->compagnie_id, CompagnieSettingKey::COLIS_GARDE_PRIX_JOUR);

        if ($prix < 1 || $colis->statut !== StatutColis::Arrive || ! $colis->arrive_at || $colis->garde_exoneree_par) {
            return ['jours' => 0, 'prix_jour' => $prix, 'montant' => 0];
        }

        $attente = (int) $colis->arrive_at->copy()->startOfDay()->diffInDays(today());
        $jours = max(0, $attente - (int) $this->reglages->get((int) $colis->compagnie_id, CompagnieSettingKey::COLIS_GARDE_JOURS_GRATUITS));

        return ['jours' => $jours, 'prix_jour' => $prix, 'montant' => $jours * $prix];
    }
}
