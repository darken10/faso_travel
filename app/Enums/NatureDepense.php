<?php

namespace App\Enums;

/** Ce que coûte un car. Une dépense sans nature est une dépense générale de la compagnie. */
enum NatureDepense: string
{
    case Carburant = 'carburant';
    case Peage = 'peage';
    case Entretien = 'entretien';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Carburant => 'Carburant',
            self::Peage => 'Péage',
            self::Entretien => 'Entretien et réparation',
            self::Autre => 'Autres frais du car',
        };
    }
}
