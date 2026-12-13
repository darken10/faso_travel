<?php

namespace App\Services\Colis;

use App\Enums\CompagnieSettingKey;
use App\Models\Colis\ColisTarif;
use App\Services\Compagnie\CompagnieSettingService;

/** Prix d'un colis : celui de sa catégorie, ou un pourcentage de sa valeur au-delà d'un seuil. */
class ColisTarifService
{
    /** Plus petite pièce en circulation courante. */
    private const ARRONDI = 5;

    public function __construct(private readonly CompagnieSettingService $reglages) {}

    /** @return array{seuil: int, pourcentage: float} Seuil à 0 : jamais de pourcentage. */
    public function regle(int $compagnieId): array
    {
        return [
            'seuil' => (int) $this->reglages->get($compagnieId, CompagnieSettingKey::COLIS_SEUIL_VALEUR),
            'pourcentage' => (float) $this->reglages->get($compagnieId, CompagnieSettingKey::COLIS_POURCENTAGE_VALEUR),
        ];
    }

    public function auPourcentage(ColisTarif $tarif, int $valeur): bool
    {
        $seuil = $this->regle((int) $tarif->compagnie_id)['seuil'];

        return $seuil > 0 && $valeur > $seuil && $tarif->pourcentage_applicable;
    }

    public function prix(ColisTarif $tarif, int $valeur): int
    {
        if (! $this->auPourcentage($tarif, $valeur)) {
            return $tarif->prix;
        }

        $part = $valeur * $this->regle((int) $tarif->compagnie_id)['pourcentage'] / 100;

        // Arrondi avant `ceil` : 0,1 × 3 ne vaut pas exactement 0,3 pour la machine.
        return max($tarif->prix, (int) (ceil(round($part / self::ARRONDI, 4)) * self::ARRONDI));
    }

    public function prixLibre(int $compagnieId): bool
    {
        return (bool) $this->reglages->get($compagnieId, CompagnieSettingKey::COLIS_PRIX_LIBRE);
    }

    public function pieceExpediteurObligatoire(int $compagnieId): bool
    {
        return (bool) $this->reglages->get($compagnieId, CompagnieSettingKey::COLIS_PIECE_EXPEDITEUR);
    }
}
